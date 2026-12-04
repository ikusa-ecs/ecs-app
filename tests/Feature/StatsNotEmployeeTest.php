<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Person;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 「社員ではない」印（2026-12-04 小沼さん）。
 * ⚠ 社員側のIDを持っていても、集計ではスタッフ側に数える：社員別の表・部署の人数と合計から外れ、
 *   出勤は内訳の「スタッフ」へ（のべ出勤数は変わらない）・Dは外部Dに出る。
 */
class StatsNotEmployeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_not_employee_counts_on_staff_side(): void
    {
        $admin = PersonFactory::new()->create([
            'name' => '集計担当', 'permission' => 'admin', 'office' => '東京', 'must_onboard' => false, 'role' => 'employee',
        ]);
        $real = PersonFactory::new()->create(['name' => '本当の社員', 'role' => 'employee', 'office' => '東京', 'department' => 'セールス']);
        $fake = PersonFactory::new()->create(['name' => '委託の人', 'role' => 'employee', 'office' => '東京', 'department' => 'セールス', 'not_employee' => true]);

        $p = ProjectFactory::new()->create(['start_date' => Carbon::today()->startOfMonth()->toDateString(), 'status' => '未着手', 'office' => '東京']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $real->id, 'role' => 'FC', 'status' => '確定', 'date' => $p->start_date]);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $fake->id, 'role' => 'FC', 'status' => '確定', 'date' => $p->start_date]);

        $data = $this->actingAsPerson($admin)->get('/stats?office=東京')->assertOk()->original->getData();

        $this->assertSame(2, $data['totalAttendance'], 'のべ出勤数は変わらない');
        $this->assertSame(1, $data['attendanceEmployee']);
        $this->assertSame(1, $data['attendanceStaff']);

        $sales = collect($data['byDept'])->firstWhere('dept', 'セールス');
        $this->assertSame(1, $sales['count'], '委託の人の出勤がセールスに入っています。');
        $this->assertSame(1, $sales['headcount'], '委託の人がセールスの人数に入っています。');

        $this->assertSame('スタッフ', $data['members']->firstWhere('name', '委託の人')['kind']);
        $this->assertSame('社員', $data['members']->firstWhere('name', '本当の社員')['kind']);
    }

    public function test_only_manager_can_switch(): void
    {
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'role' => 'employee', 'must_onboard' => false]);
        $target = PersonFactory::new()->create(['role' => 'employee']);

        $this->actingAsPerson($admin)->post("/employees/{$target->id}/profile", ['not_employee' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertTrue(Person::find($target->id)->not_employee);
    }
}
