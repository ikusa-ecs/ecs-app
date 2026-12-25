<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectShare;
use App\Support\ChatworkMentions;
use App\Support\ChatworkRooms;
use App\Support\CrossOfficeHelp;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 開催日の変更・他の拠点へのお願いを、その拠点のアサイン担当にすぐ知らせる（2026-12-25 小沼さん）。
 */
class ProjectChangeNoticeTest extends TestCase
{
    use RefreshDatabase;

    private Person $sales;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.chatwork.token' => 'dummy', 'services.chatwork.room' => '111']);
        Http::fake(['api.chatwork.com/*' => Http::response(['message_id' => '1'], 200)]);
        foreach (['東京', '大阪', '名古屋', '東北'] as $i => $name) {
            Office::firstOrCreate(['name' => $name], ['active' => true, 'sort_order' => $i]);
        }
        ChatworkRooms::save([ChatworkRooms::PROJECT_CHANGE => '999']);
        foreach (['東京' => '201', '大阪' => '202', '名古屋' => '203'] as $office => $cwid) {
            $p = PersonFactory::new()->create(['name' => $office.' 担当', 'office' => $office, 'chatwork_id' => $cwid]);
            ChatworkMentions::save(ChatworkMentions::officeKey(ChatworkRooms::PROJECT_CHANGE, $office), [$p->id]);
        }
        $this->sales = PersonFactory::new()->create(['name' => '営業 花子', 'office' => '東京', 'permission' => 'manager']);
    }

    private function day(int $n): string
    {
        return now('Asia/Tokyo')->addDays($n)->toDateString();
    }

    private function project(string $id, array $attrs = []): Project
    {
        return Project::create($attrs + ['id' => $id, 'project_name' => '水合戦', 'office' => '東京', 'start_date' => $this->day(20), 'client' => 'テスト商事']);
    }

    /** 送った文（返事のあとの処理まで動かしてから数える）。 */
    private function sent(): array
    {
        app()->terminate();

        return collect(Http::recorded())->map(fn ($x) => $x[0])
            ->filter(fn (Request $r) => str_contains($r->url(), '/rooms/'))->values()->all();
    }

    public function test_date_change_goes_to_own_office_and_asked_office(): void
    {
        $p = $this->project('P-1');
        ProjectShare::create(['project_id' => 'P-1', 'office' => '大阪', 'kind' => 'ヘルプ']);
        $this->actingAsPerson($this->sales);
        $p->update(['start_date' => $this->day(34)]);

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('/rooms/999/', $sent[0]->url());
        $body = $sent[0]['body'];
        $this->assertStringContainsString('[To:201]', $body);
        $this->assertStringContainsString('[To:202]', $body);
        $this->assertStringNotContainsString('[To:203]', $body, '関係ない拠点は呼ばない');
        $this->assertStringContainsString('開催日が変わりました（東京の案件）', $body);
        $this->assertStringContainsString(now('Asia/Tokyo')->addDays(20)->format('Y/n/j'), $body);
        $this->assertStringContainsString(' → '.now('Asia/Tokyo')->addDays(34)->format('Y/n/j'), $body);
        $this->assertStringContainsString('変えた人：営業 花子', $body);
    }

    public function test_other_fields_do_not_send(): void
    {
        $p = $this->project('P-1');
        $this->actingAsPerson($this->sales);
        $p->update(['client' => '別の会社', 'required_count' => 8]);
        $p->update(['start_date' => $this->day(20).' 00:00:00']);
        $this->assertCount(0, $this->sent());
    }

    /** 日付とお願いを一度に変えても1通。同じ操作の中で元に戻したものは知らせない。 */
    public function test_one_operation_is_one_message(): void
    {
        $p = $this->project('P-1');
        $q = $this->project('P-2');
        $this->actingAsPerson($this->sales);
        $p->update(['start_date' => $this->day(25)]);
        $p->update(['start_date' => $this->day(30)]);
        ProjectShare::create(['project_id' => 'P-1', 'office' => '名古屋', 'kind' => '巻き取り']);
        $q->update(['start_date' => $this->day(40)]);
        $q->update(['start_date' => $this->day(20)]);

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('開催日と、他の拠点へのお願いが変わりました', $sent[0]['body']);
        $this->assertStringContainsString('名古屋に「巻き取り」をお願い', $sent[0]['body']);
        $this->assertStringNotContainsString(now('Asia/Tokyo')->addDays(25)->format('Y/n/j'), $sent[0]['body']);
        $this->assertStringContainsString('[To:201]', $sent[0]['body']);
        $this->assertStringContainsString('[To:203]', $sent[0]['body']);
    }

    /** 案件編集の画面から：お願いする → 区分を変える → 外す。 */
    public function test_request_change_and_cancel_from_project_form(): void
    {
        $this->project('P-1');
        $this->actingAsPerson($this->sales);
        $post = fn (array $share) => $this->post('/project-form', [
            'project_id' => 'P-1', 'id' => 'P-1', 'content_names' => '水合戦', 'start_date' => $this->day(20),
            'required_count' => '10', 'ikusa_count' => '5', 'office' => '東京', 'addtl' => '通常案件', 'intent' => 'publish', 'share_multi' => '1',
        ] + $share);

        $post(['share_offices' => ['大阪'], 'share_kinds' => ['大阪' => '巻き取り']]);
        $this->assertSame(['大阪' => '巻き取り'], ProjectShare::where('project_id', 'P-1')->pluck('kind', 'office')->all());
        $post(['share_offices' => ['大阪'], 'share_kinds' => ['大阪' => '巻き取り']]);
        $post(['share_offices' => ['大阪'], 'share_kinds' => ['大阪' => 'ヘルプ']]);
        $post([]);

        $bodies = array_map(fn ($r) => $r['body'], $this->sent());
        $this->assertCount(3, $bodies, '変えずに保存した回は送らない');
        $this->assertStringContainsString('大阪に「巻き取り」をお願い', $bodies[0]);
        $this->assertStringContainsString('巻き取り → ヘルプ', $bodies[1]);
        $this->assertStringContainsString('大阪への「ヘルプ」のお願いを取りやめ', $bodies[2]);
        foreach ($bodies as $b) {
            $this->assertStringContainsString('[To:202]', $b);
        }
    }

    public function test_series_is_one_message(): void
    {
        $this->project('P-1');
        $this->project('P-2', ['parent_project_id' => 'P-1', 'start_date' => $this->day(21)]);
        $this->actingAsPerson($this->sales);
        foreach (['P-1', 'P-2'] as $id) {
            ProjectShare::create(['project_id' => $id, 'office' => '大阪', 'kind' => 'ヘルプ']);
        }
        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('2日分', $sent[0]['body']);
        $this->assertSame(1, substr_count($sent[0]['body'], 'をお願い'."\n"));
    }

    public function test_not_sent_cases(): void
    {
        $past = $this->project('P-1', ['start_date' => $this->day(-10)]);
        $cancelled = $this->project('P-2', ['is_cancelled' => true]);
        $help = $this->project('P-3');
        $undone = $this->project('P-4');
        $this->actingAsPerson($this->sales);
        $past->update(['start_date' => $this->day(-9)]);
        $cancelled->update(['start_date' => $this->day(30)]);
        // 他拠点の人を入れたときに自動で付くヘルプの印
        $this->assertTrue(CrossOfficeHelp::record($help, Person::where('office', '大阪')->first()));
        // 保存が途中で取り消された
        try {
            DB::transaction(function () use ($undone) {
                $undone->update(['start_date' => $this->day(50)]);
                throw new \RuntimeException('取り消し');
            });
        } catch (\RuntimeException) {
        }
        $this->assertCount(0, $this->sent());
    }

    /** 下書きの間は送らない。確定したときに、付いているお願いだけを1通で知らせる（2026-12-25 小沼さん）。 */
    public function test_draft_is_silent_until_confirmed(): void
    {
        $p = $this->project('P-1', ['status' => '下書き']);
        $this->actingAsPerson($this->sales);
        ProjectShare::create(['project_id' => 'P-1', 'office' => '大阪', 'kind' => '巻き取り']);
        $gone = ProjectShare::create(['project_id' => 'P-1', 'office' => '名古屋', 'kind' => 'ヘルプ']);
        $p->update(['start_date' => $this->day(25)]);
        $this->assertCount(0, $this->sent(), '下書きの間は送らない');

        // 確定と同時に、日付を変えて名古屋のお願いを外した
        $p->update(['status' => '未着手', 'start_date' => $this->day(30)]);
        $gone->delete();
        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('大阪に「巻き取り」をお願い', $sent[0]['body']);
        $this->assertStringNotContainsString('名古屋', $sent[0]['body']);
        $this->assertStringNotContainsString(' → ', $sent[0]['body'], '下書きの間の日付は、だれも知らない');

        $p->update(['status' => '確定']);
        $this->assertCount(1, $this->sent(), '確定したあとの状態の変更では送らない');
    }

    /** お願いの無い下書きを確定しても送らない。下書きに戻した操作も送らない。 */
    public function test_draft_without_request_is_silent(): void
    {
        $p = $this->project('P-1', ['status' => '下書き']);
        $q = $this->project('P-2', ['status' => '未着手']);
        $this->actingAsPerson($this->sales);
        $p->update(['status' => '未着手', 'start_date' => $this->day(30)]);
        $q->update(['status' => '下書き', 'start_date' => $this->day(30)]);
        $this->assertCount(0, $this->sent());
    }

    /** 変えたのがその拠点のアサイン担当本人だけなら送らない。ほかの担当がいれば、その人だけ呼ぶ。 */
    public function test_actor_is_not_called(): void
    {
        $p = $this->project('P-1');
        $this->actingAsPerson(Person::where('name', '東京 担当')->first());
        $p->update(['start_date' => $this->day(30)]);
        $this->assertCount(0, $this->sent());

        ProjectShare::create(['project_id' => 'P-1', 'office' => '大阪', 'kind' => 'ヘルプ']);
        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertStringNotContainsString('[To:201]', $sent[0]['body']);
        $this->assertStringContainsString('[To:202]', $sent[0]['body']);
    }

    /** お願い先の担当が決まっていなければ、To なしでも送る（黙って消えない）。 */
    public function test_sends_without_to_when_asked_office_has_no_people(): void
    {
        ChatworkMentions::save(ChatworkMentions::officeKey(ChatworkRooms::PROJECT_CHANGE, '大阪'), []);
        $this->project('P-1');
        $this->actingAsPerson(Person::where('name', '東京 担当')->first());
        ProjectShare::create(['project_id' => 'P-1', 'office' => '大阪', 'kind' => '巻き取り']);
        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertStringStartsWith('[info]', $sent[0]['body']);
    }

    /** 人を選んでいなければ「新しい案件」で選んだ人。東北は東京の人。 */
    public function test_falls_back_to_new_project_people(): void
    {
        ChatworkMentions::save(ChatworkMentions::officeKey(ChatworkRooms::PROJECT_CHANGE, '東京'), []);
        $x = PersonFactory::new()->create(['name' => '差込 担当', 'chatwork_id' => '301']);
        ChatworkMentions::save(ChatworkMentions::officeKey(ChatworkRooms::NEW_PROJECT, '東京'), [$x->id]);
        $p = $this->project('P-1', ['office' => '東北']);
        $this->actingAsPerson($this->sales);
        $p->update(['start_date' => $this->day(30)]);
        $this->assertStringContainsString('[To:301]', $this->sent()[0]['body']);
    }

    /** 部屋の番号が無ければ送らない（共通の部屋にも落とさない）。送れなくても保存は済む。 */
    public function test_no_room_and_failure(): void
    {
        ChatworkRooms::save([ChatworkRooms::PROJECT_CHANGE => '', ChatworkRooms::COMMON => '555']);
        $p = $this->project('P-1');
        $this->actingAsPerson($this->sales);
        $p->update(['start_date' => $this->day(30)]);
        $this->assertCount(0, $this->sent());

        ChatworkRooms::save([ChatworkRooms::PROJECT_CHANGE => '999']);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response('x', 500)]);
        $p->update(['start_date' => $this->day(31)]);
        app()->terminate();
        $this->assertSame($this->day(31), $p->fresh()->start_date->toDateString());
    }

    /** まとめて取り込む入口からの変更は知らせない。 */
    public function test_bulk_import_does_not_send(): void
    {
        $p = $this->project('P-1');
        $this->actingAsPerson($this->sales);
        $this->app->instance('request', \Illuminate\Http\Request::create('/past-import', 'POST'));
        $p->update(['start_date' => $this->day(30)]);
        $this->assertCount(0, $this->sent());
    }
}
