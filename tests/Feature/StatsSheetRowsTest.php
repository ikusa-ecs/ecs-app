<?php

namespace Tests\Feature;

use App\Models\Assignment;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * スプシ「2026イベント出陣数予測＆実数」に貼る15行（2026-12-04 小沼さん）。
 * ⚠ 並びはスプシと同じ15行／のべスタッフ数＝セールス・イベプラ・その他社員・アクティブ・準アクティブの合計。
 */
class StatsSheetRowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_rows_follow_sheet_order_and_sum(): void
    {
        $admin = PersonFactory::new()->create([
            'name' => '集計担当', 'permission' => 'admin', 'office' => '東京', 'must_onboard' => false, 'role' => 'employee', 'department' => 'イベプラ',
        ]);
        $staff = PersonFactory::new()->create(['name' => 'スタッフ', 'role' => 'staff', 'office' => '東京']);
        $creative = PersonFactory::new()->create(['name' => 'デザイナー', 'role' => 'employee', 'office' => '東京', 'department' => 'クリエイティブ']);

        $p = ProjectFactory::new()->create(['start_date' => Carbon::today()->startOfMonth()->toDateString(), 'status' => '未着手', 'office' => '東京']);
        foreach ([$admin, $staff, $creative] as $who) {
            Assignment::create(['project_id' => $p->id, 'staff_id' => $who->id, 'role' => 'FC', 'status' => '確定', 'date' => $p->start_date]);
        }

        $res = $this->actingAsPerson($admin)->get('/stats?office=東京')->assertOk()->assertSee('スプシ貼り付け用');
        $rows = array_column($res->original->getData()['sheetRows'], 1, 0);

        $this->assertCount(15, $rows);
        $this->assertSame('今期イベント数実績', array_key_first($rows));
        $this->assertSame(1, $rows['今期イベント数実績']);
        $this->assertSame(1, $rows['イベプラのべ イベント数']);
        $this->assertSame(1, $rows['その他社員のべ イベント数'], 'クリエイティブは「その他社員」に入れる');
        $this->assertSame(
            $rows['セールスのべ イベント数'] + $rows['イベプラのべ イベント数'] + $rows['その他社員のべ イベント数']
                + $rows['アクティブスタッフのべ イベント数'] + $rows['準アクティブスタッフのべ イベント数'],
            $rows['イベントのべスタッフ数']
        );
        $this->assertSame(3, $rows['イベントのべスタッフ数']);
    }

    /** 人数＝社員別の表の「○名」と同じ。退職した人は出勤があっても数えない（出勤はのべに入る・2026-12-04 小沼さん）。 */
    public function test_retired_worker_not_in_headcount(): void
    {
        $admin = PersonFactory::new()->create([
            'name' => '集計担当', 'permission' => 'admin', 'office' => '東京', 'must_onboard' => false, 'role' => 'employee', 'department' => 'イベプラ',
        ]);
        $sales = PersonFactory::new()->create(['name' => '在籍', 'role' => 'employee', 'office' => '東京', 'department' => 'セールス']);
        $gone = PersonFactory::new()->create(['name' => '退職した人', 'role' => 'employee', 'office' => '東京', 'department' => 'セールス', 'active' => false]);

        $p = ProjectFactory::new()->create(['start_date' => Carbon::today()->startOfMonth()->toDateString(), 'status' => '未着手', 'office' => '東京']);
        foreach ([$sales, $gone] as $who) {
            Assignment::create(['project_id' => $p->id, 'staff_id' => $who->id, 'role' => 'FC', 'status' => '確定', 'date' => $p->start_date]);
        }

        $rows = array_column($this->actingAsPerson($admin)->get('/stats?office=東京')->assertOk()->original->getData()['sheetRows'], 1, 0);

        $this->assertSame(1, $rows['セールス人数']);
        $this->assertSame(2, $rows['セールスのべ イベント数']);
    }

    /** 東京の数＝東京の人だけ。他拠点から来た社員・スタッフは入れない（2026-12-04 小沼さん）。 */
    public function test_helpers_from_other_offices_are_left_out(): void
    {
        $admin = PersonFactory::new()->create([
            'name' => '集計担当', 'permission' => 'admin', 'office' => '東京', 'must_onboard' => false, 'role' => 'employee', 'department' => 'イベプラ',
        ]);
        $staff = PersonFactory::new()->create(['name' => '東京のスタッフ', 'role' => 'staff', 'office' => '東京']);
        $nStaff = PersonFactory::new()->create(['name' => '名古屋のスタッフ', 'role' => 'staff', 'office' => '名古屋']);
        $nEmp = PersonFactory::new()->create(['name' => '名古屋の社員', 'role' => 'employee', 'office' => '名古屋', 'department' => 'イベプラ']);

        $p = ProjectFactory::new()->create(['start_date' => Carbon::today()->startOfMonth()->toDateString(), 'status' => '未着手', 'office' => '東京']);
        foreach ([$admin, $staff, $nStaff, $nEmp] as $who) {
            Assignment::create(['project_id' => $p->id, 'staff_id' => $who->id, 'role' => 'FC', 'status' => '確定', 'date' => $p->start_date]);
        }

        $data = $this->actingAsPerson($admin)->get('/stats?office=東京')->assertOk()->original->getData();
        $rows = array_column($data['sheetRows'], 1, 0);

        $this->assertSame(4, $data['totalAttendance'], 'のべ出勤数（東京の案件に出た全員）は変わらない');
        $this->assertSame(2, $rows['イベントのべスタッフ数'], '他拠点から来た人が東京の数に入っています。');
        $this->assertSame(1, $rows['準アクティブスタッフのべ イベント数']);
    }
}
