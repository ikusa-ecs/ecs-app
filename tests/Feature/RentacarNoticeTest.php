<?php

namespace Tests\Feature;

use App\Models\Project;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 移動・車両がレンタカーになったら、Dへチャットワークでタスク（2026-12-18 小沼さん）。正本＝App\Support\RentacarNotice。
 */
class RentacarNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.chatwork.token' => 'dummy', 'services.chatwork.room' => '111']);
        Http::fake(['api.chatwork.com/*' => Http::response(['task_ids' => [1], 'message_id' => '1'], 200)]);
    }

    private function future(): string
    {
        return Carbon::today()->addDays(20)->format('Y-m-d');
    }

    private function tasks(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), '/tasks'))->values()->all();
    }

    public function test_レンタカーにしたらDにタスクが付く_二度は送らない(): void
    {
        $d = PersonFactory::new()->create(['role' => 'employee', 'name' => '松永 佳子', 'chatwork_id' => '9999']);
        $p = ProjectFactory::new()->create(['start_date' => $this->future(), 'director_id' => $d->id, 'transport' => 'IKUSAカー']);
        $this->assertCount(0, $this->tasks());

        $p->update(['transport' => 'レンタカー']);
        $tasks = $this->tasks();
        $this->assertCount(1, $tasks);
        [$req] = $tasks[0];
        $this->assertStringContainsString('/rooms/111/tasks', $req->url());
        $this->assertSame('9999', $req['to_ids']);
        $this->assertStringContainsString('レンタカーの手配', $req['body']);
        $this->assertStringContainsString('松永 佳子さん', $req['body']);

        // ほかの欄を直しても、移動を変えても二度は送らない
        $p->update(['transport' => '電車+レンタカー']);
        $p->update(['project_name' => '名前だけ変える']);
        $this->assertCount(1, $this->tasks());
    }

    public function test_D未定なら送らず_Dが決まったら送る(): void
    {
        $p = ProjectFactory::new()->create(['start_date' => $this->future(), 'director_id' => null, 'transport' => 'レンタカー']);
        $this->assertCount(0, $this->tasks());

        $d = PersonFactory::new()->create(['role' => 'employee', 'chatwork_id' => '8888']);
        $p->update(['director_id' => $d->id]);
        $this->assertCount(1, $this->tasks());
        $this->assertSame('8888', $this->tasks()[0][0]['to_ids']);
    }

    public function test_送らないとき(): void
    {
        $d = PersonFactory::new()->create(['role' => 'employee', 'chatwork_id' => '7777']);
        // レンタカーでない
        ProjectFactory::new()->create(['start_date' => $this->future(), 'director_id' => $d->id, 'transport' => 'IKUSAカー']);
        // 開催日が過ぎた
        ProjectFactory::new()->create(['start_date' => Carbon::yesterday()->format('Y-m-d'), 'director_id' => $d->id, 'transport' => 'レンタカー']);
        // キャンセル
        ProjectFactory::new()->create(['start_date' => $this->future(), 'director_id' => $d->id, 'transport' => 'レンタカー', 'is_cancelled' => true]);
        $this->assertCount(0, $this->tasks());
    }

    public function test_チャットワークIDが無いDはタスクなしで知らせだけ(): void
    {
        $d = PersonFactory::new()->create(['role' => 'employee', 'name' => '名無 太郎', 'chatwork_id' => null]);
        Http::fake([
            'api.chatwork.com/v2/rooms/111/members' => Http::response([], 200),
            'api.chatwork.com/*' => Http::response(['message_id' => '1'], 200),
        ]);
        ProjectFactory::new()->create(['start_date' => $this->future(), 'director_id' => $d->id, 'transport' => 'レンタカー']);

        $this->assertCount(0, $this->tasks());
        $msgs = Http::recorded(fn (Request $r) => str_contains($r->url(), '/messages'))->values()->all();
        $this->assertCount(1, $msgs);
        $this->assertStringContainsString('タスクは付けられませんでした', $msgs[0][0]['body']);
    }
}
