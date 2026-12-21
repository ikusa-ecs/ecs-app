<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\SfInboxItem;
use App\Support\SfInboxRegister;
use App\Support\SfPull;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SFで失注になったら、登録ずみの案件をキャンセルにして担当営業のマイページに知らせる（2026-12-14 小沼さん）。
 * 本物のSF・Googleにはつながず、にせものの返事で確かめる。
 */
class SfLostCancelTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '006AAAAAAAAAAAAAL1';

    private function opp(string $stage): array
    {
        return [
            'Id' => self::ID, 'Name' => '失注テスト商談', 'StageName' => $stage,
            'Account' => ['Name' => 'テスト株式会社'], 'Owner' => ['Email' => 'sales@example.com'],
            'kaisaibi__c' => '2027-02-10', 'ninzu__c' => 50, 'OpportunityLineItems' => null,
        ];
    }

    private function pull(string $stage, array $more = []): array
    {
        config([
            'services.salesforce.url' => 'https://example.my.salesforce.com',
            'services.salesforce.client_id' => 'test-id',
            'services.salesforce.client_secret' => 'test-secret',
        ]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake($more + [
            '*/services/oauth2/token' => Http::response(['access_token' => 'tok', 'instance_url' => 'https://example.my.salesforce.com']),
            '*/services/data/*' => Http::response(['done' => true, 'totalSize' => 1, 'records' => [$this->opp($stage)]]),
        ]);

        return SfPull::run(true);
    }

    /** Aヨミで届いて登録ずみにした案件を作る。 */
    private function registered(): Project
    {
        $this->pull('Aヨミ');
        $item = SfInboxItem::where('sf_opportunity_id', self::ID)->firstOrFail();
        $r = SfInboxRegister::register($item, '東京', null);
        $this->assertTrue($r['ok'], $r['message']);

        return Project::findOrFail($r['project_id']);
    }

    public function test_失注に変わったら案件をキャンセルにして_知らせを残す(): void
    {
        $project = $this->registered();
        $this->assertFalse((bool) $project->is_cancelled);

        $r = $this->pull('失注');

        $this->assertSame(1, $r['cancelled']);
        $this->assertTrue((bool) $project->fresh()->is_cancelled);
        $this->assertNotNull(Project::find($project->id), '案件は消さない（印だけ）');
        $item = SfInboxItem::where('sf_opportunity_id', self::ID)->first();
        $this->assertSame(SfInboxItem::REGISTERED, $item->status);
        $this->assertNotNull($item->lost_at);
        $this->assertNull($item->lost_seen_at);
        $this->assertStringContainsString('キャンセルにしました', $item->lost_note);
        $this->assertStringNotContainsString('カレンダー', $item->lost_note);   // 登録した予定が無ければ何も書かない
    }

    public function test_前から失注のものを読み直しても_人が外したキャンセルを戻さない(): void
    {
        $project = $this->registered();
        $this->pull('失注');
        $project->fresh()->update(['is_cancelled' => false]);   // 人がキャンセルを外した

        $r = $this->pull('失注');   // 夜の全件読みでもう一度読んだ

        $this->assertSame(0, $r['cancelled']);
        $this->assertFalse((bool) $project->fresh()->is_cancelled);
    }

    public function test_取り込み待ちのあいだの失注は案件に触らない(): void
    {
        $this->pull('Aヨミ');
        $r = $this->pull('失注');

        $this->assertSame(0, $r['cancelled']);
        $this->assertSame(0, Project::count());
        $this->assertNull(SfInboxItem::where('sf_opportunity_id', self::ID)->first()->lost_at);
    }

    public function test_ドライブのフォルダは作った人の名義でゴミ箱へ移す(): void
    {
        $maker = PersonFactory::new()->create(['must_onboard' => false]);
        \App\Models\GoogleCalendarLink::create(['person_id' => $maker->id, 'refresh_token' => 'r', 'google_email' => 'm@example.com']);
        config(['services.google_calendar.client_id' => 'g', 'services.google_calendar.client_secret' => 's']);
        $project = $this->registered();
        $project->update(['drive_folder_id' => 'FOLDER1', 'drive_folder_url' => 'https://drive.google.com/drive/folders/FOLDER1', 'drive_folder_by' => $maker->id]);

        $this->pull('失注', [
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'gtok']),
            'www.googleapis.com/drive/v3/files/*' => Http::response(['id' => 'FOLDER1', 'trashed' => true]),
        ]);

        Http::assertSent(fn ($req) => $req->method() === 'PATCH' && str_contains($req->url(), '/drive/v3/files/FOLDER1') && $req['trashed'] === true);
        $this->assertNull($project->fresh()->drive_folder_id);
        $this->assertStringContainsString('ゴミ箱', SfInboxItem::where('sf_opportunity_id', self::ID)->first()->lost_note);
    }

    public function test_カレンダーの予定は消さずに名前の頭へキャンセルを付ける(): void
    {
        $maker = PersonFactory::new()->create(['must_onboard' => false]);
        \App\Models\GoogleCalendarLink::create(['person_id' => $maker->id, 'refresh_token' => 'r', 'google_email' => 'm@example.com']);
        config(['services.google_calendar.client_id' => 'g', 'services.google_calendar.client_secret' => 's']);
        $project = $this->registered();
        $kinds = ['EV1' => 'main', 'EV2' => 'arena_allday', 'EV3' => 'arena_timed'];
        foreach (['EV1' => '【確定東】会議室_テスト株式会社様50名', 'EV2' => '【キャンセル】もう付いている', 'EV3' => '消された予定'] as $ev => $title) {
            \App\Models\ProjectCalendarEvent::create(['project_id' => $project->id, 'kind' => $kinds[$ev], 'calendar_id' => 'cal@example.com',
                'google_event_id' => $ev, 'title' => $title, 'registered_by' => $maker->id]);
        }

        $this->pull('失注', [
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'gtok']),
            'www.googleapis.com/calendar/v3/calendars/*/events/EV1' => Http::response(['id' => 'EV1', 'summary' => '【確定東】会議室_テスト株式会社様50名']),
            'www.googleapis.com/calendar/v3/calendars/*/events/EV2' => Http::response(['id' => 'EV2', 'summary' => '【キャンセル】もう付いている']),
            'www.googleapis.com/calendar/v3/calendars/*/events/EV3' => Http::response([], 404),
        ]);

        Http::assertSent(fn ($req) => $req->method() === 'PATCH' && str_ends_with($req->url(), '/events/EV1') && $req['summary'] === '【キャンセル】【確定東】会議室_テスト株式会社様50名');
        Http::assertNotSent(fn ($req) => $req->method() === 'PATCH' && (str_ends_with($req->url(), '/events/EV2') || str_ends_with($req->url(), '/events/EV3')));
        Http::assertNotSent(fn ($req) => $req->method() === 'DELETE' && str_contains($req->url(), '/calendar/'));
        $this->assertSame(3, \App\Models\ProjectCalendarEvent::where('project_id', $project->id)->count());
        $this->assertStringContainsString('【キャンセル】', SfInboxItem::where('sf_opportunity_id', self::ID)->first()->lost_note);
    }

    public function test_中止とキャンセルのフェーズも対象で_ほかのフェーズは対象外(): void
    {
        foreach (['失注', '失注（他社）', '中止', 'キャンセル'] as $stage) {
            $this->assertTrue(SfPull::isLost([\App\Support\SfOpportunityMap::F_STAGE => $stage]), $stage);
        }
        foreach (['Aヨミ', 'Bヨミ', '受注', '', null] as $stage) {
            $this->assertFalse(SfPull::isLost([\App\Support\SfOpportunityMap::F_STAGE => $stage]), (string) $stage);
        }
    }

    public function test_担当営業のマイページに知らせが出て_確認したで消える(): void
    {
        $me = PersonFactory::new()->create(['email' => 'sales@example.com', 'office' => '東京', 'must_onboard' => false]);
        $this->registered();
        $this->pull('失注');
        $item = SfInboxItem::where('sf_opportunity_id', self::ID)->first();

        $this->actingAsPerson($me)->get('/mypage')->assertOk()->assertSee('失注のため、案件をキャンセルにしました');

        $this->actingAsPerson($me)->post("/mypage/sf-inbox/{$item->id}/seen-lost")->assertRedirect('/mypage');
        $this->assertNotNull($item->fresh()->lost_seen_at);
        $this->actingAsPerson($me)->get('/mypage')->assertOk()->assertDontSee('失注のため、案件をキャンセルにしました');
    }

    public function test_ほかの人は確認したを押せない(): void
    {
        $other = PersonFactory::new()->create(['email' => 'other@example.com', 'must_onboard' => false]);
        $this->registered();
        $this->pull('失注');
        $item = SfInboxItem::where('sf_opportunity_id', self::ID)->first();

        $this->actingAsPerson($other)->post("/mypage/sf-inbox/{$item->id}/seen-lost")->assertForbidden();
        $this->assertNull($item->fresh()->lost_seen_at);
    }

    /** 2026-12-21 小沼さん：スタッフへのお断りはアサイン担当がするので、ECS連絡用の部屋にも知らせる。 */
    public function test_失注のときECS連絡用のチャットワーク部屋にも知らせる(): void
    {
        $project = $this->registered();
        $staff = PersonFactory::new()->create(['name' => '失注テスト太郎']);
        \App\Models\Assignment::create([
            'project_id' => $project->id, 'staff_id' => $staff->id, 'role' => 'OP',
            'date' => $project->start_date, 'status' => '確定',
        ]);
        config(['services.chatwork.token' => 'dummy', 'services.chatwork.room' => '111']);

        $this->pull('失注', ['api.chatwork.com/*' => Http::response(['message_id' => '1'], 200)]);

        $sent = collect(Http::recorded())->map(fn ($r) => $r[0])
            ->filter(fn ($req) => str_contains($req->url(), 'api.chatwork.com'))->values();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('/rooms/111/messages', $sent[0]->url());
        $body = (string) ($sent[0]->data()['body'] ?? '');
        $this->assertStringContainsString('失注になったので、案件をキャンセルにしました', $body);
        $this->assertStringContainsString('失注テスト太郎', $body);
        $this->assertStringContainsString('スタッフへ失注もしくは延期になった連絡をお願いします', $body);
        $this->assertStringContainsString('/project-form?project='.$project->id, $body);
        $this->assertTrue((bool) $project->fresh()->is_cancelled);
    }

    public function test_チャットワークのトークンが無ければ送らず_キャンセルはする(): void
    {
        $project = $this->registered();
        config(['services.chatwork.token' => '', 'services.chatwork.room' => '111']);

        $this->pull('失注', ['api.chatwork.com/*' => Http::response(['message_id' => '1'], 200)]);

        $this->assertTrue((bool) $project->fresh()->is_cancelled);
        $this->assertFalse(collect(Http::recorded())->contains(fn ($r) => str_contains($r[0]->url(), 'api.chatwork.com')));
    }

    public function test_チャットワークに送れなくても_キャンセルとマイページの知らせは残る(): void
    {
        $project = $this->registered();
        config(['services.chatwork.token' => 'dummy', 'services.chatwork.room' => '111']);

        $this->pull('失注', ['api.chatwork.com/*' => Http::response('ng', 500)]);

        $this->assertTrue((bool) $project->fresh()->is_cancelled);
        $item = SfInboxItem::where('sf_opportunity_id', self::ID)->first();
        $this->assertNotNull($item->lost_at);
    }
}
