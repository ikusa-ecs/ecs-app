<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use App\Support\EventCalendars;
use App\Support\EventCalendarTitle;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 案件を拠点のイベントカレンダーに登録する（2026-12-01 小沼さん・FB No.33）。
 *   ・題名＝【{確度}{拠点字}】{略称}_{企業名}様{人数}名_{時間}_{営業担当}（正本 EventCalendarTitle）
 *   ・ふつう＝拠点カレンダーに終日1本／ARENA＝ARENAに終日＋時刻つき・拠点に終日コピー
 *   ・2回目は上書き（PATCH）・Google側で消えていたら作り直す・手作りの予定とつなげる
 */
class ProjectEventCalendarTest extends TestCase
{
    use RefreshDatabase;

    private const TOKYO = 'ikusa@ikusa.co.jp';

    private const ARENA = 'c_c9c2622be9a10a4bd8088b8e8a78e3928a48961b2f7776db8a97b74235ad1aae@group.calendar.google.com';

    /** にせのGoogle。list＝カレンダーID => 予定の一覧。patch＝PATCHの返事の番号。 */
    private array $google = ['list' => [], 'patch' => 200, 'n' => 0];

    private function fakeGoogle(): void
    {
        Http::fake(function (HttpRequest $r) {
            $url = $r->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (! preg_match('#/calendars/([^/?]+)/events(/[^?]+)?#', $url, $m)) {
                return Http::response([], 500);
            }
            $cal = rawurldecode($m[1]);
            $eventId = isset($m[2]) && $m[2] !== '' ? rawurldecode(ltrim($m[2], '/')) : '';
            if ($r->method() === 'GET' && $eventId !== '') {
                // 予定1件（Dの招待で、今のゲストを読む）
                return Http::response(($this->google['event'][$eventId] ?? []) + ['id' => $eventId, 'attendees' => $this->google['attendees'][$eventId] ?? []]);
            }
            if ($r->method() === 'GET') {
                return Http::response(['items' => $this->google['list'][$cal] ?? []]);
            }
            if ($r->method() === 'PATCH' && isset($r['attendees'])) {
                $this->google['attendees'][$eventId] = $r['attendees'];

                return Http::response(['id' => $eventId]);
            }
            if ($r->method() === 'POST') {
                return Http::response(['id' => 'new'.(++$this->google['n'])]);
            }
            if ($r->method() === 'PATCH') {
                return Http::response(['id' => 'x'], $this->google['patch']);
            }

            if ($r->method() === 'DELETE' && isset($this->google['del'][$eventId])) {
                return Http::response(null, $this->google['del'][$eventId]);
            }

            return Http::response(null, 204);
        });
    }

