<?php

namespace Tests\Feature;

use App\Models\SfInboxItem;
use App\Support\ChatworkRooms;
use App\Support\SfInboxRegister;
use App\Support\SfInboxSample;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 差し込み案件の知らせ（先人 #19・2026-12-09 小沼さん＝全部知らせる・メンションなし）。
 *  ・案件登録で新しい案件ができたら、「新しい案件」の部屋に1通。メンション（[To:]）は付けない。
 *  ・部屋が決まっていなければ送らない（共通の部屋にも落とさない）。
 *  ・開催日が過ぎた案件・既存の案件の更新は送らない。
 *  ・Salesforce受信箱から登録したときも送る。連日イベントは1通にまとめる。
 */
class NewProjectNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.chatwork.token' => 'dummy', 'services.chatwork.room' => '111']);
        Http::fake(['api.chatwork.com/*' => Http::response(['message_id' => '1'], 200)]);
    }

    private function sent(): array
    {
        return collect(Http::recorded())
            ->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => str_contains($r->url(), '/messages'))
            ->values()->all();
    }

    private function register(string $date, string $name = '水合戦'): void
    {
        $this->actingAsPerson(PersonFactory::new()->create(['name' => '山田 太郎', 'office' => '東京']))
            ->post('/project-form', [
                'content_names' => $name,
                'start_date' => $date,
                'required_count' => '10',
                'ikusa_count' => '5',
                'office' => '東京',
                'intent' => 'publish',
            ]);
    }

    public function test_new_project_is_posted_without_mention(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '999']);
        $this->register(now('Asia/Tokyo')->addDays(10)->toDateString());

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('/rooms/999/messages', $sent[0]->url());
        $body = $sent[0]['body'];
        $this->assertStringContainsString('新しい案件が登録されました', $body);
        $this->assertStringContainsString('水合戦', $body);
        $this->assertStringContainsString('登録：山田 太郎', $body);
        $this->assertStringNotContainsString('[To:', $body, 'メンションなし');
    }

    public function test_nothing_is_sent_without_the_room(): void
    {
        // 共通の部屋（111）はあるが、「新しい案件」の部屋は決めていない → 送らない。
        $this->register(now('Asia/Tokyo')->addDays(10)->toDateString());
        $this->assertCount(0, $this->sent());
    }

    public function test_past_project_and_updates_are_not_sent(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '999']);
        $this->register(now('Asia/Tokyo')->subDays(3)->toDateString(), '過去の案件');
        $this->assertCount(0, $this->sent(), '開催日が過ぎた案件は送らない');
    }

    public function test_salesforce_inbox_registration_is_sent_once_for_series(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '999']);
        SfInboxSample::seed();
        $item = SfInboxItem::where('sf_opportunity_id', '006SAMPLE000000001')->firstOrFail();
        $item->update(['payload' => array_merge($item->payload, ['kaisainissu__c' => 3])]);

        $this->assertTrue(SfInboxRegister::register($item, '東京', null)['ok']);

        $sent = $this->sent();
        $this->assertCount(1, $sent, '連日（3日）でも1通');
        $this->assertStringContainsString('Salesforce受信箱から', $sent[0]['body']);
        $this->assertStringContainsString('3日間', $sent[0]['body']);
    }
}
