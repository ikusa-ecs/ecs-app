<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Assignment;
use App\Models\ProjectDispatch;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 外のシステム向けAPI 第一弾＝イベント情報を読むだけ（2026-12-02 小沼さん）。
 *
 * 【守りたいこと】
 *  ・鍵が無い／違う／止めた鍵では何も見られない（401）
 *  ・中止の案件は出さない／スタッフは確定だけ・名前と役割だけ（連絡先などは出さない）
 *  ・車両・音響・派遣の人数・D/SDは出す
 *  ・鍵の発行・停止はAdministratorだけ。鍵そのものはDBに入れない
 */
class ApiEventsTest extends TestCase
{
    use RefreshDatabase;

    private function token(): string
    {
        return ApiClient::issue('テスト用システム')[1];
    }

    public function test_鍵が無い_違う_止めた鍵では見られない(): void
    {
        $this->getJson('/api/v1/events')->assertStatus(401);
        $this->withToken('ecs_wrong')->getJson('/api/v1/events')->assertStatus(401);

        [$client, $token] = ApiClient::issue('止めるシステム');
        $this->withToken($token)->getJson('/api/v1/events')->assertOk();
        $client->update(['revoked_at' => now()]);
        $this->withToken($token)->getJson('/api/v1/events')->assertStatus(401);
    }

    public function test_鍵そのものはDBに入れない(): void
    {
        [$client, $token] = ApiClient::issue('A');

        $this->assertStringStartsWith('ecs_', $token);
        $this->assertNotSame($token, $client->fresh()->token_hash);
        $this->assertSame(0, ApiClient::where('token_hash', $token)->count());
    }

