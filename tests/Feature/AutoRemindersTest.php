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
}
