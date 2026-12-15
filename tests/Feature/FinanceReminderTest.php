<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\FinanceReminderLog;
use App\Models\ProjectFinance;
use App\Support\ChatworkClient;
use App\Support\FinanceReminderService;
use Illuminate\Support\Facades\Http;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 収支未入力リマインド（/finance-reminder）。
 *
 * ルール（2026-08-06 baba確定）：収支の入力はイベント終了後3営業日以内。
 * 締切を過ぎても未入力の案件を拾い、D（ディレクター）へチャットワークでタスクを付ける。
 *
 * ※ 実際の送信（チャットワークAPI）はここでは呼ばない。「誰を拾うか」を確かめる。
 */
class FinanceReminderTest extends TestCase
{
    use RefreshDatabase;

    private function service(): FinanceReminderService
    {
        return app(FinanceReminderService::class);
    }

    /** 締切を過ぎて未入力の案件だけを拾う（入力済み・開催前・締切前は拾わない）。 */
    public function test_collects_only_overdue_and_unfilled_projects(): void
    {
        $today = Carbon::today();

        // ① 締切を過ぎて未入力 → 拾う
        $overdue = ProjectFactory::new()->create(['start_date' => $today->copy()->subDays(14)->format('Y-m-d')]);
        // ② 締切を過ぎているが入力済み → 拾わない
        $filled = ProjectFactory::new()->create(['start_date' => $today->copy()->subDays(14)->format('Y-m-d')]);
        ProjectFinance::create(['project_id' => $filled->id, 'revenue' => 100000, 'items' => []]);
        // ③ まだ開催前 → 拾わない
        ProjectFactory::new()->create(['start_date' => $today->copy()->addDays(3)->format('Y-m-d')]);
        // ④ 昨日開催＝締切前 → 拾わない
        ProjectFactory::new()->create(['start_date' => $today->copy()->subDay()->format('Y-m-d')]);
        // ⑤ 下書き → 拾わない
        ProjectFactory::new()->draft()->create(['start_date' => $today->copy()->subDays(14)->format('Y-m-d')]);
        // ⑥ 古すぎる（60日より前） → 拾わない
        ProjectFactory::new()->create(['start_date' => $today->copy()->subDays(120)->format('Y-m-d')]);

        $ids = collect($this->service()->collectCases())->pluck('id')->all();

        $this->assertSame([$overdue->id], $ids);
    }

    /** 経費だけ入っていても「入力済み」として扱う（売上ゼロの案件で催促し続けないため）。 */
    public function test_cost_only_counts_as_filled(): void
    {
        $project = ProjectFactory::new()->create(['start_date' => Carbon::today()->subDays(10)->format('Y-m-d')]);
        ProjectFinance::create([
            'project_id' => $project->id,
            'revenue' => null,
            'items' => ['staff_real' => ['qty' => 2]],
        ]);

        $this->assertSame([], collect($this->service()->collectCases())->pluck('id')->all());
    }

    /** 一度送った案件は「送信済み」になり、次からは送る対象に入らない。 */
    public function test_already_sent_projects_are_marked(): void
    {
        $project = ProjectFactory::new()->create(['start_date' => Carbon::today()->subDays(10)->format('Y-m-d')]);
        FinanceReminderLog::create(['dedup_key' => $project->id, 'project_id' => $project->id]);

        $cases = $this->service()->collectCases();

        $this->assertCount(1, $cases, '表には残す（状態が分かるように）');
        $this->assertTrue($cases[0]['alreadySent']);

        // 件数確認（dry）では、送信対象は0件になる。
        $result = $this->service()->run('dry');
        $this->assertSame(0, $result['hit']);
        $this->assertSame(1, $result['skipSent']);
    }