    private function me(bool $linked = true): Person
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        $me = PersonFactory::new()->create(['name' => '八重', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
        if ($linked) {
            GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT', 'google_email' => 'yae@ikusa.co.jp']);
        }

        return $me;
    }

    private function project(array $over = []): Project
    {
        Content::create(['id' => 'CT-9001', 'content_name' => '捜査型謎解き', 'short_name' => '捜査', 'is_physical' => false, 'active' => true]);

        return ProjectFactory::new()->create($over + [
            'office' => '東京', 'yomi' => '確定', 'start_date' => Carbon::today()->addDays(10)->format('Y-m-d'),
            'content_names' => ['捜査型謎解き'], 'client' => 'OFS', 'guest_count' => 100,
            'event_start_time' => '13:00', 'event_end_time' => '17:00', 'sales_owners' => ['八重'], 'location' => '東京都千代田区1-1',
        ]);
    }

    /** POSTで送った予定（作る分）。 */
    private function posted(): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0])
            ->filter(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/events'))->values()->all();
    }

    // ===== 題名 =====

    public function test_つなぐときの企業名は全角半角とかっこ書きをそろえる(): void
    {
        $k = fn (string $c) => \App\Support\ProjectEventCalendar::clientKey($c);
        // 全角の英数字は半角にそろう（ECS「株式会社ＫＢＣ」とカレンダー「KBC」）。
        $this->assertSame('KBC', $k('株式会社ＫＢＣ'));
        // かっこ書きは外す（ECS「横山様（個人事業主）」とカレンダー「横山様」）。
        $this->assertSame('横山', $k('横山様（個人事業主）'));
        $this->assertSame('ニッキフッコー', $k('ニッキフッコー（HIS広島）'));
        // 外すと名前が残らないときは外さない。
        $this->assertSame('(AB)', $k('(AB)'));
        // （株）はいままでどおり飾りとして外れる。
        $this->assertSame('ソニー', $k('ソニー（株）'));
    }

    public function test_題名の実例(): void
    {
        $p = $this->project();
        $this->assertSame('【確定東】捜査_OFS様100名_13-17_八重', EventCalendarTitle::for($p));
        // 大阪の表から来た「【社】」の印は予定名に出さない（2026-12-22 小沼さん）
        $p->sales_owners = ['【社】穂﨑 彩香'];
        $this->assertSame('【確定東】捜査_OFS様100名_13-17_穂﨑 彩香', EventCalendarTitle::for($p));
        $p->refresh();

        $p->update(['yomi' => 'Aヨミ', 'event_start_time' => '12:30']);
        Content::create(['id' => 'CT-9002', 'content_name' => 'NEW運動会', 'short_name' => 'NEW運', 'is_physical' => false, 'active' => true]);
        $p->update(['content_names' => ['NEW運動会']]);
        $this->assertSame('【A東】NEW運_OFS様100名_1230-17_八重', EventCalendarTitle::for($p->fresh()));

        Content::create(['id' => 'CT-9003', 'content_name' => 'ARENA場所貸し(用途記入)', 'short_name' => '場所貸し', 'is_physical' => false, 'active' => true]);
        $p->update(['yomi' => '確定', 'content_names' => ['ARENA場所貸し(用途記入)'], 'client' => 'BTS様', 'guest_count' => null,
            'event_start_time' => '12:00', 'event_end_time' => '21:00']);
        $p->update(['project_name' => '']);
        $this->assertSame('【確定ARENA】BTS様_12:00～21:00_八重', EventCalendarTitle::for($p->fresh()), 'ARENAは拠点字の代わり・「場所貸し」は出さない・様は重ねない・人数なしは省く');

        // ARENAの形（12/3 小沼さん）：頭＝案件名（用途）・企業名と人数は「_」で分ける・時間は「16:00～21:00」
        $p->update(['project_name' => 'TP', 'client' => 'TP', 'guest_count' => 300, 'event_start_time' => '16:00', 'event_end_time' => '21:00', 'sales_owners' => ['小谷野']]);
        $this->assertSame('【確定ARENA】TP_TP様_300名_16:00～21:00_小谷野', EventCalendarTitle::for($p->fresh()));
        $p->update(['project_name' => '講演・登壇', 'client' => '株式会社カリテス', 'guest_count' => 200, 'event_start_time' => '10:00', 'event_end_time' => '13:00', 'sales_owners' => ['鈴木']]);
        $this->assertSame('【確定ARENA】講演・登壇_株式会社カリテス様_200名_10:00～13:00_鈴木', EventCalendarTitle::for($p->fresh()));
        // 昔の案件名「ARENA場所貸し(TP)」はかっこの中だけ
        $p->update(['project_name' => 'ARENA場所貸し(ライブリハ)']);
        $this->assertStringStartsWith('【確定ARENA】ライブリハ_株式会社カリテス様', EventCalendarTitle::for($p->fresh()));
        $p->update(['project_name' => 'BTS', 'client' => 'BTS様', 'guest_count' => null, 'event_start_time' => '12:00', 'event_end_time' => '21:00', 'sales_owners' => ['八重']]);

        // 複数コンテンツは「＋」・略称が無ければ名前・時間が無ければ「未定」・Bヨミ／Cヨミ
        $p->update(['content_names' => ['捜査型謎解き', '単発の何か'], 'yomi' => 'Bヨミ', 'event_start_time' => null, 'event_end_time' => null,
            'client' => 'OFS', 'guest_count' => 30]);
        $this->assertSame('【B東】捜査＋単発の何か_OFS様30名_未定_八重', EventCalendarTitle::for($p->fresh()));
        $p->update(['yomi' => 'Cヨミ', 'event_start_time' => '09:00', 'event_end_time' => '09:45']);
        $this->assertSame('【C東】捜査＋単発の何か_OFS様30名_9-945_八重', EventCalendarTitle::for($p->fresh()));
    }

    public function test_拠点字は5拠点とも正本どおり(): void
    {
        $p = $this->project();
        foreach (['東京' => '東', '名古屋' => '名', '大阪' => '阪', '福岡' => '福', '札幌' => '札', '東北' => '北'] as $office => $char) {
            $p->update(['office' => $office]);
            $this->assertStringStartsWith('【確定'.$char.'】', EventCalendarTitle::for($p->fresh()), $office);
        }
    }

    /**
     * マイページの「営業担当の案件」の「📁 ドライブ」（2026-12-21 小沼さん）。
     * まだ＝url が null（画面は「📁 フォルダを作る」＝編集画面の確認の窓へ）／作ってあれば開くURL。
     * 自分が1人目の営業担当でない案件・過ぎた案件は出さない。
     */
    public function test_マイページの営業担当の案件にドライブの状態が出る(): void
    {
        $me = $this->me();
        $todo = $this->project();
        $done = ProjectFactory::new()->create([
            'office' => '東京', 'start_date' => Carbon::today()->addDays(12)->format('Y-m-d'), 'sales_owners' => ['八重'],
            'drive_folder_id' => 'F123', 'drive_folder_url' => 'https://drive.google.com/drive/folders/F123',
        ]);
        $other = ProjectFactory::new()->create([
            'office' => '東京', 'start_date' => Carbon::today()->addDays(12)->format('Y-m-d'), 'sales_owners' => ['南', '八重'],
        ]);
        $past = ProjectFactory::new()->create([
            'office' => '東京', 'start_date' => Carbon::today()->subDays(3)->format('Y-m-d'), 'sales_owners' => ['八重'],
        ]);

        $res = $this->actingAsPerson($me)->get('/mypage')->assertOk();
        $drive = $res->original->getData()['driveStates'];
        $this->assertSame(['url' => null], $drive[$todo->id]);
        $this->assertSame('https://drive.google.com/drive/folders/F123', $drive[$done->id]['url']);
        $this->assertArrayNotHasKey($other->id, $drive, '2人目の営業担当には出さない（カレンダーと同じ）');
        $this->assertArrayNotHasKey($past->id, $drive);
        $res->assertSee('ECS_DRIVE_STATES', false)->assertSee('salDriveCell', false)->assertSee('#drive-folder', false);

        // Googleの設定が無いときは出さない（作れないので）
        config(['services.google_calendar.client_id' => '']);
        $this->assertSame([], $this->actingAsPerson($me)->get('/mypage')->original->getData()['driveStates']);
    }

    // ===== 登録 =====

    public function test_ふつうの案件は終日1本・2回目は上書き・消されていたら作り直す(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->fakeGoogle();

        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()
            ->assertJson(['ok' => true, 'ask' => false, 'created' => 1, 'updated' => 0, 'state' => ['state' => 'done']]);
        $sent = $this->posted();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('/calendars/'.rawurlencode(self::TOKYO).'/events', $sent[0]->url());
        $this->assertSame('【確定東】捜査_OFS様100名_13-17_八重', $sent[0]['summary']);
        $this->assertSame($p->start_date->format('Y-m-d'), $sent[0]['start']['date']);
        $this->assertSame('東京都千代田区1-1', $sent[0]['location']);
        $this->assertStringContainsString('/project-form?project='.$p->id, $sent[0]['description']);
        $row = ProjectCalendarEvent::where('project_id', $p->id)->sole();
        $this->assertSame(['main', 'new1', $me->id], [$row->kind, $row->google_event_id, $row->registered_by]);

        // マイページ：登録ずみ → 中身が変わると「直す」
        $states = $this->actingAsPerson($me)->get('/mypage')->assertOk()->original->getData()['calStates'];
        $this->assertSame('done', $states[$p->id]['state']);
        $this->assertStringContainsString('八重', $states[$p->id]['label']);
        $p->update(['guest_count' => 120]);
        $states = $this->actingAsPerson($me)->get('/mypage')->original->getData()['calStates'];
        $this->assertSame('stale', $states[$p->id]['state']);

        // 2回目＝PATCHで上書き（作り直さない）
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['created' => 0, 'updated' => 1]);
        $this->assertCount(1, $this->posted());
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/events/new1') && $r['summary'] === '【確定東】捜査_OFS様120名_13-17_八重');
        $this->assertSame(1, ProjectCalendarEvent::count());

        // Google側で消されていた（404）→ 作り直す
        $this->google['patch'] = 404;
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['created' => 1, 'updated' => 0]);
        $this->assertSame('new2', ProjectCalendarEvent::where('project_id', $p->id)->sole()->google_event_id);
    }

    public function test_前泊ありは前日に【前泊】の予定も作る(): void
    {
        $me = $this->me();
        $p = $this->project(['lodging' => '前後泊あり']);
        $this->fakeGoogle();

        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['created' => 2, 'state' => ['state' => 'done']]);
        $pre = collect($this->posted())->first(fn ($r) => str_starts_with($r['summary'], '【前泊】'));
        $this->assertSame('【前泊】【確定東】捜査_OFS様100名_13-17_八重', $pre['summary']);
        $this->assertSame($p->start_date->copy()->subDay()->format('Y-m-d'), $pre['start']['date']);
        $this->assertSame($p->start_date->format('Y-m-d'), $pre['end']['date']);
        $this->assertSame(self::TOKYO, ProjectCalendarEvent::where('project_id', $p->id)->where('kind', 'pre_stay')->sole()->calendar_id);

        // 前泊が無くなったら前泊の予定は片づける
        $p->update(['lodging' => '無']);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['updated' => 1, 'removed' => 1]);
        $this->assertSame(['main'], ProjectCalendarEvent::pluck('kind')->all());
    }

    public function test_一部前泊有でも【前泊】の予定を作る_SFから来た案件も同じ(): void
    {
        $me = $this->me();
        $p = $this->project(['lodging' => '一部前泊有']);
        $this->fakeGoogle();
        $pre = fn () => ProjectCalendarEvent::where('project_id', $p->id)->where('kind', 'pre_stay')->exists();

        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['created' => 2]);
        $this->assertTrue($pre());
        $p->update(['lodging' => '後泊あり']);   // 後泊だけ＝前泊の予定は要らない
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['removed' => 1]);
        $this->assertFalse($pre());
        $p->update(['lodging' => '前泊有']);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['created' => 1]);
        $this->assertTrue($pre());
    }

    public function test_ARENAは3本・時刻が無ければ2本(): void
    {
        $me = $this->me();
        $p = $this->project(['content_names' => ['ARENA場所貸し(用途記入)'], 'event_start_time' => '12:00', 'event_end_time' => '21:00']);
        $this->fakeGoogle();

        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['created' => 3]);
        $rows = ProjectCalendarEvent::where('project_id', $p->id)->get()->keyBy('kind');
        $this->assertSame(self::ARENA, $rows['arena_allday']->calendar_id);
        $this->assertSame(self::ARENA, $rows['arena_timed']->calendar_id);
        $this->assertSame(self::TOKYO, $rows['office_copy']->calendar_id, '自拠点のカレンダーに終日のコピー');
        $timed = collect($this->posted())->first(fn ($r) => isset($r['start']['dateTime']));
        $this->assertSame($p->start_date->format('Y-m-d').'T12:00:00+09:00', $timed['start']['dateTime']);
        $this->assertSame($p->start_date->format('Y-m-d').'T21:00:00+09:00', $timed['end']['dateTime']);
        $this->assertTrue(collect($this->posted())->every(fn ($r) => str_starts_with($r['summary'], '【確定ARENA】')));

        // 時刻が消えた＝時刻つきの予定は片づける（残り2本は上書き）
        $p->update(['event_start_time' => null, 'event_end_time' => null]);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['updated' => 2, 'removed' => 1]);
        $this->assertSame(['arena_allday', 'office_copy'], ProjectCalendarEvent::orderBy('kind')->pluck('kind')->all());
    }

    public function test_手作りの予定があればつなぐかを聞く・つないだら作らない(): void
    {
        $me = $this->me();
        $p = $this->project(['client' => '株式会社OFS']);
        $this->google['list'][self::TOKYO] = [
            ['id' => 'hand1', 'summary' => '【確定東】捜査_OFS様_13-17_八重', 'start' => ['date' => $p->start_date->format('Y-m-d')]],
            ['id' => 'other', 'summary' => '【確定東】縁日_別会社様', 'start' => ['date' => $p->start_date->format('Y-m-d')]],
            ['id' => 'ecs', 'summary' => 'OFS', 'start' => ['date' => $p->start_date->format('Y-m-d')], 'extendedProperties' => ['private' => ['ecsProjectId' => 'P-x']]],
        ];
        $this->fakeGoogle();

        $res = $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['ask' => true]);
        $this->assertSame(['hand1'], array_column($res->json('candidates.main'), 'id'), '「株式会社」を外して企業名で探す・ECSの印つきは出さない');
        $this->assertSame(0, ProjectCalendarEvent::count(), '聞き返すときは何も書かない');
        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains(urldecode($r->url()), 'timeMin='.$p->start_date->format('Y-m-d').'T00:00:00+09:00'));

        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register', ['decided' => true, 'links' => ['main' => 'hand1']])
            ->assertOk()->assertJson(['linked' => 1, 'created' => 0, 'state' => ['state' => 'stale']]);   // つないだ直後から「↻ 直す」が出る（2026-12-23）
        $this->assertSame([], $this->posted(), 'つないだら作らない');
        Http::assertNotSent(fn ($r) => $r->method() === 'PATCH');
        $row = ProjectCalendarEvent::sole();
        $this->assertTrue($row->linked);
        $this->assertSame('hand1', $row->google_event_id);
    }

    public function test_未設定の拠点と未連携は押せない(): void
    {
        $me = $this->me(false);
        $p = $this->project();
        $this->fakeGoogle();

        // 未連携
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertStatus(422)->assertJson(['needLink' => true]);

        // 未設定の拠点（大阪）
        GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT']);
        $osaka = ProjectFactory::new()->create(['office' => '大阪', 'start_date' => Carbon::today()->addDays(3)->format('Y-m-d'), 'sales_owners' => ['八重']]);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$osaka->id.'/register')->assertStatus(422)
            ->assertJsonFragment(['message' => 'この拠点（大阪）のカレンダーが未設定です']);
        $states = $this->actingAsPerson($me)->get('/mypage')->original->getData()['calStates'];
        $this->assertSame('blocked', $states[$osaka->id]['state']);
        $this->assertSame('none', $states[$p->id]['state']);
        $this->assertSame(0, ProjectCalendarEvent::count());
        $this->assertSame([], $this->posted());
    }

    public function test_カレンダー未登録の一覧と設定画面(): void
    {
        $me = $this->me();
        $p = $this->project();
        $done = ProjectFactory::new()->create(['office' => '東京', 'start_date' => Carbon::today()->addDays(2)->format('Y-m-d')]);
        ProjectCalendarEvent::create(['project_id' => $done->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'e']);
        $nagoya = ProjectFactory::new()->create(['office' => '名古屋', 'start_date' => Carbon::today()->addDays(4)->format('Y-m-d')]);
        $osaka = ProjectFactory::new()->create(['office' => '大阪', 'start_date' => Carbon::today()->addDays(4)->format('Y-m-d')]);
        $cancel = ProjectFactory::new()->create(['office' => '東京', 'is_cancelled' => true, 'start_date' => Carbon::today()->addDays(4)->format('Y-m-d')]);
        $past = ProjectFactory::new()->create(['office' => '東京', 'start_date' => Carbon::today()->subDay()->format('Y-m-d')]);

        // 一般社員＝自分の拠点（東京）だけ
        $ids = $this->actingAsPerson($me)->get('/calendar-unregistered')->assertOk()->assertSee('📅 カレンダーに登録', false)
            ->original->getData()['rows']->pluck('id')->all();
        $this->assertSame([$p->id], $ids);

        // 管理者が全拠点で見る＝カレンダーが設定ずみの拠点（東京・名古屋）だけ
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京', 'must_onboard' => false]);
        $ids = $this->actingAsPerson($admin)->get('/calendar-unregistered?office=all')->assertOk()->original->getData()['rows']->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$p->id, $nagoya->id], $ids);
        $this->assertNotContains($osaka->id, $ids);
        $this->assertNotContains($cancel->id, $ids);
        $this->assertNotContains($past->id, $ids);

        // 来年の案件は年つきで出す（12/9 が終わった案件に見えたため・2026-12-22 小沼さん「過去のものはもうおわってるからいらない」）
        $next = ProjectFactory::new()->create(['office' => '東京', 'start_date' => Carbon::today()->addYear()->format('Y-m-d')]);
        $rows = $this->actingAsPerson($admin)->get('/calendar-unregistered?office=all')->original->getData()['rows'];
        $this->assertStringStartsWith(Carbon::today()->addYear()->format('Y/n/j'), $rows->firstWhere('id', $next->id)['day']);
        $this->assertStringStartsWith($p->start_date->format($p->start_date->year === Carbon::today()->year ? 'n/j' : 'Y/n/j'), $rows->firstWhere('id', $p->id)['day']);
        $next->delete();   // このあとの件数の確かめに混ざらないように

        // 設定画面：一般社員は直せない／管理者は直せる（大阪を足すと一覧に出る）
        $this->actingAsPerson($me)->get('/settings')->assertOk()->assertSee(self::TOKYO, false);
        $this->actingAsPerson($me)->post('/settings/event-calendars', ['calendars' => ['大阪' => 'osaka@group.calendar.google.com']]);
        $this->assertSame('', EventCalendars::forOffice('大阪'));
        $this->actingAsPerson($admin)->post('/settings/event-calendars', [
            'calendars' => ['東京' => self::TOKYO, '名古屋' => '', '大阪' => 'https://calendar.google.com/calendar/embed?src=osaka%40group.calendar.google.com&ctz=Asia%2FTokyo'],
            'arena' => self::ARENA,
        ])->assertRedirect();
        $this->assertSame('osaka@group.calendar.google.com', EventCalendars::forOffice('大阪'), 'URLごと貼っても中身だけ取り出す');
        $this->assertSame('', EventCalendars::forOffice('名古屋'));
        $ids = $this->actingAsPerson($admin)->get('/calendar-unregistered?office=all')->original->getData()['rows']->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$p->id, $osaka->id], $ids);
    }

    /** 東北は東京の一部。カレンダーが空なら東京に入る（2026-12-25 小沼さん・🐞#25）。 */
    public function test_東北の案件は東京のカレンダーに入る(): void
    {
        $this->fakeGoogle();
        $me = $this->me();
        $p = $this->project(['office' => '東北']);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['ok' => true]);
        $r = $this->posted();
        $this->assertCount(1, $r);
        $this->assertStringContainsString(rawurlencode(self::TOKYO), $r[0]->url());
        $this->assertSame('【確定北】捜査_OFS様100名_13-17_八重', $r[0]['summary']);

        // 未登録の一覧は、東京でも東北でも出る。名古屋には出ない
        $q = $this->project2();
        $admin = PersonFactory::new()->create(['office' => '東京', 'permission' => 'admin', 'must_onboard' => false]);
        $ids = fn ($o) => $this->actingAsPerson($admin)->get('/calendar-unregistered?office='.urlencode($o))->original->getData()['rows']->pluck('id')->all();
        $this->assertSame([$q->id], $ids('東京'));
        $this->assertSame([$q->id], $ids('東北'));
        $this->assertSame([], $ids('名古屋'));

        // 設定画面の東北の欄は空のまま（東京のIDを出すと、保存で書き込まれてしまう）。東北に入れたらそちらが勝つ。東京が空なら東北も未設定
        $this->assertSame('', $this->actingAsPerson($admin)->get('/settings')->original->getData()['eventCalendars']['東北']);
        EventCalendars::saveOffice('東北', 'tohoku@group.calendar.google.com');
        $this->assertSame('tohoku@group.calendar.google.com', EventCalendars::forOffice('東北'));
        EventCalendars::saveOffice('東北', '');
        EventCalendars::saveOffice('東京', '');
        $this->assertSame('', EventCalendars::forOffice('東北'));
    }

    private function project2(): Project
    {
        return ProjectFactory::new()->create(['office' => '東北', 'yomi' => 'Aヨミ', 'start_date' => Carbon::today()->addDays(20)->format('Y-m-d')]);
    }

    // ===== まとめてつなぐ（2026-12-01 小沼さん）=====

    public function test_まとめてつなぐ_1件だけ見つかる案件だけつなぐ(): void
    {
        $me = $this->me();
        $day = Carbon::today()->addDays(10)->format('Y-m-d');
        $one = $this->project(['client' => '株式会社OFS']);
        $none = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day, 'client' => '見つからない商事', 'content_names' => ['謎解き']]);
        $multi = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day, 'client' => 'ダブル', 'content_names' => ['謎解き']]);
        $arena = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day, 'client' => 'BTS', 'content_names' => ['ARENA場所貸し(用途記入)'],
            'event_start_time' => '12:00', 'event_end_time' => '21:00']);
        $arenaNg = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day, 'client' => 'ARE2', 'content_names' => ['ARENA場所貸し(用途記入)'],
            'event_start_time' => '12:00', 'event_end_time' => '21:00']);
        $all = fn ($id, $s) => ['id' => $id, 'summary' => $s, 'start' => ['date' => $day]];
        $this->google['list'][self::TOKYO] = [
            $all('h-ofs', '【確定東】捜査_OFS様_八重'),
            $all('h-d1', 'ダブル様 午前'), $all('h-d2', 'ダブル様 午後'),
            $all('h-bts', '【確定ARENA】場所貸し_BTS様'),
            $all('h-are2', '【確定ARENA】ARE2様'),
        ];
        $this->google['list'][self::ARENA] = [
            $all('a-bts', '【確定ARENA】場所貸し_BTS様'),
            ['id' => 'a-bts-t', 'summary' => '【確定ARENA】場所貸し_BTS様', 'start' => ['dateTime' => $day.'T12:00:00+09:00'], 'end' => ['dateTime' => $day.'T21:00:00+09:00']],
            $all('a-are2', 'ARE2様'),   // ARE2 は時刻つきが無い＝決まらない
        ];
        $this->fakeGoogle();

        $res = $this->actingAsPerson($me)->postJson('/calendar-unregistered/link-all')->assertOk()
            ->assertJson(['ok' => true, 'rest' => 0, 'checked' => 5]);
        $this->assertCount(2, $res->json('linked'));
        $this->assertCount(2, $res->json('none'), '0件の案件・ARENAで1種類でも見つからない案件');
        $this->assertCount(1, $res->json('multi'));
        $this->assertStringContainsString('ダブル', $res->json('multi.0'));

        $this->assertSame('h-ofs', ProjectCalendarEvent::where('project_id', $one->id)->sole()->google_event_id);
        $this->assertTrue(ProjectCalendarEvent::where('project_id', $one->id)->sole()->linked);
        $this->assertSame(['arena_allday' => 'a-bts', 'arena_timed' => 'a-bts-t', 'office_copy' => 'h-bts'],
            ProjectCalendarEvent::where('project_id', $arena->id)->orderBy('kind')->pluck('google_event_id', 'kind')->all());
        foreach ([$none, $multi, $arenaNg] as $p) {
            $this->assertFalse(ProjectCalendarEvent::where('project_id', $p->id)->exists(), '0件・2件以上・決まらないARENAは残す');
        }
        $this->assertSame([], $this->posted(), '作らない');
        Http::assertNotSent(fn ($r) => in_array($r->method(), ['PATCH', 'DELETE'], true));
        // 問い合わせは「カレンダー×日付」ごとに1回（東京・ARENAの2回だけ）
        $gets = collect(Http::recorded())->filter(fn ($p) => $p[0]->method() === 'GET')->count();
        $this->assertSame(2, $gets);

        // 一覧から消える
        $ids = $this->actingAsPerson($me)->get('/calendar-unregistered')->assertOk()->assertSee('まとめてつなぐ', false)
            ->original->getData()['rows']->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$none->id, $multi->id, $arenaNg->id], $ids);
    }

    public function test_まとめてつなぐ_上限で続き・未連携(): void
    {
        $me = $this->me(false);
        $day = Carbon::today()->addDays(5)->format('Y-m-d');
        $this->fakeGoogle();

        // 未連携＝既存と同じ案内
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/link-all')->assertStatus(422)->assertJson(['needLink' => true]);

        GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT']);
        $limit = \App\Http\Controllers\ProjectCalendarController::LINK_ALL_LIMIT;
        for ($i = 0; $i <= $limit; $i++) {   // 上限＋1件（どれも見つからない）
            ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day, 'client' => '会社'.$i]);
        }
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/link-all')->assertOk()
            ->assertJson(['checked' => $limit, 'rest' => 1, 'nextOffset' => $limit]);
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/link-all', ['offset' => $limit])->assertOk()
            ->assertJson(['checked' => 1, 'rest' => 0]);
        $this->assertSame(0, ProjectCalendarEvent::count());
    }

    // ===== D決めの「この月のDをカレンダーに招待」（2026-12-01 小沼さん）=====

    public function test_Dをカレンダーに招待する(): void
    {
        $me = $this->me();
        $p = $this->project();   // 10日後・東京
        $ym = $p->start_date->format('Y-m');
        $d1 = PersonFactory::new()->create(['name' => 'D一郎', 'office' => '東京', 'email' => 'd1@ikusa.co.jp']);
        $d2 = PersonFactory::new()->create(['name' => 'D二郎', 'office' => '東京', 'email' => 'd2@ikusa.co.jp']);
        $noMail = PersonFactory::new()->create(['name' => 'メール無し', 'office' => '東京', 'email' => '']);
        $day = $p->start_date->format('Y-m-d');
        $assign = \App\Models\Assignment::create(['project_id' => $p->id, 'staff_id' => $d1->id, 'date' => $day, 'role' => 'D', 'status' => '確定']);
        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'ev1']);
        $this->google['attendees']['ev1'] = [['email' => 'hand@ikusa.co.jp']];   // 手で足したゲスト

        // カレンダー未登録・メール無し・D未定の案件も同じ月に
        $unreg = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day]);
        \App\Models\Assignment::create(['project_id' => $unreg->id, 'staff_id' => $d2->id, 'date' => $day, 'role' => 'D', 'status' => '仮']);
        $nm = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day]);
        \App\Models\Assignment::create(['project_id' => $nm->id, 'staff_id' => $noMail->id, 'date' => $day, 'role' => 'D', 'status' => '仮']);
        ProjectCalendarEvent::create(['project_id' => $nm->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'ev-nm']);
        ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day]);   // D未定
        $this->fakeGoogle();

        $post = fn () => $this->actingAsPerson($me)->postJson('/assign-director/invite-calendar', ['ym' => $ym])->assertOk();
        $res = $post();
        $this->assertCount(1, $res->json('invited'));
        $this->assertCount(1, $res->json('unregistered'));
        $this->assertSame(['メール無し'], $res->json('noEmail'));
        $this->assertCount(1, $res->json('noD'));
        $this->assertSame([], $res->json('failed'));
        $this->assertSame(['hand@ikusa.co.jp', 'd1@ikusa.co.jp'], array_column($this->google['attendees']['ev1'], 'email'), '手で足したゲストは残す');
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), 'sendUpdates=none'));
        Http::assertNotSent(fn ($r) => $r->method() === 'PATCH' && ! str_contains($r->url(), 'sendUpdates=none'));
        $this->assertSame(['d1@ikusa.co.jp'], ProjectCalendarEvent::where('google_event_id', 'ev1')->sole()->invited_emails);

        // 2回目＝重ねない（PATCHしない）
        $patches = fn () => collect(Http::recorded())->filter(fn ($x) => $x[0]->method() === 'PATCH')->count();
        $before = $patches();
        $res = $post();
        $this->assertCount(1, $res->json('already'));
        $this->assertSame($before, $patches());

        // Dが替わった＝ECSが前に招待した d1 だけ外して d2 を足す（手で足したゲストはそのまま）
        $assign->update(['staff_id' => $d2->id]);
        $res = $post();
        $this->assertCount(1, $res->json('invited'));
        $this->assertSame(['hand@ikusa.co.jp', 'd2@ikusa.co.jp'], array_column($this->google['attendees']['ev1'], 'email'));

        // 上限と続き：offset で残りを見る
        $res = $this->actingAsPerson($me)->postJson('/assign-director/invite-calendar', ['ym' => $ym, 'offset' => 3])->assertOk()
            ->assertJson(['checked' => 1, 'rest' => 0, 'nextOffset' => 4]);
    }

    public function test_Dの招待_未連携(): void
    {
        $me = $this->me(false);
        $this->actingAsPerson($me)->postJson('/assign-director/invite-calendar', ['ym' => Carbon::today()->format('Y-m')])
            ->assertStatus(422)->assertJson(['needLink' => true]);
    }

    // ===== 手で「登録済み」の印（2026-12-01 小沼さん）=====

    public function test_手で登録済みにする・戻す(): void
    {
        $me = $this->me(false);   // 未連携でも押せる
        $p = $this->project();
        $this->fakeGoogle();

        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/mark')->assertOk()->assertJson(['ok' => true]);
        Http::assertNothingSent();
        $row = ProjectCalendarEvent::sole();
        $this->assertSame(['manual', '', $me->id], [$row->kind, $row->google_event_id, $row->registered_by]);

        // 未登録から消え、登録済みに「手で登録済み」で出る
        $this->assertSame([], $this->actingAsPerson($me)->get('/calendar-unregistered')->original->getData()['rows']->pluck('id')->all());
        $reg = $this->actingAsPerson($me)->get('/calendar-registered')->assertOk()->assertSee('未登録に戻す', false)->original->getData()['rows'];
        $this->assertSame([$p->id], $reg->pluck('id')->all());
        $this->assertSame(['手で登録済み', '八重'], [$reg[0]['how'], $reg[0]['who']]);

        // マイページ：登録済み（手動）・直すボタンなし（state=done）。案件が変わっても stale にしない
        $p->update(['guest_count' => 999]);
        $st = $this->actingAsPerson($me)->get('/mypage')->original->getData()['calStates'][$p->id];
        $this->assertSame(['done', true], [$st['state'], $st['manual']]);

        // 1件ずつの登録はしない（作り直すなら先に戻す）
        GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT']);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertStatus(422);
        $this->assertSame([], $this->posted());

        // 戻す＝未登録に戻る。作った・つないだ記録は戻せない
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$p->id.'/unmark')->assertOk();
        $this->assertSame(0, ProjectCalendarEvent::count());
        $this->assertSame([$p->id], $this->actingAsPerson($me)->get('/calendar-unregistered')->original->getData()['rows']->pluck('id')->all());
        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'e1']);
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$p->id.'/unmark')->assertStatus(422);
        $this->assertSame(1, ProjectCalendarEvent::count());

        // 権限：スタッフは押せない
        $s = PersonFactory::new()->staff()->create();
        $this->actingAsPerson($s)->postJson('/calendar-unregistered/'.$p->id.'/mark')->assertRedirect();
        $this->actingAsPerson($s)->get('/calendar-registered')->assertRedirect();
    }

    public function test_D招待で手で登録済みを数える(): void
    {
        $me = $this->me();
        $p = $this->project();
        $d = PersonFactory::new()->create(['name' => 'D一郎', 'office' => '東京', 'email' => 'd1@ikusa.co.jp']);
        \App\Models\Assignment::create(['project_id' => $p->id, 'staff_id' => $d->id, 'date' => $p->start_date->format('Y-m-d'), 'role' => 'D', 'status' => '確定']);
        \App\Support\ProjectEventCalendar::markManual($me, $p);
        $this->fakeGoogle();

        $res = $this->actingAsPerson($me)->postJson('/assign-director/invite-calendar', ['ym' => $p->start_date->format('Y-m')])->assertOk();
        $this->assertCount(1, $res->json('manual'));
        $this->assertSame([], $res->json('invited'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/calendars/'));
    }

    public function test_手でつなぐ_候補を選んでつなぐ・外す(): void
    {
        $me = $this->me();
        $p = $this->project(['client' => '株式会社OFS']);
        $other = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $p->start_date->format('Y-m-d'), 'client' => '別', 'content_names' => ['謎解き']]);
        $day = $p->start_date->format('Y-m-d');
        $this->google['list'][self::TOKYO] = [
            ['id' => 'h-x', 'summary' => '関係なさそうな予定', 'start' => ['date' => $day]],
            // 連日の終日予定（前日から翌日まで）＝その日にかかるので出る
            ['id' => 'h-long', 'summary' => 'OFS様 3日間', 'start' => ['date' => $p->start_date->copy()->subDay()->format('Y-m-d')], 'end' => ['date' => $p->start_date->copy()->addDays(2)->format('Y-m-d')]],
            ['id' => 'h-used', 'summary' => 'もうつないだ予定', 'start' => ['date' => $day]],
            ['id' => 'h-ecs', 'summary' => 'ECSが作った', 'start' => ['date' => $day], 'extendedProperties' => ['private' => ['ecsProjectId' => (string) $other->id]]],
            // もう無い案件（消して作り直した等）のためにECSが作った予定＝選べる（12/3「1/30 予定があるのに無いと出る」）
            ['id' => 'h-gone', 'summary' => '消した案件の予定', 'start' => ['date' => $day], 'extendedProperties' => ['private' => ['ecsProjectId' => 'P-gone']]],
        ];
        ProjectCalendarEvent::create(['project_id' => $other->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'h-used']);
        $this->fakeGoogle();

        $slots = $this->actingAsPerson($me)->getJson('/calendar-unregistered/'.$p->id.'/candidates')->assertOk()->json('slots');
        $this->assertSame(['main'], array_keys($slots));
        $this->assertSame(['h-long', 'h-x', 'h-gone'], array_column($slots['main']['events'], 'id'), '同じ企業名が上・ほかの案件の予定は出さない');
        $this->assertTrue($slots['main']['events'][0]['match']);
        // 選べない予定は、どの案件につながっているかを見せる
        $this->assertSame(['もうつないだ予定', 'ECSが作った'], array_column($slots['main']['hidden'], 'summary'));
        $this->assertStringContainsString('別', $slots['main']['hidden'][0]['owner']);

        // 選ばない・候補にない予定は断る
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['main' => '']])->assertStatus(422);
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['main' => 'h-used']])->assertStatus(422);
        $this->assertFalse(ProjectCalendarEvent::where('project_id', $p->id)->exists());

        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['main' => 'h-x']])->assertOk()->assertJson(['linked' => 1]);
        $rows = ProjectCalendarEvent::where('project_id', $p->id)->get()->keyBy('kind');
        $this->assertSame(['h-x', true, $me->id], [$rows['main']->google_event_id, $rows['main']->linked, $rows['main']->registered_by]);
        $this->assertSame('', $rows['hand_link']->google_event_id);
        $this->assertSame([], $this->posted(), '作らない');
        Http::assertNotSent(fn ($r) => in_array($r->method(), ['PATCH', 'DELETE'], true));

        // 登録済みに「手でつないだ」・「↻ 直す」が出る・押しても確認するまで書かない（2026-12-23）
        $reg = $this->actingAsPerson($me)->get('/calendar-registered')->assertOk()->original->getData()['rows'];
        $this->assertSame('手でつないだ', $reg->firstWhere('id', $p->id)['how']);
        $st = \App\Support\ProjectEventCalendar::state($p->fresh());
        $this->assertSame(['stale', true], [$st['state'], $st['handLinked']]);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk()->assertJson(['confirm' => true]);

        // 外す＝記録だけ消す（Googleは触らない）
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$p->id.'/unmark')->assertOk();
        $this->assertFalse(ProjectCalendarEvent::where('project_id', $p->id)->exists());
        Http::assertNotSent(fn ($r) => in_array($r->method(), ['PATCH', 'DELETE', 'POST'], true) && str_contains($r->url(), '/calendars/'));

        // スタッフ・未連携は使えない
        $s = PersonFactory::new()->staff()->create();
        $this->actingAsPerson($s)->getJson('/calendar-unregistered/'.$p->id.'/candidates')->assertRedirect();
        $this->actingAsPerson($s)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['main' => 'h-x']])->assertRedirect();
        $me2 = PersonFactory::new()->create(['name' => '未連携', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
        $this->actingAsPerson($me2)->getJson('/calendar-unregistered/'.$p->id.'/candidates')->assertStatus(422)->assertJson(['needLink' => true]);
    }

    public function test_手でつなぐ_連日の2日目は1日目につないだ予定も選べる(): void
    {
        $me = $this->me();
        $d1 = $this->project(['client' => 'OFS', 'date_type' => '本番']);
        $d2 = ProjectFactory::new()->create(['office' => '東京', 'date_type' => '本番', 'parent_project_id' => $d1->id, 'start_date' => $d1->start_date->copy()->addDay()->format('Y-m-d'), 'client' => 'OFS', 'content_names' => ['捜査型謎解き']]);
        $other = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $d2->start_date->format('Y-m-d'), 'client' => '別', 'content_names' => ['謎解き']]);
        $this->google['list'][self::TOKYO] = [
            ['id' => 'long', 'summary' => 'OFS様 2日間', 'start' => ['date' => $d1->start_date->format('Y-m-d')]],
            ['id' => 'ecs1', 'summary' => 'ECSが1日目に作った', 'start' => ['date' => $d1->start_date->format('Y-m-d')], 'extendedProperties' => ['private' => ['ecsProjectId' => (string) $d1->id]]],
            ['id' => 'used', 'summary' => 'よその案件', 'start' => ['date' => $d2->start_date->format('Y-m-d')]],
        ];
        ProjectCalendarEvent::create(['project_id' => $d1->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'long']);
        ProjectCalendarEvent::create(['project_id' => $other->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'used']);
        $this->fakeGoogle();

        $ids = array_column($this->actingAsPerson($me)->getJson('/calendar-unregistered/'.$d2->id.'/candidates')->assertOk()->json('slots.main.events'), 'id');
        sort($ids);
        $this->assertSame(['ecs1', 'long'], $ids, '同じ連日の予定は出す・よその案件の予定は出さない');
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$d2->id.'/link', ['picks' => ['main' => 'long']])->assertOk();
    }

    public function test_手でつなぐ_複数日にまたがる予定はほかの案件につないであっても選べる(): void
    {
        $me = $this->me();
        $d = $this->project(['client' => 'JERA']);
        $day = $d->start_date->format('Y-m-d');
        $prev = $d->start_date->copy()->subDays(2)->format('Y-m-d');
        $next = $d->start_date->copy()->addDay()->format('Y-m-d');
        $other = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $prev, 'client' => 'JERA', 'content_names' => ['謎解き']]);
        $this->google['list'][self::TOKYO] = [
            ['id' => 'span', 'summary' => '会場設営 JERA様', 'start' => ['dateTime' => $prev.'T00:00:00+09:00'], 'end' => ['dateTime' => $next.'T00:00:00+09:00']],
            ['id' => 'allspan', 'summary' => 'JERA様 終日', 'start' => ['date' => $prev], 'end' => ['date' => $next]],
            ['id' => 'one', 'summary' => 'よその1日', 'start' => ['date' => $day], 'end' => ['date' => $next]],
        ];
        foreach (['span' => 'main', 'allspan' => 'office_copy', 'one' => 'main#2'] as $ev => $k) {
            ProjectCalendarEvent::create(['project_id' => $other->id, 'kind' => $k, 'calendar_id' => self::TOKYO, 'google_event_id' => $ev, 'linked' => true]);
        }
        $this->fakeGoogle();

        $events = collect($this->actingAsPerson($me)->getJson('/calendar-unregistered/'.$d->id.'/candidates')->assertOk()->json('slots.main.events'));
        $this->assertSame(['allspan', 'span'], $events->pluck('id')->sort()->values()->all(), '連日の予定は出す・1日だけの予定は🔒のまま');
        $this->assertStringEndsWith('（連日）', $events->firstWhere('id', 'span')['when']);
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$d->id.'/link', ['picks' => ['main' => ['span', 'allspan']]])->assertOk()->assertJson(['linked' => 2]);
    }
    public function test_連日は終日の予定を1本にまとめて全部の日でつなぐ(): void
    {
        $me = $this->me();
        $d1 = $this->project(['client' => 'JERA', 'date_type' => '本番', 'lodging' => '前泊有']);
        $mk = fn (int $add) => ProjectFactory::new()->create(['office' => '東京', 'date_type' => '本番', 'parent_project_id' => $d1->id,
            'start_date' => $d1->start_date->copy()->addDays($add)->format('Y-m-d'), 'client' => 'JERA', 'content_names' => ['捜査型謎解き'],
            'sales_owners' => ['八重'], 'lodging' => '前泊有']);
        $d2 = $mk(1);
        $d3 = $mk(2);
        $d5 = $mk(4);   // 1日あいている＝別の1本
        $this->fakeGoogle();

        // 2日目から登録：1日目〜3日目の1本（中身は1日目の案件）。前泊は最初の日だけ＝2日目では作らない
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$d2->id.'/register')->assertOk();
        $posts = $this->posted();
        $this->assertCount(1, $posts);
        $this->assertSame([$d1->start_date->format('Y-m-d'), $d1->start_date->copy()->addDays(3)->format('Y-m-d'), (string) $d1->id],
            [$posts[0]['start']['date'], $posts[0]['end']['date'], $posts[0]['extendedProperties']['private']['ecsProjectId']]);
        $id = ProjectCalendarEvent::where('project_id', $d2->id)->where('kind', 'main')->value('google_event_id');

        // 1日目・3日目は同じ1本につなぐ（新しく作らない）。1日目は前泊だけ作る
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$d1->id.'/register')->assertOk();
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$d3->id.'/register')->assertOk();
        $this->assertSame(2, count($this->posted()));
        $this->assertStringStartsWith('【前泊】', $this->posted()[1]['summary']);
        $this->assertSame([$id, $id, $id], array_map(fn ($p) => ProjectCalendarEvent::where("project_id", $p->id)->where("kind", "main")->value("google_event_id"), [$d1, $d2, $d3]));

        // 間のあいた日は別の1本
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$d5->id.'/register')->assertOk();
        $this->assertSame(4, count($this->posted()));   // 1日だけの日は本番＋前泊
        $this->assertSame($d5->start_date->format('Y-m-d'), $this->posted()[2]['start']['date']);

        // 1日だけ外しても、ほかの日がつないでいる1本は Google から消さない
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$d2->id.'/remove')->assertOk()->assertJson(['kept' => 1]);
        $this->assertSame(0, collect(Http::recorded())->filter(fn ($x) => $x[0]->method() === 'DELETE')->count());
    }
    public function test_手でつなぐ_ARENAは枠ごと・一部だけでもよい・D招待は予定IDの行だけ(): void
    {
        $me = $this->me();
        $p = $this->project(['client' => 'BTS', 'content_names' => ['ARENA場所貸し(用途記入)'], 'event_start_time' => '12:00', 'event_end_time' => '21:00']);
        $day = $p->start_date->format('Y-m-d');
        $this->google['list'][self::ARENA] = [
            ['id' => 'a-all', 'summary' => 'BTS様', 'start' => ['date' => $day]],
            ['id' => 'a-t', 'summary' => 'BTS様', 'start' => ['dateTime' => $day.'T12:00:00+09:00'], 'end' => ['dateTime' => $day.'T21:00:00+09:00']],
        ];
        $this->fakeGoogle();

        $slots = $this->actingAsPerson($me)->getJson('/calendar-unregistered/'.$p->id.'/candidates')->assertOk()->json('slots');
        $this->assertSame(['arena_allday', 'arena_timed', 'office_copy'], array_keys($slots));
        $this->assertSame('12:00〜21:00', collect($slots['arena_timed']['events'])->firstWhere('id', 'a-t')['when']);

        // 同じ予定を2つの枠には断る
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['arena_allday' => 'a-all', 'arena_timed' => 'a-all']])->assertStatus(422);
        // 拠点コピーは空のまま2枠だけ
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['arena_allday' => 'a-all', 'arena_timed' => 'a-t', 'office_copy' => '']])
            ->assertOk()->assertJson(['linked' => 2]);
        $this->assertSame(['arena_allday' => 'a-all', 'arena_timed' => 'a-t', 'hand_link' => ''],
            ProjectCalendarEvent::where('project_id', $p->id)->orderBy('kind')->pluck('google_event_id', 'kind')->all());

        // D招待：予定IDのある2本だけに招待（目印の行は飛ばす）
        $d = PersonFactory::new()->create(['name' => 'D一郎', 'office' => '東京', 'email' => 'd1@ikusa.co.jp']);
        \App\Models\Assignment::create(['project_id' => $p->id, 'staff_id' => $d->id, 'date' => $day, 'role' => 'D', 'status' => '確定']);
        $res = $this->actingAsPerson($me)->postJson('/assign-director/invite-calendar', ['ym' => $p->start_date->format('Y-m')])->assertOk();
        $this->assertCount(1, $res->json('invited'));
        $this->assertSame([['email' => 'd1@ikusa.co.jp']], $this->google['attendees']['a-all']);
        $this->assertSame([['email' => 'd1@ikusa.co.jp']], $this->google['attendees']['a-t']);
    }

    public function test_手でつなぐ_1つの枠に複数つなげる・APIはもとの枠の名前(): void
    {
        $me = $this->me();
        $p = $this->project(['client' => 'BTS', 'content_names' => ['ARENA場所貸し(用途記入)'], 'event_start_time' => '12:00', 'event_end_time' => '21:00']);
        $day = $p->start_date->format('Y-m-d');
        $this->google['list'][self::ARENA] = [
            ['id' => 'a-all', 'summary' => 'BTS様', 'start' => ['date' => $day]],
            ['id' => 'a-t1', 'summary' => 'BTS様 午前', 'start' => ['dateTime' => $day.'T09:00:00+09:00'], 'end' => ['dateTime' => $day.'T12:00:00+09:00']],
            ['id' => 'a-t2', 'summary' => 'BTS様 午後', 'start' => ['dateTime' => $day.'T12:00:00+09:00'], 'end' => ['dateTime' => $day.'T21:00:00+09:00']],
        ];
        $this->fakeGoogle();

        // 同じ予定を2つの枠には断る（並びで送っても）
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['arena_allday' => ['a-all'], 'arena_timed' => ['a-all', 'a-t1']]])->assertStatus(422);

        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['arena_allday' => ['a-all'], 'arena_timed' => ['a-t1', 'a-t2']]])
            ->assertOk()->assertJson(['linked' => 3]);
        $this->assertSame(['arena_allday' => 'a-all', 'arena_timed' => 'a-t1', 'arena_timed#2' => 'a-t2', 'hand_link' => ''],
            ProjectCalendarEvent::where('project_id', $p->id)->orderBy('kind')->pluck('google_event_id', 'kind')->all());
        $this->assertSame('arena_timed', \App\Support\ProjectEventCalendar::baseKind('arena_timed#2'));
        $this->assertSame('main', \App\Support\ProjectEventCalendar::baseKind('main'));

        // 外すと全部消える
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$p->id.'/unmark')->assertOk();
        $this->assertFalse(ProjectCalendarEvent::where('project_id', $p->id)->exists());
    }

    public function test_巻き取り案件は巻き取り先のカレンダーの予定にもつなげる(): void
    {
        $me = $this->me();
        $osaka = 'osaka@group.calendar.google.com';
        \App\Support\EventCalendars::saveOffice('大阪', $osaka);
        $p = $this->project(['client' => '太陽誘電株式会社']);
        $help = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $p->start_date->format('Y-m-d'), 'client' => '太陽誘電株式会社', 'content_names' => ['謎解き']]);
        \App\Models\ProjectShare::create(['project_id' => $p->id, 'office' => '大阪', 'kind' => '巻き取り']);
        \App\Models\ProjectShare::create(['project_id' => $help->id, 'office' => '大阪', 'kind' => 'ヘルプ']);
        $day = $p->start_date->format('Y-m-d');
        $this->google['list'][self::TOKYO] = [];
        $this->google['list'][$osaka] = [['id' => 'o-1', 'summary' => '【確定東→阪】電脳_太陽誘電株式会社様59名_14-16_南', 'start' => ['date' => $day]]];
        $this->fakeGoogle();

        // 手でつなぐ：大阪のカレンダーの予定も出る（ヘルプの案件には出ない）
        $ev = $this->actingAsPerson($me)->getJson('/calendar-unregistered/'.$p->id.'/candidates')->assertOk()->json('slots.main.events');
        $this->assertSame([['o-1', '大阪', $osaka]], array_map(fn ($e) => [$e['id'], $e['office'], $e['calendar']], $ev));
        $this->assertSame([], $this->actingAsPerson($me)->getJson('/calendar-unregistered/'.$help->id.'/candidates')->json('slots.main.events'));

        $this->actingAsPerson($me)->postJson('/calendar-unregistered/'.$p->id.'/link', ['picks' => ['main' => ['o-1']]])->assertOk();
        $row = ProjectCalendarEvent::where('project_id', $p->id)->where('kind', 'main')->sole();
        $this->assertSame([$osaka, 'o-1'], [$row->calendar_id, $row->google_event_id], '予定が入っている大阪のカレンダーを覚える');

        // まとめてつなぐ：巻き取り先の予定にも1件ならつなぐ・「手でつないだ」あつかい（直すで作り直さない）
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$p->id.'/unmark')->assertOk();
        $help->delete();
        $this->actingAsPerson($me)->postJson('/calendar-unregistered/link-all')->assertOk();
        $this->assertSame(['hand_link' => '', 'main' => 'o-1'], ProjectCalendarEvent::where('project_id', $p->id)->orderBy('kind')->pluck('google_event_id', 'kind')->all());
        $this->assertSame($osaka, ProjectCalendarEvent::where('project_id', $p->id)->where('kind', 'main')->value('calendar_id'));
        $this->assertTrue(\App\Support\ProjectEventCalendar::state($p->fresh())['handLinked'] ?? false);
        $this->assertSame([], $this->posted(), '予定は作らない');
    }

    public function test_作った予定を外す_Googleからも消す_手で消してあっても戻る(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->fakeGoogle();
        $this->google['del'] = ['gone1' => 404, 'deny1' => 403];
        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'gone1', 'linked' => false]);
        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'setup', 'calendar_id' => self::TOKYO, 'google_event_id' => 'own1', 'linked' => true]);

        // 登録済みに「外す」が出る
        $this->actingAsPerson($me)->get('/calendar-registered')->assertOk()->assertSee('cu-remove', false);

        // 手で消してあった予定（404）も外れる。つないだ手作りの予定は Google に DELETE しない
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$p->id.'/remove')->assertOk()->assertJson(['ok' => true, 'deleted' => 1, 'kept' => 1]);
        $this->assertSame(0, ProjectCalendarEvent::count());
        $dels = collect(Http::recorded())->map(fn ($x) => $x[0])->filter(fn ($r) => $r->method() === 'DELETE')->map(fn ($r) => $r->url())->values()->all();
        $this->assertCount(1, $dels);
        $this->assertStringEndsWith('/gone1', $dels[0]);
        $this->assertSame([$p->id], $this->actingAsPerson($me)->get('/calendar-unregistered')->original->getData()['rows']->pluck('id')->all());

        // 消せなかった予定は記録を残す（二重に作らないため）
        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'deny1', 'linked' => false]);
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$p->id.'/remove')->assertStatus(422);
        $this->assertSame(1, ProjectCalendarEvent::count());

        // 手で登録済みは「外す」の対象外。未連携は連携を求める。スタッフは押せない
        ProjectCalendarEvent::query()->delete();
        \App\Support\ProjectEventCalendar::markManual($me, $p);
        $this->actingAsPerson($me)->postJson('/calendar-registered/'.$p->id.'/remove')->assertStatus(422);
        $this->assertSame(1, ProjectCalendarEvent::count());
        $other = $this->me(false);
        $other->update(['name' => '別']);
        $p->update(['sales_owners' => ['別']]);
        $this->actingAsPerson($other)->postJson('/calendar-registered/'.$p->id.'/remove')->assertStatus(422)->assertJson(['needLink' => true]);
        $s = PersonFactory::new()->staff()->create();
        $this->actingAsPerson($s)->postJson('/calendar-registered/'.$p->id.'/remove')->assertRedirect();
    }
    // ===== つないだ予定を直す（2026-12-23 小沼さん） =====

    /** 送った上書き（予定ID => 中身）。 */
    private function patched(): array
    {
        return collect(Http::recorded())->map(fn ($x) => $x[0])->filter(fn ($r) => $r->method() === 'PATCH')
            ->mapWithKeys(fn ($r) => [rawurldecode(basename(parse_url($r->url(), PHP_URL_PATH))) => $r->data()])->all();
    }

    private function linkRow(Project $p, string $kind, string $eventId, array $over = []): ProjectCalendarEvent
    {
        return ProjectCalendarEvent::create($over + ['project_id' => $p->id, 'kind' => $kind, 'calendar_id' => self::TOKYO,
            'google_event_id' => $eventId, 'linked' => true, 'registered_at' => Carbon::now()]);
    }

    public function test_つないだ予定を直す_はじめだけ確認・メモと場所を残す(): void
    {
        $me = $this->me();
        $p = $this->project(['location' => null]);
        $day = $p->start_date->format('Y-m-d');
        $this->google['event']['hand1'] = ['summary' => '【確定東】式典運営_OFS様_未定_八重', 'description' => "搬入は裏口から\n電話 内線12",
            'start' => ['dateTime' => $day.'T10:00:00+09:00'], 'end' => ['dateTime' => $day.'T12:00:00+09:00']];
        $this->fakeGoogle();
        $this->linkRow($p, 'main', 'hand1');
        $url = '/project-calendar/'.$p->id.'/register';

        // 確認するまで何も書かない
        $res = $this->actingAsPerson($me)->postJson($url)->assertOk()->assertJson(['confirm' => true]);
        $this->assertSame('【確定東】式典運営_OFS様_未定_八重', $res->json('changes.0.before'));
        $this->assertSame('【確定東】捜査_OFS様100名_13-17_八重', $res->json('changes.0.after'));
        $this->assertSame([], $this->patched());
        $this->assertNull(ProjectCalendarEvent::sole()->fingerprint);

        $this->actingAsPerson($me)->postJson($url, ['confirmed' => true])->assertOk()->assertJson(['updated' => 1, 'state' => ['state' => 'done']]);
        $b = $this->patched()['hand1'];
        $this->assertSame('【確定東】捜査_OFS様100名_13-17_八重', $b['summary']);
        $this->assertStringStartsWith("搬入は裏口から\n電話 内線12\n\nECSの案件ページ：", $b['description']);
        $this->assertStringContainsString(rawurlencode((string) $p->id), $b['description']);
        $this->assertArrayNotHasKey('location', $b, 'ECSの場所が空なら、手で入れた場所を消さない');
        $this->assertArrayNotHasKey('extendedProperties', $b);
        $this->assertArrayNotHasKey('start', $b, '時刻つきの予定は、手で入れた時間を残す');
        $this->assertArrayNotHasKey('end', $b);
        $this->assertStringContainsString('10:00〜12:00', $res->json('changes.0.afterWhen'));
        $this->assertSame([], $this->posted(), '新しく作らない');
        $this->assertTrue(ProjectCalendarEvent::sole()->linked);

        // 2回目からは聞かない。ECSの文は増えない・メモは残る
        $this->google['event']['hand1']['description'] = $b['description'];
        $p->update(['guest_count' => 500]);
        $this->assertSame('stale', \App\Support\ProjectEventCalendar::state($p->fresh())['state']);
        $this->actingAsPerson($me)->postJson($url)->assertOk()->assertJsonMissing(['confirm' => true])->assertJson(['updated' => 1]);
        $b2 = $this->patched()['hand1'];
        $this->assertStringContainsString('500名', $b2['summary']);
        $this->assertSame($b['description'], $b2['description']);
        $this->assertSame(1, substr_count($b2['description'], 'ECSから登録'));
    }

    public function test_つないだ予定の日時_時刻つきは日付だけ動かす・終日は終日で動かす(): void
    {
        $me = $this->me();
        $p = $this->project();
        $old = $p->start_date->copy()->subDays(3)->format('Y-m-d');
        $next = $p->start_date->copy()->subDays(2)->format('Y-m-d');
        $day = $p->start_date->format('Y-m-d');
        $this->google['event'] = [
            // Googleは世界標準時で返すこともある（22:00〜翌1:00・日をまたぐ）
            't1' => ['summary' => '手作り', 'start' => ['dateTime' => $old.'T13:00:00Z'], 'end' => ['dateTime' => $old.'T16:00:00Z']],
            'd1' => ['summary' => '手作り', 'start' => ['date' => $old], 'end' => ['date' => $next]],
        ];
        $this->fakeGoogle();
        $row = $this->linkRow($p, 'main', 't1');
        $url = '/project-calendar/'.$p->id.'/register';

        $when = $this->actingAsPerson($me)->postJson($url)->assertOk()->json('changes.0.afterWhen');
        $this->assertSame($p->start_date->format('n/j').' 22:00〜01:00', $when, '確認の窓にも、動かしたあとの日時を出す');
        $this->actingAsPerson($me)->postJson($url, ['confirmed' => true])->assertOk()->assertJson(['updated' => 1]);
        $b = $this->patched()['t1'];
        $this->assertSame([$day.'T22:00:00+09:00', null], [$b['start']['dateTime'], $b['start']['date']]);
        $this->assertSame($p->start_date->copy()->addDay()->format('Y-m-d').'T01:00:00+09:00', $b['end']['dateTime']);

        $row->update(['google_event_id' => 'd1', 'fingerprint' => null]);
        $this->actingAsPerson($me)->postJson($url, ['confirmed' => true])->assertOk()->assertJson(['updated' => 1]);
        $this->assertSame(['date' => $day, 'dateTime' => null, 'timeZone' => null], $this->patched()['d1']['start']);
    }

    public function test_巻き取り先の印は題名に付く・手で書いた印は消さない(): void
    {
        $me = $this->me();
        $p = $this->project();
        \App\Models\ProjectShare::create(['project_id' => $p->id, 'office' => '名古屋', 'kind' => 'ヘルプ']);
        $this->assertStringStartsWith('【確定東】', EventCalendarTitle::for($p->fresh()), 'ヘルプには付けない');

        // ECSに巻き取りが入っていない・手で「→阪」と書いてある＝残す（何度直しても）
        $this->google['event']['h'] = ['summary' => '【A東→阪】式典_OFS様', 'start' => ['date' => $p->start_date->format('Y-m-d')]];
        $this->fakeGoogle();
        $this->linkRow($p, 'main', 'h', ['title' => EventCalendarTitle::for($p->fresh())]);
        $url = '/project-calendar/'.$p->id.'/register';
        $this->assertStringStartsWith('【確定東→阪】捜査_', $this->actingAsPerson($me)->postJson($url)->assertOk()->json('changes.0.after'));
        foreach ([100, 200] as $n) {
            $p->update(['guest_count' => $n]);
            $this->actingAsPerson($me)->postJson($url, ['confirmed' => true])->assertOk()->assertJson(['updated' => 1, 'state' => ['state' => 'done']]);
            $this->google['event']['h']['summary'] = $this->patched()['h']['summary'];
            $this->assertSame('【確定東→阪】捜査_OFS様'.$n.'名_13-17_八重', $this->google['event']['h']['summary']);
        }

        // ECSに巻き取りを入れる＝ECSの題名にも付く（二重にならない）。やめたら外れる
        $share = \App\Models\ProjectShare::create(['project_id' => $p->id, 'office' => '大阪', 'kind' => '巻き取り']);
        $this->assertSame('【確定東→阪】捜査_OFS様200名_13-17_八重', EventCalendarTitle::for($p->fresh()));
        $this->actingAsPerson($me)->postJson($url)->assertOk()->assertJson(['updated' => 1]);
        $this->assertSame('【確定東→阪】捜査_OFS様200名_13-17_八重', $this->patched()['h']['summary']);
        $share->delete();
        $this->actingAsPerson($me)->postJson($url)->assertOk()->assertJson(['updated' => 1]);
        $this->assertSame('【確定東】捜査_OFS様200名_13-17_八重', $this->patched()['h']['summary']);
    }

    public function test_手でつないだARENAは_つないだ枠だけ直す(): void
    {
        $me = $this->me();
        $p = $this->project(['client' => 'BTS', 'content_names' => ['ARENA場所貸し(用途記入)'], 'event_start_time' => '12:00', 'event_end_time' => '21:00']);
        $this->fakeGoogle();
        $this->linkRow($p, 'arena_allday', 'a-all', ['calendar_id' => self::ARENA]);
        $this->linkRow($p, 'arena_timed', 'a-t1', ['calendar_id' => self::ARENA]);
        $this->linkRow($p, 'arena_timed#2', 'a-t2', ['calendar_id' => self::ARENA]);
        $this->linkRow($p, 'hand_link', '', ['calendar_id' => '']);

        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register', ['confirmed' => true])
            ->assertOk()->assertJson(['updated' => 1, 'created' => 0, 'state' => ['state' => 'done', 'handLinked' => true]]);
        $this->assertSame(['a-all'], array_keys($this->patched()), '2つつないだ枠は直さない');
        $this->assertSame([], $this->posted(), '選ばなかった枠（拠点のコピー）は作らない');
        $this->assertSame(4, ProjectCalendarEvent::count());
    }

    public function test_手でつないだ予定は入っているカレンダーで直す・消されていたら作らず知らせる(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->fakeGoogle();
        $this->linkRow($p, 'main', 'o-1', ['calendar_id' => 'osaka@group.calendar.google.com']);
        $this->linkRow($p, 'hand_link', '', ['calendar_id' => '']);
        $url = '/project-calendar/'.$p->id.'/register';

        $this->actingAsPerson($me)->postJson($url, ['confirmed' => true])->assertOk()->assertJson(['updated' => 1, 'state' => ['state' => 'done']]);
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains(rawurldecode($r->url()), 'osaka@group.calendar.google.com/events/o-1'));

        $this->google['event']['o-1'] = ['status' => 'cancelled'];
        $p->update(['guest_count' => 7]);
        $res = $this->actingAsPerson($me)->postJson($url)->assertOk()->assertJson(['failed' => 1, 'updated' => 0]);
        $this->assertStringContainsString('見つかりません', $res->json('errors.0'));
        $this->assertSame([], $this->posted());
    }

    public function test_別の案件ともつながっている予定は直さない・連日は1回でそろう(): void
    {
        $me = $this->me();
        $p = $this->project(['date_type' => '本番']);
        $other = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $p->start_date->format('Y-m-d'), 'client' => '別', 'content_names' => ['謎解き']]);
        $d2 = ProjectFactory::new()->create(['office' => '東京', 'date_type' => '本番', 'parent_project_id' => $p->id,
            'start_date' => $p->start_date->copy()->addDay()->format('Y-m-d'), 'client' => 'OFS', 'content_names' => ['捜査型謎解き']]);
        $this->fakeGoogle();
        $this->linkRow($p, 'main', 'long');
        $this->linkRow($d2, 'main', 'long');
        $x = $this->linkRow($other, 'main', 'long');
        $state = fn (Project $q) => \App\Support\ProjectEventCalendar::state($q->fresh())['state'];

        $this->assertSame(['done', 'done', 'done'], [$state($p), $state($d2), $state($other)]);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register', ['confirmed' => true])->assertOk();
        $this->assertSame([], $this->patched());

        // 別の案件が外れたら直せる。連日の2日目も、同じ1本なので一緒に「上書きずみ」になる
        $x->delete();
        $this->assertSame(['stale', 'stale'], [$state($p), $state($d2)]);
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register', ['confirmed' => true])->assertOk()->assertJson(['updated' => 1]);
        $this->assertSame(['done', 'done'], [$state($p), $state($d2)]);
    }

    public function test_連日の1日目が手作りの予定なら_2日目の登録でも確認する(): void
    {
        $me = $this->me();
        $d1 = $this->project(['date_type' => '本番']);
        $d2 = ProjectFactory::new()->create(['office' => '東京', 'date_type' => '本番', 'parent_project_id' => $d1->id,
            'start_date' => $d1->start_date->copy()->addDay()->format('Y-m-d'), 'client' => 'OFS', 'content_names' => ['捜査型謎解き']]);
        $this->google['event']['hand1'] = ['summary' => '手作り', 'description' => 'メモ', 'start' => ['date' => $d1->start_date->format('Y-m-d')]];
        $this->fakeGoogle();
        $this->linkRow($d1, 'main', 'hand1');

        $this->actingAsPerson($me)->postJson('/project-calendar/'.$d2->id.'/register')->assertOk()->assertJson(['confirm' => true]);
        $this->assertSame([], $this->patched());
        $this->assertSame(1, ProjectCalendarEvent::count());
        $this->actingAsPerson($me)->postJson('/project-calendar/'.$d2->id.'/register', ['confirmed' => true])->assertOk()->assertJson(['linked' => 1]);
        $this->assertStringStartsWith('メモ', $this->patched()['hand1']['description']);
        $this->assertSame([], $this->posted());
    }

    public function test_登録済みの一覧に直すボタンの材料が出る・前からつないだ分も出る(): void
    {
        $me = $this->me();
        $p = $this->project();
        $made = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $p->start_date->format('Y-m-d'), 'client' => '作った', 'content_names' => ['謎解き']]);
        $this->fakeGoogle();
        $fp = fn (Project $q) => \App\Support\ProjectEventCalendar::fingerprint(\App\Support\ProjectEventCalendar::plan($q->fresh())['items']['main']);
        $this->linkRow($p, 'main', 'hand1', ['fingerprint' => $fp($p)]);
        $this->linkRow($made, 'main', 'own1', ['linked' => false, 'fingerprint' => $fp($made)]);
        $sib = $this->linkRow($made, 'office_copy', 'own1', ['fingerprint' => 'keep']);   // ECSが作った1本につながった控え

        (require database_path('migrations/2026_12_23_000001_ask_before_overwriting_linked_events.php'))->up();
        $this->assertNull(ProjectCalendarEvent::where('google_event_id', 'hand1')->sole()->fingerprint);
        $this->assertSame('keep', $sib->fresh()->fingerprint);
        $sib->delete();

        $data = $this->actingAsPerson($me)->get('/calendar-registered')->assertOk()->assertSee('cu-cal', false)->original->getData();
        $this->assertSame([(string) $p->id], array_map('strval', array_keys($data['calStates'])), '直すものがある案件だけ');
        $this->assertTrue($data['gcal']['linked']);
    }

    // ===== 自動（2026-12-23 小沼さん・CalendarFollow） =====

    public function test_案件を保存したら登録ずみの予定も自動で直る(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->fakeGoogle();
        $follow = function (array $over) use ($me, $p) {
            $this->actingAs($me);
            $p->fresh()->update($over);
            app(\App\Support\CalendarFollow::class)->flush();
        };

        // カレンダーに登録していない案件は、勝手に登録しない
        $follow(['guest_count' => 150]);
        $this->assertSame([], $this->posted());

        $this->actingAsPerson($me)->postJson('/project-calendar/'.$p->id.'/register')->assertOk();
        $row = ProjectCalendarEvent::sole();
        $follow(['guest_count' => 200]);
        $this->assertStringContainsString('200名', $this->patched()[$row->google_event_id]['summary']);
        $this->assertSame('done', \App\Support\ProjectEventCalendar::state($p->fresh())['state']);

        // カレンダーに関係ない変更では送らない
        $count = fn () => collect(Http::recorded())->count();
        $before = $count();
        $follow(['ops_sheet_url' => 'https://example.com/x']);
        $this->assertSame($before, $count());

        // Google側で消された予定は、自動では作り直さない（ボタンは残る）
        $this->google['patch'] = 404;
        $posts = count($this->posted());
        $follow(['guest_count' => 300]);
        $this->assertCount($posts, $this->posted());
        $this->assertSame('stale', \App\Support\ProjectEventCalendar::state($p->fresh())['state']);

        // 巻き取り先を付けたら題名も直る
        $this->google['patch'] = 200;
        $this->actingAs($me);
        \App\Models\ProjectShare::create(['project_id' => $p->id, 'office' => '大阪', 'kind' => '巻き取り']);
        app(\App\Support\CalendarFollow::class)->flush();
        $this->assertStringContainsString('→阪', $this->patched()[$row->google_event_id]['summary']);
    }

    public function test_自動では_はじめての上書きと未連携の人の保存では書かない(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->fakeGoogle();
        $this->linkRow($p, 'main', 'hand1');
        $this->actingAs($me);
        $p->update(['guest_count' => 200]);
        app(\App\Support\CalendarFollow::class)->flush();
        $this->assertSame([], $this->patched(), '手で作った予定のはじめての上書きは、人が確認してから');

        ProjectCalendarEvent::query()->update(['linked' => false, 'fingerprint' => 'old']);
        GoogleCalendarLink::query()->delete();
        $p->fresh()->update(['guest_count' => 300]);
        app(\App\Support\CalendarFollow::class)->flush();
        $this->assertSame([], $this->patched());
    }

    public function test_Dが確定になったら自動で招待・替わったら外す(): void
    {
        $me = $this->me();
        $p = $this->project();
        $day = $p->start_date->format('Y-m-d');
        $d1 = PersonFactory::new()->create(['name' => 'D一郎', 'office' => '東京', 'email' => 'd1@ikusa.co.jp']);
        $d2 = PersonFactory::new()->create(['name' => 'D二郎', 'office' => '東京', 'email' => 'd2@ikusa.co.jp']);
        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'ev1']);
        $this->google['attendees']['ev1'] = [['email' => 'hand@ikusa.co.jp']];
        $this->fakeGoogle();
        $this->actingAs($me);
        $flush = fn () => app(\App\Support\CalendarFollow::class)->flush();
        $guests = fn () => array_column($this->google['attendees']['ev1'], 'email');

        $a = \App\Models\Assignment::create(['project_id' => $p->id, 'staff_id' => $d1->id, 'date' => $day, 'role' => 'D', 'status' => '仮']);
        $flush();
        $this->assertSame(['hand@ikusa.co.jp'], $guests(), '仮のうちは招待しない');

        // 画面の「この月の社員を確定」から（返事を返したあとに自動で動く）
        $this->actingAsPerson($me)->postJson('/assignments/confirm-month', ['ym' => $p->start_date->format('Y-m')])->assertOk()->assertJson(['confirmed' => 1]);
        $a->refresh();
        $this->assertSame(['hand@ikusa.co.jp', 'd1@ikusa.co.jp'], $guests());
        Http::assertNotSent(fn ($r) => $r->method() === 'PATCH' && isset($r['attendees']) && ! str_contains($r->url(), 'sendUpdates=none'));

        $a->update(['status' => '仮']);
        $flush();
        $this->assertSame(['hand@ikusa.co.jp', 'd1@ikusa.co.jp'], $guests(), '仮に戻しただけでは外さない');

        $a->update(['staff_id' => $d2->id, 'status' => '確定']);
        $flush();
        $this->assertSame(['hand@ikusa.co.jp', 'd2@ikusa.co.jp'], $guests());

        $a->delete();
        $flush();
        $this->assertSame(['hand@ikusa.co.jp'], $guests(), 'Dがいなくなったら、ECSが招待した人だけ外す');
    }

    public function test_スタッフは使えない(): void
    {
        $p = $this->project();
        $s = PersonFactory::new()->staff()->create();
        $this->actingAsPerson($s)->postJson('/project-calendar/'.$p->id.'/register')->assertRedirect();
        $this->actingAsPerson($s)->get('/calendar-unregistered')->assertRedirect();
    }
}