    public function test_決めた項目が出て_中止と仮と個人情報は出ない(): void
    {
        $d = PersonFactory::new()->create(['name' => 'ディレ太郎']);
        $ok = PersonFactory::new()->create(['role' => 'staff', 'name' => '確定花子', 'email' => 'hanako@example.com']);
        $kari = PersonFactory::new()->create(['role' => 'staff', 'name' => '仮次郎']);

        $p = ProjectFactory::new()->create([
            'start_date' => '2026-12-10', 'office' => '東京', 'client' => '株式会社テスト',
            'location' => '体育館　東京都千代田区1-1', 'director_id' => $d->id,
            'transport' => 'ハイエース', 'audio_equipment' => '持ち込み', 'required_count' => 5,
        ]);
        $gone = ProjectFactory::new()->create(['start_date' => '2026-12-11', 'is_cancelled' => true]);

        Assignment::create(['project_id' => $p->id, 'staff_id' => $ok->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-12-10']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $kari->id, 'role' => 'OP', 'status' => '仮', 'date' => '2026-12-10']);
        ProjectDispatch::create(['project_id' => $p->id, 'agency' => '派遣会社', 'count' => 3, 'status' => '確定', 'requested_on' => '2026-12-10']);

        $res = $this->withToken($this->token())
            ->getJson('/api/v1/events?from=2026-12-01&to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('events.0.id', $p->id)
            ->assertJsonPath('events.0.company', '株式会社テスト')
            ->assertJsonPath('events.0.venue.name_and_address', '体育館　東京都千代田区1-1')
            ->assertJsonPath('events.0.director', 'ディレ太郎')
            ->assertJsonPath('events.0.director_id', $d->id)
            ->assertJsonPath('events.0.sub_director_id', null)
            ->assertJsonPath('events.0.staff', [['name' => '確定花子', 'role' => 'FC']])
            ->assertJsonPath('events.0.dispatch_count', 3)
            ->assertJsonPath('events.0.transport', 'ハイエース')
            ->assertJsonPath('events.0.audio_equipment', '持ち込み')
            ->assertJsonPath('events.0.required_count', 5);

        $body = $res->getContent();
        $this->assertStringNotContainsString('仮次郎', $body, '仮のスタッフは出さない');
        $this->assertStringNotContainsString('hanako@example.com', $body, '連絡先は出さない');
        $this->assertStringNotContainsString($gone->id, $body, '中止の案件は出さない');

        // 1件ずつ：中止は見つからない扱い
        $this->withToken($this->token())->getJson('/api/v1/events/'.$p->id)->assertOk()->assertJsonPath('event.id', $p->id);
        $this->withToken($this->token())->getJson('/api/v1/events/'.$gone->id)->assertStatus(404);
    }

    public function test_営業担当とつながっているカレンダーの予定が出る_手の印だけは出さない(): void
    {
        $p = ProjectFactory::new()->create(['start_date' => '2026-12-10', 'office' => '東京', 'sales_owners' => ['南 圭', '', '北 太郎']]);
        $hand = ProjectFactory::new()->create(['start_date' => '2026-12-11', 'office' => '東京', 'sales_owners' => null]);
        \App\Models\ProjectCalendarEvent::create(['project_id' => $p->id, 'kind' => 'main', 'calendar_id' => 'ikusa@ikusa.co.jp', 'google_event_id' => 'EV1']);
        \App\Models\ProjectCalendarEvent::create(['project_id' => $hand->id, 'kind' => \App\Support\ProjectEventCalendar::KIND_MANUAL, 'calendar_id' => '', 'google_event_id' => '']);

        $this->withToken($this->token())
            ->getJson('/api/v1/events?from=2026-12-01&to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('events.0.sales', ['南 圭', '北 太郎'])
            ->assertJsonPath('events.0.calendar_events', [['kind' => 'main', 'calendar_id' => 'ikusa@ikusa.co.jp', 'event_id' => 'EV1']])
            ->assertJsonPath('events.1.sales', [])
            ->assertJsonPath('events.1.calendar_events', []);
    }

    public function test_拠点と期間で絞れる(): void
    {
        ProjectFactory::new()->create(['start_date' => '2026-12-10', 'office' => '東京']);
        $nagoya = ProjectFactory::new()->create(['start_date' => '2026-12-10', 'office' => '名古屋']);
        ProjectFactory::new()->create(['start_date' => '2027-02-10', 'office' => '名古屋']);

        $this->withToken($this->token())
            ->getJson('/api/v1/events?from=2026-12-01&to=2026-12-31&office='.urlencode('名古屋'))
            ->assertOk()->assertJsonPath('count', 1)->assertJsonPath('events.0.id', $nagoya->id);

        $this->withToken($this->token())->getJson('/api/v1/events?from=2026-12-31&to=2026-12-01')->assertStatus(422);
        $this->withToken($this->token())->getJson('/api/v1/events?from=2026-01-01&to=2027-12-31')->assertStatus(422);
    }

    public function test_鍵の発行と停止はAdministratorだけ(): void
    {
        $manager = PersonFactory::new()->create(['permission' => 'manager']);
        $this->actingAsPerson($manager)->post('/admin-console/api-clients', ['name' => 'X'])->assertForbidden();
        $this->assertSame(0, ApiClient::count());

        $admin = PersonFactory::new()->create(['permission' => 'admin']);
        $this->actingAsPerson($admin)->post('/admin-console/api-clients', ['name' => '社内ポータル'])
            ->assertRedirect('/admin-console')
            ->assertSessionHas('api_new_token');
        $client = ApiClient::firstOrFail();
        $this->assertSame('社内ポータル', $client->name);
        // 鍵そのものは発行直後の1回だけ出る。2回目に開いたときは出ない（一覧には名前だけ）
        $token = session('api_new_token');
        $this->actingAsPerson($admin)->get('/admin-console')->assertOk()->assertSee($token);
        $this->actingAsPerson($admin)->get('/admin-console')->assertOk()->assertSee('社内ポータル')->assertDontSee($token);

        $this->actingAsPerson($admin)->post('/admin-console/api-clients/'.$client->id.'/revoke')->assertRedirect('/admin-console');
        $this->assertTrue($client->fresh()->isRevoked());
    }
}