    /** DとクライアントがECSのデータから拾える（タスクを付ける相手が分かる）。 */
    public function test_case_includes_director_and_sales(): void
    {
        $date = Carbon::today()->subDays(10)->format('Y-m-d');
        $director = PersonFactory::new()->create(['name' => '田中 健一']);
        $project = ProjectFactory::new()->create([
            'start_date' => $date, 'client' => 'テスト商事', 'sales_owners' => ['営業 太郎'],
        ]);
        Assignment::create([
            'project_id' => $project->id, 'staff_id' => $director->id,
            'date' => $date, 'role' => 'D', 'status' => '確定',
        ]);

        $case = $this->service()->collectCases()[0];

        $this->assertSame('田中 健一', $case['director']);
        $this->assertSame('営業 太郎', $case['sales']);
        $this->assertSame('テスト商事', $case['client']);
        $this->assertGreaterThan(0, $case['daysLate']);
    }

    /** 画面が開ける（社員以上）。スタッフは入れない。 */
    public function test_screen_opens_for_employee_only(): void
    {
        $employee = PersonFactory::new()->create();
        $staff = PersonFactory::new()->staff()->create();

        $this->actingAsPerson($employee)->get('/finance-reminder')->assertOk();
        $this->actingAsPerson($staff)->get('/finance-reminder')->assertRedirect('/staff-portal');
    }

    // ── 写真フォルダの掲載の印（2026-12-15 小沼さん） ──

    private array $photoFolders = [];

