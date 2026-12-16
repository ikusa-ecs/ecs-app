<?php

namespace Tests\Feature;

use App\Http\Controllers\StaffStatusController;
use App\Models\Application;
use App\Models\Assignment;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 稼働状況（/staff の「稼働状況」タブ・アサインボード）の数字。
 * 2026-12-16：過去のアサイン表を取り込んで件数が増え、/staff がメモリ上限（128MB）で500になった。
 * ＝アサインをモデルで全件読むのをやめ、必要な列だけを軽い行で読むように直した。
 * 読み方を変えても数字（今月の件数・連勤・ご無沙汰・選ばれた率）が変わらないことの見張り。
 */
class StaffStatusLightReadTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_numbers_stay_the_same(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $s = PersonFactory::new()->staff()->create();

        $mk = function (string $d, string $type = '本番', string $status = '確定') use ($s) {
            $p = ProjectFactory::new()->create(['start_date' => $d, 'date_type' => $type]);
            Assignment::create(['project_id' => $p->id, 'staff_id' => $s->id, 'date' => $d, 'role' => 'FC', 'status' => $status]);

            return $p;
        };
        $p1 = $mk('2026-12-01');
        $mk('2026-12-02');
        $mk('2026-12-03');
        $mk('2026-12-10', 'リハ');          // 今月だが本番でない＝今月の件数に入れない
        $mk('2026-12-20');                  // 先の日＝ご無沙汰の計算に入れない
        $mk('2026-11-05', '本番', 'キャンセル'); // キャンセル＝数えない
        $other = ProjectFactory::new()->create(['start_date' => '2026-12-25']);

        Application::create(['project_id' => $p1->id, 'staff_id' => $s->id, 'intent' => '希望']);
        Application::create(['project_id' => $other->id, 'staff_id' => $s->id, 'intent' => '希望']);

        $row = collect(app(StaffStatusController::class)->buildStatus())->firstWhere('id', $s->id);

        $this->assertSame(4, $row['month']);      // 12/1・2・3・20（リハは除く）
        $this->assertSame(3, $row['renkin']);     // 12/1〜3
        $this->assertSame(6, $row['lastDays']);   // 最後は 12/10（今日以前）→ 6日
        $this->assertSame(2, $row['applied']);
        $this->assertSame(1, $row['picked']);
        $this->assertTrue($row['zeroPref']);
    }
}
