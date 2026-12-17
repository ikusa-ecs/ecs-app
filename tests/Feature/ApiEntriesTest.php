<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Application;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /api/v1/entries（2026-12-17 小沼さん）＝大阪アサイン表のGASが、エントリーした人の名前を表に書くための窓口。
 *
 * 【守りたいこと】
 *  ・鍵が無いと見られない（401）・拠点の指定が要る（422）
 *  ・出すのは 案件ID・日付・名前 だけ（コメント・連絡先は出さない）
 *  ・今日より前の案件・中止の案件・他の拠点の案件は出さない
 *  ・他拠点のスタッフのエントリーは出さない（エントリー一覧と同じ決まり）
 */
class ApiEntriesTest extends TestCase
{
    use RefreshDatabase;

    private function token(): string
    {
        return ApiClient::issue('大阪アサイン表GAS')[1];
    }

    public function test_鍵と拠点が要る(): void
    {
        $this->getJson('/api/v1/entries?office=大阪')->assertStatus(401);
        $this->withToken($this->token())->getJson('/api/v1/entries')->assertStatus(422);
    }

    public function test_大阪の今日以降の案件の名前だけが出る(): void
    {
        $day = today()->addDays(5)->toDateString();
        $os1 = PersonFactory::new()->create(['role' => 'staff', 'name' => '大阪 花子', 'office' => '大阪', 'email' => 'hanako@example.com']);
        $os2 = PersonFactory::new()->create(['role' => 'staff', 'name' => '大阪 次郎', 'office' => '大阪']);
        $tk = PersonFactory::new()->create(['role' => 'staff', 'name' => '東京 三郎', 'office' => '東京']);

        $p = ProjectFactory::new()->create(['start_date' => $day, 'office' => '大阪']);
        $past = ProjectFactory::new()->create(['start_date' => today()->subDay()->toDateString(), 'office' => '大阪']);
        $gone = ProjectFactory::new()->create(['start_date' => $day, 'office' => '大阪', 'is_cancelled' => true]);
        $tokyo = ProjectFactory::new()->create(['start_date' => $day, 'office' => '東京']);

        Application::create(['staff_id' => $os1->id, 'project_id' => $p->id, 'intent' => '希望', 'note' => 'ひみつのコメント']);
        Application::create(['staff_id' => $os2->id, 'project_id' => $p->id, 'intent' => '希望']);
        Application::create(['staff_id' => $tk->id, 'project_id' => $p->id, 'intent' => '希望']);
        Application::create(['staff_id' => $os1->id, 'project_id' => $past->id, 'intent' => '希望']);
        Application::create(['staff_id' => $os1->id, 'project_id' => $gone->id, 'intent' => '希望']);
        Application::create(['staff_id' => $os1->id, 'project_id' => $tokyo->id, 'intent' => '希望']);

        $res = $this->withToken($this->token())
            ->getJson('/api/v1/entries?office='.urlencode('大阪'))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('entries.0.project_id', $p->id)
            ->assertJsonPath('entries.0.date', $day)
            ->assertJsonPath('entries.0.names', [$os1->fresh()->name, $os2->fresh()->name]);

        $body = $res->getContent();
        $this->assertStringNotContainsString('ひみつのコメント', $body, 'コメントは出さない');
        $this->assertStringNotContainsString('hanako@example.com', $body, '連絡先は出さない');
        $this->assertStringNotContainsString($tk->fresh()->name, $body, '他拠点のスタッフのエントリーは出さない');
    }

    public function test_言い換えの書き方も同じ人として返す(): void
    {
        $day = today()->addDays(3)->toDateString();
        $ike = PersonFactory::new()->create(['role' => 'staff', 'name' => '池田 昌広', 'office' => '大阪']);
        $p = ProjectFactory::new()->create(['start_date' => $day, 'office' => '大阪']);
        Application::create(['staff_id' => $ike->id, 'project_id' => $p->id, 'intent' => '希望']);

        $keys = $this->withToken($this->token())
            ->getJson('/api/v1/entries?office='.urlencode('大阪'))
            ->assertOk()
            ->json('entries.0.keys.0');

        $this->assertContains('池田昌広', $keys);
        $this->assertContains('池田まさひろ', $keys, '表の「池田まさひろ」も同じ人＝二重に書かない');
    }
}