    /** フォルダを作った人（Google連携あり）と、案件フォルダのある案件。$photoNames＝フォルダの中のフォルダ名。 */
    private function photoProject(array $photoNames, array $over = []): \App\Models\Project
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        $maker = PersonFactory::new()->create();
        \App\Models\GoogleCalendarLink::create(['person_id' => $maker->id, 'refresh_token' => 'RT', 'scopes' => 'openid']);
        // フォルダごとに中身を変えられるように、フォルダIDで答えを分ける
        $folderId = 'FOLDER'.uniqid();
        $this->photoFolders[$folderId] = $photoNames;
        Http::fake(function (\Illuminate\Http\Client\Request $r) {
            if (str_contains($r->url(), 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            foreach ($this->photoFolders as $id => $names) {
                if (str_contains(urldecode($r->url()), "'".$id."'")) {
                    return Http::response(['files' => array_map(fn ($n) => ['name' => $n], $names)]);
                }
            }

            return Http::response(['files' => []]);
        });

        return ProjectFactory::new()->create($over + [
            'start_date' => Carbon::today()->subDays(10)->format('Y-m-d'),
            'drive_folder_id' => $folderId, 'drive_folder_by' => $maker->id,
        ]);
    }

    /** 送った中身を覚えるだけのチャットワーク（本当には送らない）。 */
    private function fakeChatwork(): ChatworkClient
    {
        return new class('tok') extends ChatworkClient
        {
            public array $messages = [];

            public array $tasks = [];

            public function roomMembers(string $room): array
            {
                return [];
            }

            public function postMessage(string $room, string $body): void
            {
                $this->messages[] = $body;
            }

            public function postTask(string $room, string $body, string $toIds, int $limitUnixSec): array
            {
                $this->tasks[] = [$toIds, $body];

                return [];
            }
        };
    }

    /** 収支が未入力で、写真フォルダに印が無い → 収支の知らせに「写真の印も」が付く。 */
    public function test_unfilled_and_no_photo_mark_adds_photo_line(): void
    {
        $p = $this->photoProject(['写真', '資料']);

        $case = $this->service()->collectCases()[0];

        $this->assertSame($p->id, $case['id']);
        $this->assertSame('finance', $case['kind']);
        $this->assertTrue($case['needPhoto']);
    }

    /** 印（_O・_N・_F）が付いていれば写真は言わない。案件フォルダが無い案件も言わない（見られないため）。 */
    public function test_photo_mark_present_or_no_folder_is_not_asked(): void
    {
        foreach (['写真_O', '写真_N', '写真_F'] as $name) {
            $p = $this->photoProject([$name]);
            $case = collect($this->service()->collectCases())->firstWhere('id', $p->id);
            $this->assertFalse($case['needPhoto'], $name);
            $p->delete();
        }
        // 「写真_Final」は印ではない
        $p = $this->photoProject(['写真_Final']);
        $this->assertTrue(collect($this->service()->collectCases())->firstWhere('id', $p->id)['needPhoto']);
        $p->delete();

        $noFolder = ProjectFactory::new()->create(['start_date' => Carbon::today()->subDays(10)->format('Y-m-d')]);
        $this->assertFalse(collect($this->service()->collectCases())->firstWhere('id', $noFolder->id)['needPhoto']);
    }

    /** 収支は入っていて写真の印だけ無い → 写真だけの案件として拾う。印があれば拾わない。 */
    public function test_filled_finance_without_photo_mark_becomes_photo_only_case(): void
    {
        $p = $this->photoProject(['写真']);
        ProjectFinance::create(['project_id' => $p->id, 'revenue' => 100000, 'items' => ['staff_real' => ['qty' => 2]]]);

        $case = $this->service()->collectCases()[0];
        $this->assertSame('photo', $case['kind']);
        $this->assertSame('photo:'.$p->id, $case['key']);

        $p2 = $this->photoProject(['写真_O']);
        ProjectFinance::create(['project_id' => $p2->id, 'revenue' => 100000, 'items' => ['staff_real' => ['qty' => 2]]]);
        $this->assertNull(collect($this->service()->collectCases())->firstWhere('id', $p2->id));
    }

    /** 本番送信：Dへ写真だけのタスクを出し、記録を残して二度送らない。収支の知らせに写真を入れたときも写真のキーを残す。 */
    public function test_live_send_tasks_and_records_photo_once(): void
    {
        config(['services.chatwork.token' => 'tok', 'services.chatwork.room' => '999']);
        $d = PersonFactory::new()->create(['name' => '写真 D子', 'chatwork_id' => '555']);
        $photoOnly = $this->photoProject(['写真']);
        ProjectFinance::create(['project_id' => $photoOnly->id, 'revenue' => 100000, 'items' => ['staff_real' => ['qty' => 2]]]);
        $both = ProjectFactory::new()->create([
            'start_date' => Carbon::today()->subDays(10)->format('Y-m-d'),
            'drive_folder_id' => 'FOLDER7654321', 'drive_folder_by' => $photoOnly->drive_folder_by,
        ]);
        foreach ([$photoOnly, $both] as $p) {
            Assignment::create(['project_id' => $p->id, 'staff_id' => $d->id, 'date' => $p->start_date, 'role' => 'D', 'status' => '確定']);
        }

        $cw = $this->fakeChatwork();
        (new FinanceReminderService($cw))->run('live');

        $this->assertCount(2, $cw->tasks, '収支のタスク1つ＋写真だけのタスク1つ');
        $this->assertSame('555', $cw->tasks[0][0]);
        $this->assertStringContainsString('写真フォルダに掲載の印（O＝掲載OK／N＝NG／F＝顔NG）を付けてください', $cw->tasks[0][1]);
        $this->assertStringContainsString('【写真フォルダに掲載の印をお願いします', $cw->tasks[1][1]);
        $this->assertTrue(FinanceReminderLog::where('dedup_key', 'photo:'.$photoOnly->id)->exists());
        $this->assertTrue(FinanceReminderLog::where('dedup_key', 'photo:'.$both->id)->exists());

        // 2回目は何も送らない（収支をあとから入れても、写真をもう一度は言わない）
        ProjectFinance::create(['project_id' => $both->id, 'revenue' => 1, 'items' => ['staff_real' => ['qty' => 1]]]);
        $cw2 = $this->fakeChatwork();
        $r = (new FinanceReminderService($cw2))->run('live');
        $this->assertSame(0, $r['hit']);
        $this->assertSame([], $cw2->tasks);
    }

    /** 件数確認（dry）は実際には送らない＝送信済み記録も増えない。 */
    public function test_dry_run_does_not_send_or_log(): void
    {
        $employee = PersonFactory::new()->create();
        ProjectFactory::new()->create(['start_date' => Carbon::today()->subDays(10)->format('Y-m-d')]);

        $this->actingAsPerson($employee)->post('/finance-reminder/send', ['mode' => 'dry'])
            ->assertRedirect('/finance-reminder');

        $this->assertSame(0, FinanceReminderLog::count());
    }
}
