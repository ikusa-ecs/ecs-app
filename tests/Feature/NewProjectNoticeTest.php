<?php

namespace Tests\Feature;

use App\Models\SfInboxItem;
use App\Support\ChatworkMentions;
use App\Support\ChatworkRooms;
use App\Support\NewProjectNotice;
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

    private function register(string $date, string $name = '水合戦', string $category = '追加案件'): void
    {
        $this->actingAsPerson(PersonFactory::new()->create(['name' => '山田 太郎', 'office' => '東京']))
            ->post('/project-form', [
                'content_names' => $name,
                'start_date' => $date,
                'required_count' => '10',
                'ikusa_count' => '5',
                'office' => '東京',
                'addtl' => $category,
                'intent' => 'publish',
            ]);
    }

    /** メンションは追加案件のときだけ。通常案件は知らせだけで、人を選んでいても呼ばない（2026-12-17 小沼さん）。 */
    public function test_mention_only_for_extra_project(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '999']);
        $tokyo = PersonFactory::new()->create(['name' => '東京 担当', 'chatwork_id' => '200']);
        ChatworkMentions::save(ChatworkMentions::officeKey(ChatworkRooms::NEW_PROJECT, '東京'), [$tokyo->id]);

        $this->register(now('Asia/Tokyo')->addDays(10)->toDateString(), '水合戦', '通常案件');
        $this->register(now('Asia/Tokyo')->addDays(11)->toDateString(), 'チャンバラ合戦', '追加案件');

        $sent = $this->sent();
        $this->assertCount(2, $sent, '通常案件も知らせ自体は送る');
        $this->assertStringContainsString('水合戦', $sent[0]['body']);
        $this->assertStringNotContainsString('[To:', $sent[0]['body'], '通常案件はメンションしない');
        $this->assertStringContainsString('[To:200]', $sent[1]['body'], '追加案件はメンションする');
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

    /** 拠点ごとのアサイン担当にメンション（2026-12-16）。拠点の人が空なら共通の人。 */
    public function test_mention_is_split_by_office(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '999']);
        $common = PersonFactory::new()->create(['name' => '共通 さん', 'chatwork_id' => '100']);
        $tokyo = PersonFactory::new()->create(['name' => '東京 担当', 'chatwork_id' => '200']);
        $osaka = PersonFactory::new()->create(['name' => '大阪 担当', 'chatwork_id' => '300']);
        ChatworkMentions::save(ChatworkRooms::NEW_PROJECT, [$common->id]);
        ChatworkMentions::save(ChatworkMentions::officeKey(ChatworkRooms::NEW_PROJECT, '大阪'), [$osaka->id]);

        // 東京の行が空 → 共通の人。
        $this->register(now('Asia/Tokyo')->addDays(10)->toDateString());
        $this->assertStringContainsString('[To:100]', $this->sent()[0]['body']);

        // 東京の行を選ぶ → 東京の担当だけ（共通の人は付かない）。
        ChatworkMentions::save(ChatworkMentions::officeKey(ChatworkRooms::NEW_PROJECT, '東京'), [$tokyo->id]);
        $this->register(now('Asia/Tokyo')->addDays(11)->toDateString(), 'チャンバラ合戦');
        $body = $this->sent()[1]['body'];
        $this->assertStringContainsString('[To:200]', $body);
        $this->assertStringNotContainsString('[To:100]', $body);
        $this->assertStringNotContainsString('[To:300]', $body, '大阪の担当は東京の案件で呼ばない');

        $this->assertSame('new_project@大阪', ChatworkMentions::kindFor(ChatworkRooms::NEW_PROJECT, '大阪'));
        $this->assertSame(ChatworkRooms::NEW_PROJECT, ChatworkMentions::kindFor(ChatworkRooms::NEW_PROJECT, '名古屋'));
    }

    /** 設定画面に拠点の行が出て、保存できる。 */
    public function test_settings_saves_office_mentions(): void
    {
        $admin = PersonFactory::new()->admin()->create(['office' => '東京']);
        $osaka = PersonFactory::new()->create(['name' => '大阪 担当', 'chatwork_id' => '300']);
        $key = ChatworkMentions::officeKey(ChatworkRooms::NEW_PROJECT, '大阪');

        $this->actingAsPerson($admin)->get('/settings')->assertOk()->assertSee('メンションする人（大阪の案件）')
            ->assertSee('data-kind="'.$key.'"', false);
        $this->post('/settings/chatwork-rooms', ['mentions' => [$key => [$osaka->id]]]);
        $this->assertSame([$osaka->id], ChatworkMentions::ids($key));
    }

    /** 「全部」の部屋を決めたら：いつもの部屋＝追加案件だけ／全部の部屋＝全部・メンションなし（2026-12-21 小沼さん）。 */
    public function test_all_room_gets_everything_and_main_room_only_extra(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '999', ChatworkRooms::NEW_PROJECT_ALL => '777']);
        $tokyo = PersonFactory::new()->create(['name' => '東京 担当', 'chatwork_id' => '200']);
        ChatworkMentions::save(ChatworkMentions::officeKey(ChatworkRooms::NEW_PROJECT, '東京'), [$tokyo->id]);

        $this->register(now('Asia/Tokyo')->addDays(10)->toDateString(), '水合戦', '通常案件');
        $this->register(now('Asia/Tokyo')->addDays(11)->toDateString(), 'チャンバラ合戦', '追加案件');

        $sent = $this->sent();
        $to = fn ($room) => array_values(array_filter($sent, fn ($r) => str_contains($r->url(), '/rooms/'.$room.'/')));
        $this->assertCount(1, $to('999'), 'いつもの部屋は追加案件だけ');
        $this->assertStringContainsString('チャンバラ合戦', $to('999')[0]['body']);
        $this->assertStringContainsString('[To:200]', $to('999')[0]['body']);
        $this->assertCount(2, $to('777'), '全部の部屋は通常案件も');
        foreach ($to('777') as $r) {
            $this->assertStringNotContainsString('[To:', $r['body'], '全部の部屋はだれも呼ばない');
        }
    }

    /** 通常案件は夕方のまとめでいつもの部屋へ1通。0件なら送らない・送ったら空になる（2026-12-21 小沼さん）。 */
    public function test_digest_sends_normal_projects_to_main_room(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '999', ChatworkRooms::NEW_PROJECT_ALL => '777']);
        $this->register(now('Asia/Tokyo')->addDays(10)->toDateString(), '水合戦', '通常案件');
        $this->register(now('Asia/Tokyo')->addDays(11)->toDateString(), 'チャンバラ合戦', '追加案件');
        $this->register(now('Asia/Tokyo')->addDays(12)->toDateString(), '謎解き', '通常案件');
        $before = count($this->sent());

        $this->assertSame(2, NewProjectNotice::sendDigest());
        $sent = $this->sent();
        $this->assertCount($before + 1, $sent);
        $last = end($sent);
        $this->assertStringContainsString('/rooms/999/', $last->url());
        $this->assertStringContainsString('通常案件 2件', $last['body']);
        $this->assertStringContainsString('水合戦', $last['body']);
        $this->assertStringNotContainsString('チャンバラ合戦', $last['body'], '追加案件はもう届いているので入れない');
        $this->assertStringNotContainsString('[To:', $last['body']);

        $this->assertSame(0, NewProjectNotice::sendDigest(), '送ったら空');
        $this->assertCount($before + 1, $this->sent());
    }

    /** 全部の部屋を決めていなければ、まとめはたまらない（今までどおり1件ずつ）。 */
    public function test_no_digest_without_all_room(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '999']);
        $this->register(now('Asia/Tokyo')->addDays(10)->toDateString(), '水合戦', '通常案件');
        $this->assertSame(0, NewProjectNotice::sendDigest());
        $this->assertCount(1, $this->sent());
    }

    /** 全部の部屋だけ決めて、いつもの部屋が空でも、全部の部屋には届く。同じ番号なら1通だけ。 */
    public function test_all_room_alone_and_same_room(): void
    {
        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT_ALL => '777']);
        $this->register(now('Asia/Tokyo')->addDays(10)->toDateString(), '水合戦', '通常案件');
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('/rooms/777/', $this->sent()[0]->url());

        ChatworkRooms::save([ChatworkRooms::NEW_PROJECT => '777']);
        $this->register(now('Asia/Tokyo')->addDays(11)->toDateString(), 'チャンバラ合戦', '通常案件');
        $this->assertCount(2, $this->sent(), '同じ部屋なら2通にしない');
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
