<?php

namespace Tests\Feature;

use App\Models\GearCalendar;
use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use App\Support\GearCalendars;
use App\Support\OfficeOptions;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 車・音響機材の予約（Googleのリソースカレンダーへの招待）（2026-12-02 小沼さん）。正本＝App\Support\GearCalendars。
 *  ・押さえる＝案件の予定に機材をゲストとして足す（手で足したゲストは消さない・sendUpdates=none）
 *  ・埋まっていたら止める／外すは指定の機材だけ／未登録・未連携は案内
 *  ・食い違い a〜d・アサイン表の印・台帳は管理者以上だけ直せる
 */
class GearCalendarsTest extends TestCase
{
    use RefreshDatabase;

    private const TOKYO = 'ikusa@ikusa.co.jp';

    private const SANWA1 = 'c_1881hfnk30a0ugt2ie765b7rfrarc@resource.calendar.google.com';

    private const SANWA2 = 'c_188b69qjfs89eikunk5hll4pa7gr8@resource.calendar.google.com';

    private const SANWA3 = 'c_1888vi5qr9ptgg1rgsjjove75cm90@resource.calendar.google.com';

    private const CPRO_L = 'c_1889vr5j2m06ujp0ica21kvesel72@resource.calendar.google.com';

    private const CUBE = 'c_1888alo70o35mi1amavhm3sqrruue@resource.calendar.google.com';

    private const DAY = '2027-01-15';

