<?php

namespace Tests\Feature;

use App\Models\CountDeadlineReminderLog;
use App\Models\Project;
use App\Support\AutoReminders;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 自動送信のスイッチ（2026-12-09 小沼さん）。
 * 入れた瞬間、2週間前を過ぎてたまっている人数確定の案件は「送ったことに」する＝最初の朝に一気に飛ばない。
 * ちょうど14日前の案件は残す（その朝に送る）。
 */
class AutoRemindersTest extends TestCase
{
    use RefreshDatabase;

    private function project(string $id, int $days): void
    {
        Project::create([
            'id' => $id, 'project_name' => '案件'.$id, 'client' => '会社'.$id,
            'start_date' => Carbon::today()->addDays($days)->toDateString(),
            'office' => '東京', 'status' => '確定',
        ]);
    }

    public function test_入れたときだけ古い分を送ったことにする(): void
    {
        $this->project('P-OLD', 5);
        $this->project('P-NEW', 14);

        $this->assertFalse(AutoReminders::on());   // 既定＝切
        $this->assertSame(1, AutoReminders::set(true));
        $this->assertTrue(AutoReminders::on());

        $logged = CountDeadlineReminderLog::pluck('project_id')->all();
        $this->assertSame(['P-OLD'], $logged);   // ちょうど14日前は残す

        // もう一度入れても（入→入）何もしない。
        $this->assertSame(0, AutoReminders::set(true));
        AutoReminders::set(false);
        $this->assertFalse(AutoReminders::on());
    }

    /** 土日祝はお休み（2026-12-09 小沼さん）：自動では送らない／金曜・祝日の前の日に前倒しで送る。 */
    public function test_土日祝は送らず前の開いている日に前倒し(): void
    {
        AutoReminders::set(true);

        Carbon::setTestNow('2026-12-12 10:00');   // 土曜
        $this->assertFalse(AutoReminders::shouldRunToday());
        Carbon::setTestNow('2027-01-11 10:00');   // 成人の日（月曜の祝日）
        $this->assertFalse(AutoReminders::shouldRunToday());

        // 金曜 12/11：土日（12/12・13）に2週間前を迎える 12/26・12/27 の案件も、この日に送る。28日は月曜に。
        Carbon::setTestNow('2026-12-11 10:00');
        $this->assertTrue(AutoReminders::shouldRunToday());
        $this->project('P-FRI', 14);   // 12/25
        $this->project('P-SAT', 15);   // 12/26
        $this->project('P-SUN', 16);   // 12/27
        $this->project('P-MON', 17);   // 12/28
        $ids = array_column((new \App\Support\CountDeadlineReminderService)->collectCases(), 'id');
        $this->assertEqualsCanonicalizing(['P-FRI', 'P-SAT', 'P-SUN'], $ids);

        // 祝日の前の日（1/8 金 → 次に開くのは 1/12 火）。
        $this->assertSame('2027-01-12', \App\Support\WorkDays::next(Carbon::parse('2027-01-08'))->toDateString());
        Carbon::setTestNow();
    }
}
