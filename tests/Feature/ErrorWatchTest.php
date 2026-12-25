<?php

namespace Tests\Feature;

use App\Models\ErrorReport;
use App\Models\Project;
use App\Support\ChatworkRooms;
use App\Support\ErrorWatch;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * エラーの見張り・🐞おかしいボタン（2026-12-14 小沼さん）。正本＝App\Support\ErrorWatch。
 * 入口4つ（画面のエラー・500・保存を断られた・🐞）が記録されてチャットワークに届くこと、
 * 同じものはまとめて30分に1回だけ知らせること、ふつうのこと（404・ログインの打ち間違い）は知らせないことを見張る。
 */
class ErrorWatchTest extends TestCase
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

    public function test_screen_error_is_recorded_and_notified_once_per_30_minutes(): void
    {
        $u = PersonFactory::new()->create(['name' => '見張 太郎']);
        $body = ['message' => 'TypeError: x is null', 'source' => 'http://localhost/projects', 'line' => 10, 'col' => 3, 'url' => 'http://localhost/projects'];

        $this->actingAsPerson($u)->postJson('/client-error', $body)->assertOk();
        $this->postJson('/client-error', $body)->assertOk();

        $this->assertSame(1, ErrorReport::count());
        $row = ErrorReport::first();
        $this->assertSame('js', $row->kind);
        $this->assertSame(2, $row->count);
        $this->assertCount(1, $this->sent(), '同じものは30分に1回だけ');
        $this->assertStringContainsString('見張 太郎', $this->sent()[0]['body']);
        $this->assertStringContainsString('画面のプログラムが止まった', $this->sent()[0]['body']);

        // 30分たてば、もう一度知らせる
        $this->travel(31)->minutes();
        $this->postJson('/client-error', $body)->assertOk();
        $this->assertCount(2, $this->sent());
    }

    public function test_error_watch_room_is_used_when_set(): void
    {
        ChatworkRooms::save([ChatworkRooms::ERROR_WATCH => '555', ChatworkRooms::BUG_REPORT => '777']);
        $u = PersonFactory::new()->create();
        $this->actingAsPerson($u)->postJson('/client-error', ['message' => 'boom', 'url' => 'http://localhost/a'])->assertOk();
        $this->postJson('/bug-report', ['text' => '確定しても戻る', 'url' => 'http://localhost/project-form?project=P-1'])->assertOk();

        $urls = array_map(fn ($r) => $r->url(), $this->sent());
        $this->assertStringContainsString('/rooms/555/', $urls[0]);
        $this->assertStringContainsString('/rooms/777/', $urls[1]);
    }

    public function test_bug_report_is_always_sent_separately(): void
    {
        $u = PersonFactory::new()->create(['name' => '報告 花子']);
        $this->actingAsPerson($u)->postJson('/bug-report', ['text' => '表が空です', 'url' => 'http://localhost/assign-sheet', 'recent' => 'TypeError: a'])->assertOk();
        $this->postJson('/bug-report', ['text' => '表が空です', 'url' => 'http://localhost/assign-sheet'])->assertOk();

        $this->assertSame(2, ErrorReport::where('kind', 'report')->count());
        $this->assertCount(2, $this->sent());
        $this->assertStringContainsString('表が空です', $this->sent()[0]['body']);
        $this->assertStringContainsString('TypeError: a', $this->sent()[0]['body']);

        // ひとこと無しは送れない
        $this->postJson('/bug-report', ['text' => ''])->assertStatus(422);
    }

    public function test_rejected_save_is_recorded_with_which_fields_arrived(): void
    {
        $u = PersonFactory::new()->create();
        Project::create(['id' => 'P-W-1', 'project_name' => '水合戦', 'start_date' => '2027-01-18', 'required_count' => 5]);

        // 開催日・人数が届かなかった（12/14 の不具合と同じ形）
        $this->actingAsPerson($u)->from('/project-form?project=P-W-1')->post('/project-form', [
            'project_id' => 'P-W-1', 'content_names' => '水合戦', 'intent' => 'publish',
        ])->assertRedirect();

        $row = ErrorReport::where('kind', 'rejected')->first();
        $this->assertNotNull($row, '保存を断られたら記録される');
        $this->assertStringContainsString('開催日を入力するか', $row->message);
        $this->assertStringContainsString('入力ありの欄', $row->detail);
        $this->assertStringContainsString('project-form', (string) $row->url);
        $this->assertCount(1, $this->sent());
    }

    /**
     * アカウント発行の「同じ名前の人がもう名簿にいる」（duplicate_name）は、わざと止めて確かめてもらうもの。
     * 一覧には残すが、チャットワークには送らない（2026-12-21 小沼さん）。ほかの欄がまざって断られたら今までどおり送る。
     */
    public function test_duplicate_name_is_listed_but_not_sent_to_chatwork(): void
    {
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        PersonFactory::new()->create([
            'id' => 'S-200', 'name' => '重複 太郎', 'role' => 'staff', 'permission' => 'staff', 'office' => '大阪',
        ]);

        $this->actingAsPerson($admin)->from('/account-new')->post('/account-new', [
            'role' => 'staff', 'name' => '重複太郎', 'email' => 'dup@example.com', 'office' => '東京', 'permission' => 'staff',
        ])->assertSessionHasErrors(['duplicate_name']);

        $row = ErrorReport::where('kind', 'rejected')->first();
        $this->assertNotNull($row, '一覧には残る');
        $this->assertStringContainsString('すでに大阪のスタッフとして名簿にいます', $row->message);
        $this->assertNull($row->notified_at);
        $this->assertCount(0, $this->sent(), 'チャットワークには送らない');

        // 決め：止めるのが正しい動きの欄だけ。ほかの欄がまざれば送る。
        $this->assertTrue(\App\Http\Middleware\RecordRejectedSaves::onlyQuiet(['duplicate_name']));
        $this->assertFalse(\App\Http\Middleware\RecordRejectedSaves::onlyQuiet(['duplicate_name', 'email']));
        $this->assertFalse(\App\Http\Middleware\RecordRejectedSaves::onlyQuiet([]));
    }

    public function test_login_typo_is_not_reported(): void
    {
        $this->from('/')->post('/login', ['email' => 'nobody@example.com', 'password' => 'x']);
        $this->assertSame(0, ErrorReport::count());
        $this->assertCount(0, $this->sent());
    }

    public function test_server_error_is_reported_but_404_is_not(): void
    {
        Route::middleware('web')->get('/__boom', fn () => throw new \RuntimeException('こわれた'));
        $u = PersonFactory::new()->create();

        $this->actingAsPerson($u)->get('/__boom')->assertStatus(500);
        $this->get('/no-such-page-xyz')->assertNotFound();

        $this->assertSame(1, ErrorReport::count());
        $row = ErrorReport::first();
        $this->assertSame('server', $row->kind);
        $this->assertSame('こわれた', $row->message);
        $this->assertCount(1, $this->sent());
    }

    public function test_watch_never_breaks_the_page_when_chatwork_fails(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.chatwork.com/*' => Http::response('ng', 500)]);
        $u = PersonFactory::new()->create();
        $this->actingAsPerson($u)->postJson('/client-error', ['message' => 'boom'])->assertOk();
        $this->assertSame(1, ErrorReport::count());
        $this->assertNull(ErrorReport::first()->notified_at, '送れなかったら次の機会にまた送る');
    }

    public function test_list_page_and_resolve(): void
    {
        $u = PersonFactory::new()->create();
        $row = ErrorWatch::record('js', 'TypeError: y', null, 'javascript:alert(1)');

        $page = $this->actingAsPerson($u)->get('/error-reports');
        $page->assertOk()->assertSee('TypeError: y');
        $page->assertDontSee('href="javascript:alert(1)"', false);

        $this->post('/error-reports/'.$row->id.'/resolve')->assertRedirect();
        $this->assertNotNull($row->fresh()->resolved_at);
        $this->get('/error-reports')->assertDontSee('TypeError: y');
    }

    /** Claude（朝チェック）が読む形＝JSON（2026-12-16）。解決ずみは出ない。 */
    public function test_list_as_json_for_claude(): void
    {
        $u = PersonFactory::new()->create();
        ErrorWatch::record('js', 'TypeError: z', str_repeat('あ', 800), 'http://localhost/a');
        $done = ErrorWatch::record('js', 'TypeError: old', null, 'http://localhost/b');
        $done->forceFill(['resolved_at' => now()])->save();

        $res = $this->actingAsPerson($u)->getJson('/error-reports')->assertOk();
        $res->assertJsonPath('rows.0.message', 'TypeError: z');
        $res->assertJsonPath('rows.0.label', '画面のプログラムが止まった');
        $res->assertJsonCount(1, 'rows');
        $this->assertSame(500, mb_strlen($res->json('rows.0.detail')));
    }

    public function test_layout_has_the_bug_button_and_watcher(): void
    {
        $u = PersonFactory::new()->create();
        $html = $this->actingAsPerson($u)->get('/projects')->assertOk()->getContent();
        // 右上に1つだけ＝左メニューに置くと、マイメニューを使ったとき隠れる（2026-12-25 🐞#27）
        $this->assertSame(1, substr_count($html, 'id="ecsBugBtn"'));
        $this->assertGreaterThan(strpos($html, 'class="topbar"'), strpos($html, 'id="ecsBugBtn"'));
        $this->assertStringContainsString("'/client-error'", $html);
    }
}