    /** にせのGoogle。list＝カレンダーID => 予定一覧／att＝予定ID => ゲスト。 */
    private array $g = ['list' => [], 'att' => [], 'patch' => 200];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(function (HttpRequest $r) {
            $url = $r->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (! preg_match('#/calendars/([^/?]+)/events(/[^?]+)?#', $url, $m)) {
                return Http::response([], 500);
            }
            $cal = rawurldecode($m[1]);
            $id = isset($m[2]) && $m[2] !== '' ? rawurldecode(ltrim($m[2], '/')) : '';
            if ($r->method() === 'GET' && $id === '') {
                return Http::response(['items' => $this->g['list'][$cal] ?? []]);
            }
            if ($r->method() === 'GET') {
                return Http::response(['id' => $id, 'attendees' => $this->g['att'][$id] ?? []]);
            }
            if ($r->method() === 'PATCH' && $this->g['patch'] !== 200) {
                return Http::response([], $this->g['patch']);
            }
            if ($r->method() === 'PATCH') {
                // 機材は自動で受ける（Googleのリソースと同じ）。
                $this->g['att'][$id] = array_map(fn ($a) => ! empty($a['resource']) && ! isset($a['responseStatus']) ? $a + ['responseStatus' => 'accepted'] : $a, $r['attendees']);

                return Http::response(['id' => $id]);
            }

            return Http::response([], 500);
        });
    }

    private function me(bool $linked = true, string $perm = 'employee'): Person
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        $me = PersonFactory::new()->create(['name' => '八重', 'office' => '東京', 'permission' => $perm, 'must_onboard' => false]);
        if ($linked) {
            GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT', 'google_email' => 'yae@ikusa.co.jp']);
        }

        return $me;
    }

    private function project(array $over = [], ?string $eventId = 'E1'): Project
    {
        $p = ProjectFactory::new()->create($over + ['office' => '東京', 'start_date' => self::DAY, 'audio_equipment' => 'サンワ+会場音響', 'client' => 'OFS']);
        if ($eventId) {
            ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => $eventId]);
        }

        return $p;
    }

    private function gear(string $cal): GearCalendar
    {
        return GearCalendar::where('calendar_id', $cal)->firstOrFail();
    }

    /** 機材のカレンダーの予定（終日）。 */
    private function ev(string $id, string $summary, string $cal, string $status = 'accepted', string $day = self::DAY): array
    {
        $end = \Illuminate\Support\Carbon::parse($day)->addDay()->format('Y-m-d');

        return ['id' => $id, 'iCalUID' => $id.'@google.com', 'summary' => $summary, 'status' => 'confirmed',
            'start' => ['dateTime' => $day.'T00:00:00+09:00'], 'end' => ['dateTime' => $end.'T00:00:00+09:00'],
            'attendees' => [['email' => $cal, 'resource' => true, 'self' => true, 'responseStatus' => $status]]];
    }

    private function patches(): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn ($r) => $r->method() === 'PATCH')->values()->all();
    }

    public function test_台帳の初期値は東京の音響10台(): void
    {
        $this->assertSame(10, GearCalendar::where('office', '東京')->where('kind', 'audio')->count());
        // 名前はカレンダーの表記（12/3）：SANWA→サンワ・クラシックプロ→CLASSIC PRO・YAMAHAも結ぶ
        $this->assertSame('YAMAHA', $this->gear('c_188d5f5o3jmf8imuidejvilu6jrfk@resource.calendar.google.com')->option_label);
        $this->assertSame(3, GearCalendar::where('option_label', 'サンワ')->count());
        $this->assertSame(2, GearCalendar::where('option_label', 'CLASSIC PRO中')->count());
        $this->assertSame(0, GearCalendar::whereIn('option_label', ['SANWA', 'クラシックプロ大', 'クラシックプロ中', 'クラシックプロ小'])->count());
    }

    public function test_空いていれば押さえる・手で足したゲストは消さない(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->g['att']['E1'] = [['email' => 'hand@ikusa.co.jp', 'responseStatus' => 'accepted']];
        // 自分の案件の予定が機材のカレンダーに出ていても「埋まり」に数えない
        $this->g['list'][self::SANWA1] = [$this->ev('E1', '自分の案件', self::SANWA1)];

        // ボックス：SANWAの3台が候補（会場音響は候補にしない）・空き
        $box = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->assertOk()->json();
        $this->assertSame('ok', $box['state']);
        $this->assertSame(['サンワ'], array_column($box['candidates'], 'option'));
        $this->assertCount(3, $box['candidates'][0]['gears']);
        $this->assertTrue($box['candidates'][0]['gears'][0]['free']);

        $res = $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear(self::SANWA1)->id])
            ->assertOk()->json();
        $this->assertSame('accepted', $res['status']);

        $patch = $this->patches();
        $this->assertCount(1, $patch);
        $this->assertStringContainsString('sendUpdates=none', $patch[0]->url());
        $mails = array_column($this->g['att']['E1'], 'email');
        $this->assertSame(['hand@ikusa.co.jp', self::SANWA1], $mails);
        $this->assertTrue($this->g['att']['E1'][1]['resource']);

        // もう一度押しても重ならない
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear(self::SANWA1)->id])->assertOk()->assertJson(['already' => true]);
        $this->assertCount(1, $this->patches());

        // 押さえている機材に出る
        $box = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->json();
        $this->assertSame('【1号】東京サンワ', $box['held'][0]['label']);
        $this->assertSame('accepted', $box['held'][0]['status']);
    }

    public function test_埋まっていたら止める(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->g['list'][self::SANWA1] = [$this->ev('X9', '【確定東】ほかの案件', self::SANWA1)];

        $box = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->json();
        $g1 = $box['candidates'][0]['gears'][0];
        $this->assertFalse($g1['free']);
        $this->assertSame(['【確定東】ほかの案件'], $g1['busy']);

        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear(self::SANWA1)->id])
            ->assertStatus(422)->assertJsonFragment(['ok' => false]);
        $this->assertSame([], $this->patches());

        // 断られた予定・「予定なし」は埋まりに数えない
        $this->g['list'][self::SANWA1] = [$this->ev('X9', 'ことわった', self::SANWA1, 'declined')];
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear(self::SANWA1)->id])->assertOk();
    }

    public function test_外すのは指定の機材だけ(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->g['att']['E1'] = [
            ['email' => 'hand@ikusa.co.jp'],
            ['email' => self::SANWA1, 'resource' => true, 'responseStatus' => 'accepted'],
            ['email' => self::CUBE, 'resource' => true, 'responseStatus' => 'accepted'],
        ];
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/release', ['gear_id' => $this->gear(self::SANWA1)->id])
            ->assertOk()->assertJson(['removed' => 1]);
        $this->assertSame(['hand@ikusa.co.jp', self::CUBE], array_column($this->g['att']['E1'], 'email'));
        $this->assertStringContainsString('sendUpdates=none', $this->patches()[0]->url());
    }

    public function test_未登録・手で印だけ・未連携は案内(): void
    {
        $me = $this->me();
        $p = $this->project([], null);
        $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->assertOk()->assertJson(['state' => 'unregistered']);
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear(self::SANWA1)->id])
            ->assertStatus(422)->assertJsonFragment(['message' => '先にカレンダーに登録してください']);

        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'manual', 'calendar_id' => '', 'google_event_id' => '']);
        $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->assertOk()->assertJson(['state' => 'manual']);

        $other = $this->me(false);
        $this->actingAsPerson($other)->getJson('/gear/project/'.$p->id)->assertStatus(422)->assertJson(['needLink' => true]);
        $this->assertSame([], $this->patches());

        // 403（予定の変更の権限が無い）は日本語の案内
        $q = $this->project();
        $this->g['patch'] = 403;
        $msg = $this->actingAsPerson($me)->postJson('/gear/project/'.$q->id.'/hold', ['gear_id' => $this->gear(self::SANWA1)->id])->assertStatus(422)->json('message');
        $this->assertStringContainsString('権限がありません', $msg);
    }

    public function test_食い違いa〜dとアサイン表の印(): void
    {
        $me = $this->me();
        $a = $this->project(['audio_equipment' => 'サンワ'], 'EA');                          // a：押さえていない
        $ok = $this->project(['audio_equipment' => 'CUBE'], 'EOK');                         // 押さえ済み
        $cancel = $this->project(['audio_equipment' => 'サンワ', 'is_cancelled' => true], 'EC');   // c
        $decl = $this->project(['audio_equipment' => 'CLASSIC PRO大'], 'ED');              // d
        $none = $this->project(['audio_equipment' => '会場音響'], 'EN');                      // 対象外

        $this->g['list'][self::CUBE] = [$this->ev('EOK', 'OKの案件', self::CUBE)];
        $this->g['list'][self::SANWA2] = [$this->ev('EC', '中止の案件', self::SANWA2)];
        $this->g['list'][self::SANWA3] = [$this->ev('Z1', '手入れ1', self::SANWA3), $this->ev('Z2', '手入れ2', self::SANWA3)];   // b
        $this->g['list'][self::CPRO_L] = [$this->ev('ED', '断られた案件', self::CPRO_L, 'declined')];

        $view = $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()->assertSee('食い違い')->assertSee('【1号】東京サンワ');
        $issues = collect($view->original->getData()['issues']);
        $types = $issues->pluck('type')->all();
        $this->assertEqualsCanonicalizing(['a', 'b', 'c', 'd'], $types);
        $this->assertSame($a->id, $issues->firstWhere('type', 'a')['project_id']);
        $this->assertSame($cancel->id, $issues->firstWhere('type', 'c')['project_id']);
        $this->assertSame($decl->id, $issues->firstWhere('type', 'd')['project_id']);

        // アサイン表の印：✅＝押さえ済み／⚠＝押さえていない・断られた。中止・対象外には付かない。
        $marks = $this->actingAsPerson($me)->getJson('/gear/marks?month=2027-01')->assertOk()->json('marks');
        $this->assertFalse($marks[$a->id][0]['ok']);
        $this->assertTrue($marks[$ok->id][0]['ok']);
        $this->assertFalse($marks[$decl->id][0]['ok']);
        $this->assertArrayNotHasKey($cancel->id, $marks);
        $this->assertArrayNotHasKey($none->id, $marks);
        $this->assertStringContainsString('東京CUBE', $marks[$ok->id][0]['title']);

        // 未連携の人には印を出さない（表は壊さない）
        $this->actingAsPerson($this->me(false))->getJson('/gear/marks?month=2027-01')->assertOk()->assertJson(['ok' => false, 'marks' => []]);
        // アサイン表に印の入口がある
        $this->actingAsPerson($me)->get('/assign-sheet?month=2027-01')->assertOk()->assertSee('/gear/marks', false)->assertSee('audio-row', false);
    }

    public function test_台帳は管理者以上だけ直せる・社員は見るだけ(): void
    {
        $emp = $this->me(false);
        $gid = $this->gear(self::SANWA1)->id;
        $this->actingAsPerson($emp)->get('/settings')->assertOk()->assertSee('車・音響機材のカレンダー（台帳）')->assertSee(self::SANWA1, false)->assertDontSee('機材の台帳を保存');
        $this->actingAsPerson($emp)->post('/settings/gear-calendars', ['rows' => [$gid => ['label' => 'こわす', 'calendar_id' => 'x', 'office' => '東京', 'kind' => 'audio']]]);
        $this->assertSame('【1号】東京サンワ', $this->gear(self::SANWA1)->label);

        $mgr = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($mgr)->get('/settings')->assertOk()->assertSee('機材の台帳を保存');
        // 1台を止め（使うのチェックなし）、1台足す（URLごと貼っても中身だけ）
        $this->actingAsPerson($mgr)->post('/settings/gear-calendars', [
            'rows' => [$gid => ['label' => '【1号】東京サンワ', 'option_label' => 'サンワ', 'calendar_id' => self::SANWA1, 'office' => '東京', 'kind' => 'audio', 'sort' => 10]],
            'new' => ['label' => '名古屋サンワ', 'option_label' => 'サンワ', 'calendar_id' => 'https://calendar.google.com/calendar/embed?src=c_ngy%40resource.calendar.google.com', 'office' => '名古屋', 'kind' => 'audio', 'sort' => 10],
        ])->assertRedirect();
        $this->assertFalse($this->gear(self::SANWA1)->active);
        $this->assertSame('名古屋', $this->gear('c_ngy@resource.calendar.google.com')->office);
    }

    public function test_ほかの拠点の行は直せない・拠点の付け替えはAdministratorだけ(): void
    {
        $gid = $this->gear(self::SANWA1)->id;
        $osaka = PersonFactory::new()->create(['permission' => 'manager', 'office' => '大阪', 'must_onboard' => false]);
        $this->actingAsPerson($osaka)->post('/settings/gear-calendars', [
            'rows' => [$gid => ['label' => 'Yamaha（新）', 'calendar_id' => self::SANWA1, 'office' => '大阪', 'kind' => 'audio', 'active' => '1']],
        ])->assertRedirect();
        $g = $this->gear(self::SANWA1);
        $this->assertSame(['東京', '【1号】東京サンワ'], [$g->office, $g->label]);

        // 東京の管理者：ラベルは直せるが、拠点は付け替えられない
        $tokyo = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($tokyo)->post('/settings/gear-calendars', [
            'rows' => [$gid => ['label' => '【1号】東京サンワ改', 'calendar_id' => self::SANWA1, 'office' => '大阪', 'kind' => 'audio', 'active' => '1']],
        ]);
        $g = $this->gear(self::SANWA1);
        $this->assertSame(['東京', '【1号】東京サンワ改'], [$g->office, $g->label]);

        // Administrator は付け替えられる
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($admin)->post('/settings/gear-calendars', [
            'rows' => [$gid => ['label' => '【1号】東京サンワ', 'calendar_id' => self::SANWA1, 'office' => '名古屋', 'kind' => 'audio', 'active' => '1']],
        ]);
        $this->assertSame('名古屋', $this->gear(self::SANWA1)->office);
    }

    public function test_書き換えられた東京の行を元に戻す(): void
    {
        $car1 = 'c_188c0ojkjdssogcnkbgc56t5dbpv0@resource.calendar.google.com';
        GearCalendar::where('calendar_id', self::SANWA1)->update(['office' => '大阪', 'kind' => 'vehicle', 'label' => 'イクサカー1号', 'option_label' => 'イクサカー']);
        GearCalendar::where('calendar_id', $car1)->update(['office' => '大阪', 'kind' => 'audio', 'label' => 'Yamaha（旧）', 'option_label' => '音響']);
        $own = GearCalendar::create(['office' => '大阪', 'kind' => 'vehicle', 'label' => '大阪IKUSAカー', 'calendar_id' => 'c_osaka@resource.calendar.google.com', 'sort' => 5, 'active' => true]);

        (require database_path('migrations/2026_12_18_000001_restore_tokyo_gear_calendars.php'))->up();

        $g = $this->gear(self::SANWA1);
        $this->assertSame(['東京', 'audio', '【1号】東京サンワ', 'SANWA'], [$g->office, $g->kind, $g->label, $g->option_label]);
        $c = $this->gear($car1);
        $this->assertSame(['東京', 'vehicle', '【1号】東京IKUSAカー'], [$c->office, $c->kind, $c->label]);
        $this->assertSame('大阪IKUSAカー', $own->fresh()->label);
        $this->assertSame('大阪', $own->fresh()->office);
    }

    public function test_設定画面は選んだ拠点の行だけ出す・ほかの拠点の行は隠す(): void
    {
        $mgr = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $html = $this->actingAsPerson($mgr)->get('/settings?office=大阪')->assertOk()->getContent();
        // 東京の機材の行は隠れている（保存のときは今までどおり送られる＝消えない）
        $this->assertMatchesRegularExpression('/<tr data-set-office="東京"\s+hidden/', $html);
        $this->assertMatchesRegularExpression('/<tr data-set-office="大阪"\s*>/', $html);
        $this->assertStringContainsString('全拠点共通', $html);
        // 足す行の拠点は選んだ拠点
        $this->assertMatchesRegularExpression('/name="news\[0\]\[office\]".*?<option value="大阪" selected/s', $html);
    }

    public function test_足す行は5つ・まとめて保存・空の行は飛ばす・拠点は自分の拠点(): void
    {
        $mgr = PersonFactory::new()->create(['permission' => 'manager', 'office' => '大阪', 'must_onboard' => false]);
        $html = $this->actingAsPerson($mgr)->get('/settings')->assertOk()->getContent();
        $this->assertStringContainsString('name="news[4][label]"', $html);
        $this->assertStringNotContainsString('name="news[5][label]"', $html);
        $this->assertMatchesRegularExpression('/name="news\[0\]\[office\]".*?<option value="大阪" selected/s', $html);

        $before = GearCalendar::count();
        $this->actingAsPerson($mgr)->post('/settings/gear-calendars', [
            'news' => [
                ['label' => '大阪カー1', 'calendar_id' => 'c_osk1@resource.calendar.google.com', 'office' => '大阪', 'kind' => 'vehicle', 'sort' => 10],
                ['label' => '', 'calendar_id' => '', 'office' => '大阪', 'kind' => 'audio', 'sort' => 20],
                ['label' => '大阪音響1', 'calendar_id' => 'c_osk2@resource.calendar.google.com', 'office' => '大阪', 'kind' => 'audio', 'sort' => 30],
            ],
        ])->assertRedirect()->assertSessionHas('gear_calendars_status', '機材の台帳を保存しました。');
        $this->assertSame($before + 2, GearCalendar::count());
        $this->assertSame('大阪', $this->gear('c_osk2@resource.calendar.google.com')->office);
    }

    // ===== 車両（IKUSAカー・2026-12-02） =====

    private const CAR1 = 'c_188c0ojkjdssogcnkbgc56t5dbpv0@resource.calendar.google.com';

    private const CAR2 = 'c_188aigssu25sagajktssp2d2vveoq@resource.calendar.google.com';

    public function test_車が全部出払いの日は満車(): void
    {
        $me = $this->me();
        $cars = GearCalendar::where('office', '東京')->where('kind', 'vehicle')->orderBy('sort')->get();
        // 3台は予定あり・1台は修理中 → 満車
        foreach ($cars->take(3) as $i => $c) {
            $this->g['list'][$c->calendar_id] = [$this->ev('V'.$i, '【確定東】車'.$i.'_A様_10-12_八重', $c->calendar_id)];
        }
        $cars[3]->update(['repair_status' => '修理中', 'repair_from' => self::DAY, 'repair_until' => self::DAY]);
        $view = $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk();
        $this->assertSame([self::DAY => true], $view->original->getData()['sections'][1]['full']);
        $this->assertSame([], $view->original->getData()['sections'][0]['full'], '音響には付けない');
        $view->assertSee('満車');

        // 1台が断られた（重なり）なら出払いではない
        $this->g['list'][$cars[0]->calendar_id] = [$this->ev('V0', '断られた', $cars[0]->calendar_id, 'declined')];
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertSame([], $this->actingAsPerson($me)->get('/gear?ym=2027-01')->original->getData()['sections'][1]['full']);
    }

    public function test_連日の予定は1本の帯につなぐ・題名は頭だけ(): void
    {
        $me = $this->me();
        $car = GearCalendar::where('office', '東京')->where('kind', 'vehicle')->orderBy('sort')->first();
        $long = $this->ev('L1', '連日の案件_B様_1-3_八重', $car->calendar_id);
        $long['end'] = ['dateTime' => '2027-01-18T00:00:00+09:00'];   // 1/15〜1/17 の3日
        $this->g['list'][$car->calendar_id] = [$this->ev('S1', '1日だけ_C様', $car->calendar_id, 'accepted', '2027-01-16'), $long];
        $cells = $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()
            ->original->getData()['sections'][1]['cells'][$car->id];

        $this->assertSame(['join-r', 'join-lr', 'join-l'], [
            trim(str_replace('multi', '', $cells['2027-01-15'][0]['cls'])),
            trim(str_replace('multi', '', $cells['2027-01-16'][0]['cls'])),
            trim(str_replace('multi', '', $cells['2027-01-17'][0]['cls'])),
        ]);
        $this->assertSame([true, false, false], [$cells['2027-01-15'][0]['head'], $cells['2027-01-16'][0]['head'], $cells['2027-01-17'][0]['head']]);
        $this->assertSame('1日だけ（C）', $cells['2027-01-16'][1]['short'], '連日の帯が上・1日だけの予定は下に並ぶ');
        // 16日だけ重なっていても、帯は3日とも同じ色（重なりの色）。題名は頭の日だけ・帯の長さぶん長く出せる
        $this->assertSame([true, true, true], [
            str_contains($cells['2027-01-15'][0]['cls'], 'multi'),
            str_contains($cells['2027-01-16'][0]['cls'], 'multi'),
            str_contains($cells['2027-01-17'][0]['cls'], 'multi'),
        ]);
        $this->assertSame(['連日の案件（B）', ''], [$cells['2027-01-15'][0]['short'], $cells['2027-01-16'][0]['short']]);
    }

    public function test_車の台帳は東京のIKUSAカー4台・2回流しても増えない(): void
    {
        $cars = GearCalendar::where('office', '東京')->where('kind', 'vehicle')->orderBy('sort')->get();
        $this->assertCount(4, $cars);
        $this->assertSame(['IKUSAカー'], $cars->pluck('option_label')->unique()->values()->all());
        $this->assertSame('【1号】東京IKUSAカー', $cars->first()->label);
        $this->assertGreaterThan(GearCalendar::where('kind', 'audio')->max('sort'), $cars->min('sort'), '音響の後ろに並ぶ');

        (require database_path('migrations/2026_12_02_000004_add_tokyo_vehicles_to_gear_calendars.php'))->up();
        $this->assertSame(4, GearCalendar::where('kind', 'vehicle')->count());
    }

    public function test_IKUSAカー2台は2台押さえるまで⚠・電車は対象外(): void
    {
        $me = $this->me();
        $two = $this->project(['transport' => 'IKUSAカー2台', 'audio_equipment' => '会場音響'], 'EV2');
        $one = $this->project(['transport' => '電車+IKUSAカー', 'audio_equipment' => '会場音響'], 'EV1');
        $train = $this->project(['transport' => '電車', 'audio_equipment' => '会場音響'], 'ET');
        $this->g['list'][self::CAR1] = [$this->ev('EV2', '2台の案件', self::CAR1)];
        $this->g['list'][self::CAR2] = [$this->ev('EV1', '1台の案件', self::CAR2)];

        // 1台だけ押さえ → ⚠・食い違いa（台数）
        $view = $this->actingAsPerson($me)->get('/gear?ym=2027-01&kind=vehicle')->assertOk()
            ->assertSee('【1号】東京IKUSAカー')->assertSee('東京サンワ')->assertSee('id="gear-audio"', false)->assertSee('id="gear-vehicle"', false);   // 12/3 音響・車は1ページに上下で
        $a = collect($view->original->getData()['issues'])->where('type', 'a');
        // 表は前後の月3日ずつも出す（12/29〜2/3）。月の外は out・日付に月が付く（12/3）
        $heads = $view->original->getData()['dayHeads'];
        $this->assertSame(['2026-12-29', '2027-02-03', 37], [$heads[0]['date'], end($heads)['date'], count($heads)]);
        $this->assertSame([true, '12/29', false], [$heads[0]['out'], $heads[0]['num'], $heads[3]['out']]);
        // 案件ごとの押さえ状況：まだ（台数不足）／済み／不要（電車・会場音響）が分かれる（12/3）
        $rows = collect($view->original->getData()['projectRows'])->keyBy('id');
        $this->assertSame(['todo', '⚠ まだ IKUSAカー 1/2台'], [$rows[$two->id]['vehicle'][0]['cls'], $rows[$two->id]['vehicle'][0]['text']]);
        $this->assertSame('ok', $rows[$one->id]['vehicle'][0]['cls']);
        $this->assertSame(['none', '不要（電車）'], [$rows[$train->id]['vehicle'][0]['cls'], $rows[$train->id]['vehicle'][0]['text']]);
        $this->assertSame('不要（会場音響）', $rows[$train->id]['audio'][0]['text']);
        $this->assertTrue($rows[$two->id]['open']);
        $this->assertFalse($rows[$train->id]['open'], '不要だけの案件は「まだの案件だけ」で隠れる');
        // 日付ごとに背景を交互に：同じ日は同じ色・次の日で切り替わる（12/3）
        $next = $this->project(['start_date' => '2027-01-16', 'transport' => '電車', 'audio_equipment' => '会場音響'], 'EN');
        $rows = collect($this->actingAsPerson($me)->get('/gear?ym=2027-01&kind=vehicle')->assertSee('gp-band', false)->original->getData()['projectRows'])->keyBy('id');
        $this->assertSame([0, 0, 1], [$rows[$two->id]['band'], $rows[$train->id]['band'], $rows[$next->id]['band']]);
        $this->assertSame([$two->id], $a->pluck('project_id')->values()->all(), '電車+IKUSAカー（1台・押さえ済み）と電車だけは出ない');
        $this->assertStringContainsString('2台必要', $a->first()['text']);

        $j = $this->actingAsPerson($me)->getJson('/gear/marks?month=2027-01')->assertOk()->json();
        $v = $j['kinds']['vehicle'];
        $this->assertFalse($v[$two->id][0]['ok']);
        $this->assertStringContainsString('2台必要・押さえ1台', $v[$two->id][0]['title']);
        $this->assertTrue($v[$one->id][0]['ok']);
        $this->assertArrayNotHasKey($train->id, $v);
        $this->assertArrayNotHasKey($two->id, $j['marks'], '音響の印には車を混ぜない（会場音響は対象外）');

        // 2台目も押さえる → ✅・食い違いなし
        $this->g['list'][self::CAR2][] = $this->ev('EV2', '2台の案件', self::CAR2);
        \Illuminate\Support\Facades\Cache::flush();
        $v = $this->actingAsPerson($me)->getJson('/gear/marks?month=2027-01')->json('kinds.vehicle');
        $this->assertTrue($v[$two->id][0]['ok']);
        $view = $this->actingAsPerson($me)->get('/gear?ym=2027-01&kind=vehicle')->assertOk();
        $this->assertSame([], collect($view->original->getData()['issues'])->where('type', 'a')->values()->all());

        // アサイン表に移動の行の目印がある
        $this->actingAsPerson($me)->get('/assign-sheet?month=2027-01')->assertOk()->assertSee('transport-row', false);
    }

    public function test_故障中・修理中はグレーで押さえられない(): void
    {
        $me = $this->me();
        $p = $this->project(['transport' => 'IKUSAカー', 'audio_equipment' => '会場音響']);
        $car = $this->gear(self::CAR1);
        // 故障・修理は設定画面の台帳で入れる（管理者以上・12/3 小沼さん）
        $mgr = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $set = fn (string $st, string $from = '', string $until = '') => $this->actingAsPerson($mgr)->post('/settings/gear-calendars', ['rows' => [$car->id => [
            'label' => $car->label, 'option_label' => $car->option_label, 'calendar_id' => $car->calendar_id, 'office' => '東京', 'kind' => 'vehicle',
            'sort' => $car->sort, 'active' => 1, 'repair_status' => $st, 'repair_from' => $from, 'repair_until' => $until]]])->assertRedirect();
        $this->actingAsPerson($mgr)->get('/settings')->assertOk()->assertSee('rows['.$car->id.'][repair_status]', false);

        $set('壊れた');
        $this->assertNull($car->fresh()->repair_status, '決まった言葉以外は入れない');
        $set('故障中');
        $this->assertSame('故障中', $car->fresh()->repair_status);

        $box = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->json();
        $row = collect($box['candidates'][0]['gears'])->firstWhere('gear_id', $car->id);
        $this->assertSame(['free' => false, 'error' => '故障中のため使えません'], ['free' => $row['free'], 'error' => $row['error']]);
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $car->id, 'kind' => 'vehicle'])
            ->assertStatus(422)->assertJson(['message' => '「'.$car->label.'」は故障中です。ほかの号機を選んでください']);

        $html = $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()->assertSee('🔧故障中')->getContent();
        $this->assertGreaterThan(30, preg_match_all('/class="gr-cell[^"]*\brep\b/', $html), '期間なし＝表の日すべてグレー');

        // 期間つき：1/10〜1/14 は 1/15 の案件に関係ない → 押さえられる
        $set('修理中', '2027-01-14', '2027-01-10');
        $this->assertSame('故障中', $car->fresh()->repair_status, '「いつまで」が前なら保存しない');
        $set('修理中', '2027-01-10', '2027-01-14');
        $row = collect($this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->json('candidates.0.gears'))->firstWhere('gear_id', $car->id);
        $this->assertSame('', $row['error']);
        $view = $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()->assertSee('🔧修理中（1/10〜1/14）');
        $this->assertSame(5, preg_match_all('/class="gr-cell[^"]*\brep\b/', $view->getContent()), 'グレーは5日だけ');
        // まだの車は、この表から押さえられる（12/3）
        $view->assertSee('data-id="'.$p->id.'" data-kind="vehicle"', false);

        // 1/15 まで延びた → 押さえられない
        $set('修理中', '2027-01-10', '2027-01-15');
        $row = collect($this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->json('candidates.0.gears'))->firstWhere('gear_id', $car->id);
        $this->assertSame('修理中（1/10〜1/15）のため使えません', $row['error']);

        // 直ったら空に戻す（期間も消える）
        $set('');
        $this->assertSame([null, null, null], [$car->fresh()->repair_status, $car->fresh()->repair_from, $car->fresh()->repair_until]);
        $this->assertSame(0, preg_match_all('/class="gr-cell[^"]*\brep\b/', $this->actingAsPerson($me)->get('/gear?ym=2027-01')->getContent()));
    }

    public function test_車を押さえる・外す(): void
    {
        $me = $this->me();
        $p = $this->project(['transport' => 'IKUSAカー2台', 'audio_equipment' => '会場音響']);

        $box = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->assertOk()->json();
        $this->assertSame('vehicle', $box['kind']);
        $this->assertSame(['IKUSAカー'], array_column($box['candidates'], 'option'));
        $this->assertSame(2, $box['candidates'][0]['need']);
        $this->assertCount(4, $box['candidates'][0]['gears']);
        // 音響の箱には車を出さない
        $this->assertSame([], $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->json('candidates'));

        foreach ([self::CAR1, self::CAR2] as $car) {
            $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear($car)->id, 'kind' => 'vehicle'])->assertOk();
        }
        $this->assertSame([self::CAR1, self::CAR2], array_column($this->g['att']['E1'], 'email'));
        $box = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->json();
        $this->assertSame(2, $box['candidates'][0]['heldCount']);
        $this->assertCount(2, $box['held']);

        // 種類の取り違え（車の欄から音響を押さえる）は止める
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear(self::SANWA1)->id, 'kind' => 'vehicle'])->assertStatus(422);

        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/release', ['gear_id' => $this->gear(self::CAR1)->id, 'kind' => 'vehicle'])
            ->assertOk()->assertJson(['removed' => 1]);
        $this->assertSame([self::CAR2], array_column($this->g['att']['E1'], 'email'));
    }

    public function test_車は号ごとのチェック一覧・移動の保存値にかかわらず全号・埋まりと修理中は付けられない(): void
    {
        $me = $this->me();
        // 保存されている移動は「電車」（画面で IKUSAカー に変えた直後でも選べるよう、号の一覧は出す）
        $p = $this->project(['transport' => '電車', 'audio_equipment' => '会場音響']);
        $car1 = $this->gear(self::CAR1);
        $car2 = $this->gear(self::CAR2);
        $cars = GearCalendar::where('office', '東京')->where('kind', 'vehicle')->orderBy('sort')->orderBy('id')->get();
        $car3 = $cars[2];
        $car4 = $cars[3];
        $this->g['att']['E1'] = [['email' => self::CAR1, 'resource' => true, 'responseStatus' => 'accepted']];
        $this->g['list'][self::CAR2] = [$this->ev('X1', '【確定東】ほかの案件', self::CAR2)];
        $car3->update(['repair_status' => '修理中', 'repair_from' => '2027-01-10', 'repair_until' => '2027-01-20']);

        $box = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->assertOk()->json();
        // ① カレンダー → ECS（12/3）：1号が載っているので「電車+IKUSAカー1号」に書き戻す（電車は残す）
        $this->assertSame(['field' => 'transport', 'value' => '電車+IKUSAカー1号'], $box['synced']);
        $this->assertSame(['IKUSAカー'], array_column($box['candidates'], 'option'), '電車は押さえる候補ではない（今までどおり）');
        $checks = collect($box['checks'])->keyBy('gear_id');
        $this->assertCount(4, $checks);
        // 1号＝押さえ済み（外せる）
        $this->assertSame([true, true, 'accepted', '✅ 押さえ済み'], [$checks[$car1->id]['held'], $checks[$car1->id]['checkable'], $checks[$car1->id]['status'], $checks[$car1->id]['statusText']]);
        // 2号＝埋まり（付けられない・案件名が出る）
        $this->assertSame([false, false, ['【確定東】ほかの案件']], [$checks[$car2->id]['held'], $checks[$car2->id]['checkable'], $checks[$car2->id]['busy']]);
        // 3号＝修理中（付けられない・期間つき）
        $this->assertSame([false, '修理中（1/10〜1/20）'], [$checks[$car3->id]['checkable'], $checks[$car3->id]['repair']]);
        // 4号＝空き
        $this->assertSame([true, true, false], [$checks[$car4->id]['free'], $checks[$car4->id]['checkable'], $checks[$car4->id]['held']]);
        $this->assertSame('【1号】東京IKUSAカー', $checks[$car1->id]['label']);

        // 複数台：4号も押さえる → 2台押さえ済み。1号を外す → 4号だけ
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $car4->id, 'kind' => 'vehicle'])->assertOk();
        $held = collect($this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->json('checks'))->where('held', true)->pluck('gear_id')->all();
        $this->assertSame([$car1->id, $car4->id], $held);
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/release', ['gear_id' => $car1->id, 'kind' => 'vehicle'])->assertOk()->assertJson(['removed' => 1]);
        $this->assertSame([$car4->id], collect($this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->json('checks'))->where('held', true)->pluck('gear_id')->values()->all());
        $this->assertSame('電車+IKUSAカー4号', $p->fresh()->transport, '箱を開くたびに、載っている号機名に書き戻す（電車は残す）');

        // 埋まり・修理中は押さえられない（hold が断る）
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $car2->id, 'kind' => 'vehicle'])->assertStatus(422);
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $car3->id, 'kind' => 'vehicle'])->assertStatus(422);

        // 音響の箱には号の一覧（checks）を付けない
        $this->assertArrayNotHasKey('checks', $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->json());
    }

    public function test_スタッフは使えない(): void
    {
        $p = $this->project();
        $s = PersonFactory::new()->staff()->create();
        $this->actingAsPerson($s)->get('/gear')->assertRedirect();
        $this->actingAsPerson($s)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => 1])->assertRedirect();
    }

    public function test_拠点をしぼると自拠点と巻き取った案件だけ_ヘルプの他拠点の案件は出さない(): void
    {
        $me = $this->me();   // 東京
        $own = $this->project(['client' => '東京の会社'], null);
        $taken = $this->project(['office' => '名古屋', 'client' => '巻き取った会社'], null);
        \App\Models\ProjectShare::create(['project_id' => $taken->id, 'office' => '東京', 'kind' => '巻き取り']);
        $help = $this->project(['office' => '名古屋', 'client' => 'ヘルプの会社'], null);
        \App\Models\ProjectShare::create(['project_id' => $help->id, 'office' => '東京', 'kind' => 'ヘルプ']);

        $rows = collect($this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()->original->getData()['projectRows'])->keyBy('id');
        $this->assertTrue($rows->has($own->id));
        $this->assertTrue($rows->has($taken->id));
        $this->assertFalse($rows->has($help->id));   // 2026-12-18 小沼さん「拠点のヘルプは表示しなくていい」
    }

    public function test_外した号を欄から消す(): void
    {
        $car1 = $this->gear(self::CAR1);
        $cases = [
            'IKUSAカー1号' => 'IKUSAカー',
            'IKUSAカー1号・3号' => 'IKUSAカー3号',
            'IKUSAカー3号・1号' => 'IKUSAカー3号',
            '電車+IKUSAカー1号' => '電車+IKUSAカー',
            'IKUSAカー3号' => null,   // 1号が無い＝変えない
            '電車' => null,
        ];
        foreach ($cases as $in => $want) {
            $p = $this->project(['transport' => $in], null);
            $this->assertSame($want, GearCalendars::dropFromField($p, $car1), $in);
            $this->assertSame($want ?? $in, $p->fresh()->transport, $in);
        }
    }

    public function test_空き一覧の外すは欄の号も消す_案件編集の外すは欄に触らない(): void
    {
        $me = $this->me();
        $car1 = $this->gear(self::CAR1);
        foreach ([[true, 'IKUSAカー'], [false, 'IKUSAカー1号']] as [$fix, $want]) {
            $p = $this->project(['transport' => 'IKUSAカー1号'], 'E'.($fix ? 'F' : 'N'));
            $this->g['att']['E'.($fix ? 'F' : 'N')] = [['email' => self::CAR1, 'resource' => true, 'responseStatus' => 'accepted']];
            $res = $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/release', ['gear_id' => $car1->id, 'kind' => 'vehicle'] + ($fix ? ['fix_field' => 1] : []))
                ->assertOk()->assertJson(['removed' => 1]);
            $this->assertSame($want, $p->fresh()->transport);
            $this->assertSame($fix ? 'IKUSAカー' : null, $res->json('synced.value'));
        }
    }

    public function test_押さえたあとは一覧の古い読み取りを使わない_最後に変えた日と人も出る(): void
    {
        $me = $this->me();
        $p = $this->project(['transport' => 'IKUSAカー1号', 'audio_equipment' => '会場音響'], 'E1');
        $car1 = $this->gear(self::CAR1);
        $chip = fn () => collect($this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()->original->getData()['projectRows'])
            ->keyBy('id')[$p->id];
        // 1回目：まだカレンダーに載っていない（＝機材カレンダーに載る前のすき間）→「まだ」で、ふつうならとっておかれる
        $this->assertSame('todo', $chip()['vehicle'][0]['cls']);
        // 載った（Googleの機材カレンダーに出た）。箱（空きを見て押さえる）を開くと、とっておきを捨てる
        $this->g['att']['E1'] = [['email' => self::CAR1, 'resource' => true, 'responseStatus' => 'accepted']];
        $this->g['list'][self::CAR1] = [$this->ev('E1', '自分の案件', self::CAR1)];
        $this->assertSame('todo', $chip()['vehicle'][0]['cls'], 'とっておいた古い読み取り（5分）');
        $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->assertOk();
        $this->assertSame('ok', $chip()['vehicle'][0]['cls'], '箱を開いたあとは読み直す');

        // 押さえた／外したすぐあとは、読んでもとっておかない（載るまでのすき間の古い結果を使い回さない）
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $car1->id, 'kind' => 'vehicle'])->assertOk();
        $key = GearCalendars::monthKey(self::CAR1, '2027-01', GearCalendars::VIEW_PAD);
        $chip();
        $this->assertFalse(\Illuminate\Support\Facades\Cache::has($key));

        // 最後に変えた日と人（編集履歴から）
        \App\Models\ProjectHistory::create(['project_id' => $p->id, 'project_name' => 'x', 'action' => 'updated', 'field' => 'transport',
            'old_value' => 'IKUSAカー', 'new_value' => 'IKUSAカー1号', 'person_id' => $me->id, 'person_name' => '水内']);
        \App\Models\ProjectHistory::create(['project_id' => $p->id, 'project_name' => 'x', 'action' => 'updated', 'field' => null,
            'field_label' => '押さえた機材（カレンダー）', 'old_value' => null, 'new_value' => '【1号】東京サンワ', 'person_id' => $me->id, 'person_name' => '八重']);
        $r = $chip();
        $this->assertStringEndsWith(' 水内', $r['edited']['vehicle']['text']);
        $this->assertStringEndsWith(' 八重', $r['edited']['audio']['text']);
        $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertSee('gp-edited', false)->assertSee('水内');
    }

    public function test_カレンダーとつながっていない案件は押さえ忘れにせず未登録として分ける(): void
    {
        $me = $this->me();
        $none = $this->project(['audio_equipment' => 'サンワ'], null);                 // 予定の控えが無い
        $manual = $this->project(['audio_equipment' => 'CUBE'], null);                // 「手で登録済み」の印だけ
        ProjectCalendarEvent::create(['project_id' => $manual->id, 'kind' => \App\Support\ProjectEventCalendar::KIND_MANUAL, 'calendar_id' => '', 'google_event_id' => '']);
        $linked = $this->project(['audio_equipment' => 'サンワ'], 'EL');               // つながっている・押さえていない

        $issues = collect($this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()->assertSee('カレンダー未登録')->original->getData()['issues']);
        $this->assertSame('e', $issues->firstWhere('project_id', $none->id)['type']);
        $this->assertSame('e', $issues->firstWhere('project_id', $manual->id)['type']);
        $this->assertSame('a', $issues->firstWhere('project_id', $linked->id)['type']);
        $this->assertCount(0, $issues->where('type', 'a')->whereIn('project_id', [$none->id, $manual->id]));
        // 移動が空の案件は「未記入」（不要とは分ける）（12/3）
        $rows = collect($this->actingAsPerson($me)->get('/gear?ym=2027-01')->original->getData()['projectRows'])->keyBy('id');
        $this->assertSame('blank', $rows[$linked->id]['vehicle'][0]['cls']);
        $this->assertSame('todo', $rows[$linked->id]['audio'][0]['cls']);
        $this->assertSame('unlinked', $rows[$none->id]['audio'][0]['cls']);
        // 未記入には選択肢が付き、この表から決められる（保存は /projects/cells）（12/3）
        $this->assertContains('IKUSAカー', $rows[$linked->id]['choices']['vehicle']);
        // 「⚠ まだ」などの決まっている欄も「✏ 変える」で選び直せる（選ぶ欄は隠しておく）（12/3 小沼さん）
        $this->assertContains('サンワ', $rows[$linked->id]['choices']['audio']);
        $this->assertSame([true, false], [$rows[$linked->id]['blank']['vehicle'], $rows[$linked->id]['blank']['audio']]);
        $html = $this->actingAsPerson($me)->get('/gear?ym=2027-01')->getContent();
        $this->assertStringContainsString('✏ 変える', $html);
        // 時間・お客様の人数・アサインの人数・D（12/3）
        $linked->forceFill(['start_time' => '09:00', 'end_time' => '18:00', 'event_start_time' => '13:00', 'event_end_time' => '15:00',
            'guest_count' => 100, 'required_count' => 5, 'director_id' => $me->id])->save();
        $r = collect($this->actingAsPerson($me)->get('/gear?ym=2027-01')->original->getData()['projectRows'])->keyBy('id')[$linked->id];
        $this->assertSame(['9:00〜18:00', '13:00〜15:00', '100名', '0 / 5名', true, $me->name],
            [$r['timeText'], $r['eventTimeText'], $r['guestText'], $r['assignText'], $r['assignShort'], $r['director']]);
        // 実施形態（リアル／オンライン）も出す・色は案件一覧と同じ（12/3）
        $linked->forceFill(['format' => 'オンライン'])->save();
        $r = collect($this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()->assertSee('fbadge fmt-online', false)->original->getData()['projectRows'])->keyBy('id')[$linked->id];
        $this->assertSame(['オンライン', 'fmt-online'], [$r['format'], $r['formatCls']]);
        // オンラインは移動が空でも車は「不要（オンライン）」＝未記入にしない・決める欄も出さない（12/3）
        $this->assertSame(['none', '不要（オンライン）'], [$r['vehicle'][0]['cls'], $r['vehicle'][0]['text']]);
        $this->assertFalse($r['blank']['vehicle']);   // 選ぶ欄は隠す（✏ 変える で出す）
        // 「車不要」を選んだら「不要」（押さえ忘れにしない）
        $linked->forceFill(['format' => 'リアル', 'transport' => '車不要'])->save();
        $r = collect($this->actingAsPerson($me)->get('/gear?ym=2027-01')->original->getData()['projectRows'])->keyBy('id')[$linked->id];
        $this->assertSame(['none', '不要'], [$r['vehicle'][0]['cls'], $r['vehicle'][0]['text']]);
        $linked->forceFill(['transport' => null])->save();
        $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $linked->id, 'transport' => '電車'])->assertOk();
        $rows = collect($this->actingAsPerson($me)->get('/gear?ym=2027-01')->original->getData()['projectRows'])->keyBy('id');
        $this->assertSame(['none', '不要（電車）'], [$rows[$linked->id]['vehicle'][0]['cls'], $rows[$linked->id]['vehicle'][0]['text']]);
        $this->assertFalse($rows[$linked->id]['blank']['vehicle']);
        // 開催日（1/15）を過ぎたら、案件ごとの表にも食い違いにも出さない（12/3）
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-16 09:00', 'Asia/Tokyo'));
        $data = $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk()->original->getData();
        $this->assertSame([], $data['projectRows']);
        $this->assertSame([], collect($data['issues'])->whereIn('project_id', [$none->id, $manual->id, $linked->id])->values()->all());
        $this->travelBack();

        $marks = $this->actingAsPerson($me)->getJson('/gear/marks?month=2027-01')->assertOk()->json('marks');
        $this->assertTrue($marks[$none->id][0]['unlinked']);
        $this->assertTrue($marks[$manual->id][0]['unlinked']);
        $this->assertArrayNotHasKey('unlinked', $marks[$linked->id][0]);
        $this->assertFalse($marks[$linked->id][0]['ok']);
    }

    public function test_前泊ありの車は前泊の予定にも押さえる・音響は本番だけ(): void
    {
        $me = $this->me();
        $p = $this->project(['transport' => 'IKUSAカー', 'audio_equipment' => 'サンワ', 'lodging' => '前泊有']);
        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'pre_stay', 'calendar_id' => self::TOKYO, 'google_event_id' => 'PRE1']);

        $this->assertTrue($this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->json('preStay'));
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear(self::CAR1)->id, 'kind' => 'vehicle'])->assertOk();
        $this->assertSame([self::CAR1], array_column($this->g['att']['E1'], 'email'));
        $this->assertSame([self::CAR1], array_column($this->g['att']['PRE1'], 'email'), '前泊の日の予定にも車');

        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $this->gear(self::SANWA1)->id])->assertOk();
        $this->assertSame([self::CAR1], array_column($this->g['att']['PRE1'], 'email'), '音響は前泊の予定に入れない');

        // 外すと両方から外れる
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/release', ['gear_id' => $this->gear(self::CAR1)->id, 'kind' => 'vehicle'])
            ->assertOk()->assertJson(['removed' => 2]);
        $this->assertSame([], $this->g['att']['PRE1']);
    }

    public function test_マスの名前は案件名と企業名だけ(): void
    {
        $this->assertSame('会議室（コニカミノルタジャパン）', GearCalendars::shortTitle('【確定東】会議室_コニカミノルタジャパン様45名_1540-1740_横山'));
        $this->assertSame('捜査（OFS）', GearCalendars::shortTitle('【Aヨミ東】捜査_OFS様_13-17'));
        $this->assertSame('機材メンテ', GearCalendars::shortTitle('機材メンテ'));
        $this->assertSame('前泊 会議室（コニカ）', GearCalendars::shortTitle('【前泊】【確定東】会議室_コニカ様45名_1540-1740_横山'));
    }

    // ===== 2026-12-03 作業A：選択肢の名前をカレンダー表記に =====

    public function test_旧い名前は1つずつ丸ごと一致したときだけ置き換える(): void
    {
        $this->assertSame('サンワ+会場音響', OfficeOptions::renameOld('audio_equipment', 'SANWA+会場音響'));
        $this->assertSame('CLASSIC PRO中', OfficeOptions::renameOld('audio_equipment', 'クラシックプロ中'));
        $this->assertSame('SANWAセット+CLASSIC PRO大', OfficeOptions::renameOld('audio_equipment', 'SANWAセット+クラシックプロ大'), '部分一致では変えない');
        $this->assertSame('不要', OfficeOptions::renameOld('audio_equipment', '不要'));
        $this->assertNull(OfficeOptions::renameOld('audio_equipment', null));
        $this->assertSame('SANWA', OfficeOptions::renameOld('transport', 'SANWA'), '音響だけ');
        $list = OfficeOptions::DEFAULTS['audio_equipment'];
        $this->assertSame(['会場音響', 'CLASSIC PRO大', 'CLASSIC PRO中', 'CLASSIC PRO小', 'CUBE', 'サンワ', 'TOA', 'YAMAHA', '不要'], $list);
    }

    public function test_名前のマイグレーションは案件・拠点の選択肢・台帳を書き換え_downで戻す(): void
    {
        $mig = require database_path('migrations/2026_12_03_000003_rename_audio_options_to_calendar_names.php');
        $mig->down();   // 旧い名前の状態に戻してから流し直す
        $this->assertSame(3, GearCalendar::where('option_label', 'SANWA')->count());
        $this->assertNull($this->gear('c_188d5f5o3jmf8imuidejvilu6jrfk@resource.calendar.google.com')->option_label);

        $a = ProjectFactory::new()->create(['audio_equipment' => 'SANWA+会場音響']);
        $b = ProjectFactory::new()->create(['audio_equipment' => 'クラシックプロ中+クラシックプロ小']);
        $c = ProjectFactory::new()->create(['audio_equipment' => 'SANWAセット']);
        $d = ProjectFactory::new()->create(['audio_equipment' => '不要']);
        \App\Models\Setting::put('office_options.東京.audio_equipment', "会場音響\nSANWA\nTOA\n不要");
        \App\Models\Setting::put('office_options.名古屋.audio_equipment', "クラシックプロ大\n不要");
        $hist = \App\Models\ProjectHistory::count();

        $mig->up();
        $this->assertSame(['サンワ+会場音響', 'CLASSIC PRO中+CLASSIC PRO小', 'SANWAセット', '不要'],
            [$a->fresh()->audio_equipment, $b->fresh()->audio_equipment, $c->fresh()->audio_equipment, $d->fresh()->audio_equipment]);
        $this->assertSame("会場音響\nサンワ\nTOA\nYAMAHA\n不要", \App\Models\Setting::get('office_options.東京.audio_equipment'), 'YAMAHAの機材がある拠点はTOAの次に足す');
        $this->assertSame("CLASSIC PRO大\n不要", \App\Models\Setting::get('office_options.名古屋.audio_equipment'), 'YAMAHAの無い拠点には足さない');
        $this->assertSame(3, GearCalendar::where('option_label', 'サンワ')->count());
        $this->assertSame('YAMAHA', $this->gear('c_188d5f5o3jmf8imuidejvilu6jrfk@resource.calendar.google.com')->option_label);
        $this->assertSame($hist, \App\Models\ProjectHistory::count(), '一括の書き換えは履歴に残さない');

        $mig->down();
        $this->assertSame('SANWA+会場音響', $a->fresh()->audio_equipment);
        $this->assertSame("会場音響\nSANWA\nTOA\n不要", \App\Models\Setting::get('office_options.東京.audio_equipment'));
        $mig->up();
    }

    // ===== 2026-12-03 作業B：① カレンダー → ECS（号機名で書き戻す） =====

    public function test_号機名づくりとneedの新しい形(): void
    {
        $cars = GearCalendar::where('kind', 'vehicle')->orderBy('sort')->get();
        $this->assertSame([1, 2], [GearCalendars::numberOf($cars[0]), GearCalendars::numberOf($cars[1])]);
        $this->assertNull(GearCalendars::numberOf($this->gear(self::CUBE)));
        $this->assertSame('IKUSAカー1号・3号', GearCalendars::heldText([$cars[0], $cars[2]]));
        $this->assertSame('サンワ1号・CUBE', GearCalendars::heldText([$this->gear(self::SANWA1), $this->gear(self::CUBE)]));
        $this->assertSame('CLASSIC PRO中1号・2号', GearCalendars::heldText(GearCalendar::where('option_label', 'CLASSIC PRO中')->orderBy('sort')->get()));

        $need = fn (string $field, string $v, string $kind) => GearCalendars::need(ProjectFactory::new()->make(['office' => '東京', $field => $v]), $kind);
        $this->assertSame(['IKUSAカー' => 2], $need('transport', '電車+IKUSAカー1号・3号', 'vehicle'));
        $this->assertSame(['IKUSAカー' => 3], $need('transport', 'IKUSAカー3台', 'vehicle'));
        $this->assertSame(['IKUSAカー' => 1], $need('transport', 'IKUSAカー', 'vehicle'));
        $this->assertSame([], $need('transport', '車不要', 'vehicle'));
        $this->assertSame(['サンワ' => 1, 'CUBE' => 1], $need('audio_equipment', 'サンワ1号・CUBE+会場音響', 'audio'));
        $this->assertSame(['CLASSIC PRO中' => 2], $need('audio_equipment', 'CLASSIC PRO中1号・2号', 'audio'));
        $this->assertSame([], $need('audio_equipment', 'ヤマダ1号', 'audio'), '台帳に無い名前は機材の言葉とみなさない');

        // 欄の書き換え：車・機材の言葉だけを置き換え、ほかは残す
        $l = ['IKUSAカー'];
        $this->assertSame('電車+IKUSAカー2号', GearCalendars::rewriteField('電車+IKUSAカー', 'IKUSAカー2号', $l));
        $this->assertSame('IKUSAカー1号', GearCalendars::rewriteField('', 'IKUSAカー1号', $l), '空欄でも載っていれば書く');
        $this->assertSame('車不要+IKUSAカー1号', GearCalendars::rewriteField('車不要', 'IKUSAカー1号', $l), '不要などの言葉は消さない');
        $this->assertNull(GearCalendars::rewriteField('IKUSAカー1号', 'IKUSAカー1号', $l), '同じなら何もしない');
        $this->assertNull(GearCalendars::rewriteField('IKUSAカー2台', '', $l), '0台なら書かない');
        $this->assertNull(GearCalendars::rewriteField('IKUSAカー2台', 'IKUSAカー1号', $l, ['IKUSAカー' => 1]), '「2台」でまだ1台なら書かない');
        $this->assertSame('IKUSAカー1号・2号', GearCalendars::rewriteField('IKUSAカー2台', 'IKUSAカー1号・2号', $l, ['IKUSAカー' => 2]));
        $this->assertSame('IKUSAカー4号', GearCalendars::rewriteField('IKUSAカー1号・3号', 'IKUSAカー4号', $l), '号機名は今の号に入れ替える');
    }

    public function test_箱を開くと前泊込みの号機名で書き戻す・断られたものは数えない・履歴はカレンダーから(): void
    {
        $me = $this->me();
        $p = $this->project(['transport' => '電車+IKUSAカー', 'audio_equipment' => 'サンワ+会場音響', 'lodging' => '前泊有']);
        ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'pre_stay', 'calendar_id' => self::TOKYO, 'google_event_id' => 'PRE1']);
        $this->g['att']['E1'] = [
            ['email' => self::CAR1, 'resource' => true, 'responseStatus' => 'accepted'],
            ['email' => self::SANWA1, 'resource' => true, 'responseStatus' => 'accepted'],
            ['email' => self::SANWA2, 'resource' => true, 'responseStatus' => 'declined'],
        ];
        $this->g['att']['PRE1'] = [
            ['email' => self::CAR1, 'resource' => true, 'responseStatus' => 'accepted'],
            ['email' => self::CAR2, 'resource' => true, 'responseStatus' => 'needsAction'],
        ];
        // ほかの案件の予定（つながっていない）に載っている車は読まない
        $other = $this->project(['transport' => 'IKUSAカー'], 'EO');
        $this->g['att']['EO'] = [['email' => GearCalendar::where('kind', 'vehicle')->orderBy('sort')->get()[3]->calendar_id, 'resource' => true, 'responseStatus' => 'accepted']];
        $none = $this->project(['transport' => 'IKUSAカー2台'], 'EZ');   // 0台

        $car = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->assertOk()->json();
        $this->assertSame('電車+IKUSAカー1号・2号', $car['synced']['value'], '前泊の予定だけの2号も数える・同じ1号は1回');
        $audio = $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->assertOk()->json();
        $this->assertSame('サンワ1号+会場音響', $audio['synced']['value'], '断られた2号は数えない・会場音響は残す');
        $this->assertSame(['電車+IKUSAカー1号・2号', 'サンワ1号+会場音響'], [$p->fresh()->transport, $p->fresh()->audio_equipment]);

        // 履歴：ふつうの保存と同じ表に「カレンダーから」で1行ずつ（保存のフックは通らない＝二重に残らない）
        $h = \App\Models\ProjectHistory::where('project_id', $p->id)->where('field', 'transport')->get();
        $this->assertCount(1, $h);
        $this->assertSame(['カレンダーから', null, '電車+IKUSAカー', '電車+IKUSAカー1号・2号'], [$h[0]->person_name, $h[0]->person_id, $h[0]->old_value, $h[0]->new_value]);
        $this->assertSame(\App\Support\ProjectHistoryRecorder::FROM_CALENDAR_SOURCE, $h[0]->source);

        // もう一度開いても同じ値＝何もしない（履歴も増えない）
        $this->assertArrayNotHasKey('synced', $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id.'?kind=vehicle')->json());
        $this->assertSame(1, \App\Models\ProjectHistory::where('project_id', $p->id)->where('field', 'transport')->count());

        // 0台の案件は書き換えない（「2台」の意図を残す）
        $this->assertArrayNotHasKey('synced', $this->actingAsPerson($me)->getJson('/gear/project/'.$none->id.'?kind=vehicle')->json());
        $this->assertSame('IKUSAカー2台', $none->fresh()->transport);
        $this->assertSame('IKUSAカー', $other->fresh()->transport, 'ほかの案件は開いていないので触らない');
    }

    public function test_空き一覧を開くと空欄の案件にも書き戻す・同じ予定につないだ連日の案件それぞれに(): void
    {
        // 本番の実例（12/3）：ToC防災イベント（JERA様）12/4 は移動・音響が空で「未記入」だったが、
        // つないである予定（12/4〜12/6 の終日・連日）に【1号】東京サンワ と【1号】東京IKUSAカー が招待されていた。
        $me = $this->me();
        $d1 = $this->project(['transport' => null, 'audio_equipment' => null, 'client' => '株式会社JERA'], 'EJ');
        $d2 = $this->project(['start_date' => '2027-01-16', 'transport' => null, 'audio_equipment' => null, 'client' => '株式会社JERA'], null);
        ProjectCalendarEvent::create(['project_id' => $d2->id, 'kind' => 'main', 'calendar_id' => self::TOKYO, 'google_event_id' => 'EJ', 'linked' => true]);   // 手でつないだ2日目
        ProjectCalendarEvent::create(['project_id' => $d2->id, 'kind' => 'hand_link', 'calendar_id' => '', 'google_event_id' => '']);
        $three = function (string $cal) {
            $ev = $this->ev('EJ', '【確定東】ToC防災イベント_株式会社JERA様', $cal);
            $ev['start'] = ['date' => self::DAY];
            $ev['end'] = ['date' => '2027-01-18'];

            return $ev;
        };
        $this->g['list'][self::SANWA1] = [$three(self::SANWA1)];
        $this->g['list'][self::CAR1] = [$three(self::CAR1)];

        $view = $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk();
        foreach ([$d1, $d2] as $p) {
            $this->assertSame(['IKUSAカー1号', 'サンワ1号'], [$p->fresh()->transport, $p->fresh()->audio_equipment]);
        }
        $rows = collect($view->original->getData()['projectRows'])->keyBy('id');
        $this->assertSame(['ok', 'ok'], [$rows[$d1->id]['audio'][0]['cls'], $rows[$d1->id]['vehicle'][0]['cls']], '未記入でなくなる');
        $this->assertSame('ok', $rows[$d2->id]['vehicle'][0]['cls']);
        $this->assertSame(2, \App\Models\ProjectHistory::where('project_id', $d1->id)->where('person_name', 'カレンダーから')->count());

        // 開き直しても同じ値＝履歴は増えない
        $this->actingAsPerson($me)->get('/gear?ym=2027-01')->assertOk();
        $this->assertSame(2, \App\Models\ProjectHistory::where('project_id', $d1->id)->where('person_name', 'カレンダーから')->count());
    }

    public function test_毎朝の書き戻しは登録した人の連携で今日以降の案件だけ(): void
    {
        $names = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => (string) $e->description)->all();
        $this->assertContains('gear-write-back', $names);

        $me = $this->me();
        $nolink = PersonFactory::new()->create(['name' => '連携なし', 'office' => '東京']);
        $p = $this->project(['transport' => 'IKUSAカー', 'audio_equipment' => '会場音響'], 'M1');
        $q = $this->project(['transport' => 'IKUSAカー', 'audio_equipment' => '会場音響'], 'M2');
        $past = $this->project(['start_date' => '2026-11-01', 'transport' => 'IKUSAカー', 'audio_equipment' => '会場音響'], 'M3');
        ProjectCalendarEvent::where('project_id', $p->id)->update(['registered_by' => $me->id]);
        ProjectCalendarEvent::where('project_id', $q->id)->update(['registered_by' => $nolink->id]);
        ProjectCalendarEvent::where('project_id', $past->id)->update(['registered_by' => $me->id]);
        foreach (['M1', 'M2', 'M3'] as $id) {
            $this->g['att'][$id] = [['email' => self::CAR2, 'resource' => true, 'responseStatus' => 'accepted']];
        }

        $r = GearCalendars::writeBackDaily();
        $this->assertSame(['projects' => 2, 'written' => 1, 'skipped' => 1, 'errors' => 0], $r);
        $this->assertSame('IKUSAカー2号', $p->fresh()->transport);
        $this->assertSame('IKUSAカー', $q->fresh()->transport, '登録した人が連携していなければ飛ばす');
        $this->assertSame('IKUSAカー', $past->fresh()->transport, '過去の案件は見ない');
        $this->assertSame('カレンダーから', \App\Models\ProjectHistory::where('project_id', $p->id)->where('field', 'transport')->value('person_name'));

        $this->assertSame(0, GearCalendars::writeBackDaily()['written'], '2回目は同じ値なので何もしない');
        $this->artisan('gear:write-back')->assertSuccessful();
    }

    public function test_保存で号を書き換えたらカレンダーも押さえ直す・決まっていない書き方では触らない(): void
    {
        $me = $this->me();
        $p = $this->project(['audio_equipment' => 'サンワ1号', 'transport' => '電車']);
        $this->g['att']['E1'] = [['email' => 'hand@ikusa.co.jp'], ['email' => self::SANWA1, 'resource' => true, 'responseStatus' => 'accepted']];

        // サンワ1号 → CUBE（1台だけ＝決まっている）：サンワ1号を外し、CUBEを押さえる。手で足したゲストは残す
        $res = $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'audio_equipment' => 'CUBE'])->assertOk()->json();
        $this->assertSame(['hand@ikusa.co.jp', self::CUBE], array_column($this->g['att']['E1'], 'email'));
        $this->assertStringContainsString('カレンダーにも反映しました', $res['gear'][0]);

        // CUBE → サンワ2号：CUBEを外して2号を押さえる
        $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'audio_equipment' => 'サンワ2号'])->assertOk();
        $this->assertSame(['hand@ikusa.co.jp', self::SANWA2], array_column($this->g['att']['E1'], 'email'));

        // サンワ2号 → サンワ（3台あってどれか決まっていない）：押さえている2号は外さない・ほかも押さえない
        $n = count($this->patches());
        $res = $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'audio_equipment' => 'サンワ'])->assertOk()->json();
        $this->assertSame([], $res['gear']);
        $this->assertCount($n, $this->patches());

        // 車：電車 → IKUSAカー1号・2号＝2台とも押さえる（1つの欄に号を並べた形）
        $res = $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'transport' => 'IKUSAカー1号・2号'])->assertOk()->json();
        $this->assertSame(['hand@ikusa.co.jp', self::SANWA2, self::CAR1, self::CAR2], array_column($this->g['att']['E1'], 'email'));
        // IKUSAカー1号・2号 → IKUSAカー2台（決まっていない）：外さない
        $n = count($this->patches());
        $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'transport' => 'IKUSAカー2台'])->assertOk();
        $this->assertCount($n, $this->patches());
        // → 電車（車をやめた）：IKUSAカーで押さえているものを全部外す（音響のサンワ2号は残す）
        $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'transport' => '電車'])->assertOk();
        $this->assertSame(['hand@ikusa.co.jp', self::SANWA2], array_column($this->g['att']['E1'], 'email'));
    }

    public function test_保存で外す・埋まっていれば知らせる・連携していなければ保存だけして案内(): void
    {
        $me = $this->me();
        $p = $this->project(['audio_equipment' => '会場音響', 'transport' => 'IKUSAカー1号・2号']);
        $this->g['att']['E1'] = [['email' => self::CAR1, 'resource' => true, 'responseStatus' => 'accepted'], ['email' => self::CAR2, 'resource' => true, 'responseStatus' => 'accepted']];

        // 2号を消す＝2号だけ外す
        $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'transport' => 'IKUSAカー1号'])->assertOk();
        $this->assertSame([self::CAR1], array_column($this->g['att']['E1'], 'email'));

        // 埋まっているCUBEは押さえない＝保存はして、知らせる
        $this->g['list'][self::CUBE] = [$this->ev('X9', '【確定東】ほかの案件', self::CUBE)];
        $res = $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'audio_equipment' => 'CUBE'])->assertOk()->json();
        $this->assertSame('CUBE', $p->fresh()->audio_equipment);
        $this->assertStringContainsString('押さえられませんでした', implode('', $res['gear']));
        $this->assertSame([self::CAR1], array_column($this->g['att']['E1'], 'email'));

        // 連携していない人の保存：値は保存・カレンダーは触らない・案内を出す
        $other = $this->me(false);
        $n = count($this->patches());
        $res = $this->actingAsPerson($other)->postJson('/projects/cells', ['id' => $p->id, 'transport' => 'IKUSAカー2号'])->assertOk()->json();
        $this->assertSame('IKUSAカー2号', $p->fresh()->transport);
        $this->assertStringContainsString('連携すると', $res['gear'][0]);
        $this->assertCount($n, $this->patches());

        // ①（カレンダー→ECS）の書き戻しでは②は動かない（行ったり来たりしない）
        $n = count($this->patches());
        GearCalendars::writeBack($p->fresh(), 'vehicle', [$this->gear(self::CAR1)->id], GearCalendars::all('東京', 'vehicle'));
        $this->assertSame('IKUSAカー1号', $p->fresh()->transport);
        $this->assertCount($n, $this->patches());
    }

    /** 2026-12-25 🐞#23：時間帯が日本でないカレンダーは、前の日・次の日の終日の予定まで返してくる。 */
    public function test_前の日や次の日の予定は埋まりに数えない_またがる予定は数える(): void
    {
        $me = $this->me();
        $p = $this->project();
        $gid = $this->gear(self::SANWA1)->id;
        $allDay = fn (string $from, string $to) => ['start' => ['date' => $from], 'end' => ['date' => $to]] + $this->ev('X9', 'ほかの案件', self::SANWA1);
        $free = function () use ($me, $p) {
            return $this->actingAsPerson($me)->getJson('/gear/project/'.$p->id)->assertOk()->json('candidates.0.gears.0.free');
        };

        $this->g['list'][self::SANWA1] = [$allDay('2027-01-14', '2027-01-15'), $allDay('2027-01-16', '2027-01-17')];
        $this->assertTrue($free());

        foreach ([['2027-01-15', '2027-01-16'], ['2027-01-14', '2027-01-16'], ['2026-10-01', '2027-02-01']] as [$from, $to]) {
            $this->g['list'][self::SANWA1] = [$allDay($from, $to)];
            $this->assertFalse($free(), $from.'〜'.$to);
            $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $gid])->assertStatus(422);
        }

        $this->g['list'][self::SANWA1] = [$allDay('2027-01-14', '2027-01-15')];
        $this->actingAsPerson($me)->postJson('/gear/project/'.$p->id.'/hold', ['gear_id' => $gid])->assertOk();
    }

    /** 2026-12-25 🐞#24：東京が巻き取った名古屋の案件は、東京の車・音響を使う。ヘルプだけなら登録した拠点のまま。 */
    public function test_巻き取った案件は巻き取った拠点の車と音響(): void
    {
        $me = $this->me();
        $p = $this->project(['office' => '名古屋', 'transport' => 'IKUSAカー']);
        $share = \App\Models\ProjectShare::create(['project_id' => $p->id, 'office' => '東京', 'kind' => 'ヘルプ']);
        $url = '/gear/project/'.$p->id;
        $this->assertSame('名古屋', $this->actingAsPerson($me)->getJson($url.'?kind=vehicle')->json('office'));

        // withoutEvents＝カレンダーの予定を自動で直す処理（CalendarFollow）は、ここでは見ない
        \App\Models\ProjectShare::withoutEvents(fn () => $share->update(['kind' => '巻き取り']));
        $box = $this->actingAsPerson($me)->getJson($url.'?kind=vehicle')->assertOk()->json();
        $this->assertSame('東京', $box['office']);
        $this->assertCount(4, $box['checks']);
        $this->assertCount(3, $this->actingAsPerson($me)->getJson($url)->json('candidates.0.gears'));
        $this->actingAsPerson($me)->postJson($url.'/hold', ['gear_id' => $box['checks'][0]['gear_id'], 'kind' => 'vehicle'])->assertOk();

        // 逆向き：巻き取りをやめても、もう押さえた東京の車は見えて外せる
        \App\Models\ProjectShare::withoutEvents(fn () => $share->delete());
        $box = $this->actingAsPerson($me)->getJson($url.'?kind=vehicle')->assertOk()->json();
        $this->assertSame('名古屋', $box['office']);
        $this->assertSame([true], array_column($box['checks'], 'held'));
        $this->assertTrue($box['checks'][0]['checkable']);
    }

    public function test_巻き取りと号機を同時に保存しても巻き取った拠点の車を押さえる(): void
    {
        $me = $this->me(true, 'manager');
        $p = $this->project(['office' => '名古屋', 'transport' => null]);
        $this->actingAsPerson($me)->post('/project-form', [
            'project_id' => $p->id, 'office' => '名古屋', 'start_date' => self::DAY, 'intent' => 'publish',
            'content_names' => '水合戦', 'client' => 'OFS', 'required_count' => 8, 'ikusa_count' => '5',
            'transport' => 'IKUSAカー1号', 'share_multi' => 1, 'share_offices' => ['東京'], 'share_kinds' => ['東京' => '巻き取り'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('東京', GearCalendars::officeOf($p->fresh()));
        $this->assertStringContainsString('押さえた：', (string) session('status'));
    }

    public function test_案件一覧とアサイン表の選択肢も巻き取った拠点(): void
    {
        $me = $this->me(false, 'manager');
        $p = $this->project(['office' => '名古屋', 'transport' => null], null);
        \App\Models\ProjectShare::create(['project_id' => $p->id, 'office' => '東京', 'kind' => '巻き取り']);
        $card = collect($this->actingAsPerson($me)->get('/assign-sheet?month=2027-01')->assertOk()->original->getData()['cards'])->firstWhere('id', $p->id);
        $this->assertSame('東京', $card['gearOffice']);
        $this->assertSame('名古屋', $card['office']);
        $this->assertMatchesRegularExpression('/"gearOffice":"(東京|\\\\u6771\\\\u4eac)"/u', $this->actingAsPerson($me)->get('/projects?ym=2027-01')->assertOk()->getContent());
    }
}
