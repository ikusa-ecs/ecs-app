<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * スタッフを社員に切り替える（2026-12-17 小沼さん「内定者が社員になるとき」）。
 * ID は S- のまま・Administrator だけ・編集履歴に残る。
 */
class AdminStaffToEmployeeTest extends TestCase
{
    use RefreshDatabase;

    private function person(array $attrs)
    {
        return PersonFactory::new()->create(array_merge(['office' => '東京', 'must_onboard' => false], $attrs));
    }

    private function admin()
    {
        return $this->person(['id' => 'E-001', 'role' => 'employee', 'permission' => 'admin']);
    }

    public function test_admin_can_switch_staff_to_employee_keeping_id(): void
    {
        $me = $this->admin();
        $this->person(['id' => 'S-050', 'name' => '内定 花子', 'role' => 'staff', 'permission' => 'staff', 'email' => 'old@example.com']);

        $this->actingAsPerson($me)->get('/admin-console')->assertOk()->assertSee('S-050 内定花子');

        $this->actingAsPerson($me)->post('/admin-console/staff-to-employee', [
            'id' => 'S-050', 'permission' => 'employee', 'department' => 'イベプラ',
            'hire_date' => '2027-04-01', 'email' => 'hanako@example.com',
        ])->assertRedirect()->assertSessionHas('admin_status');

        $p = DB::table('people')->where('id', 'S-050')->first();
        $this->assertSame('employee', $p->role);
        $this->assertSame('employee', $p->permission);
        $this->assertSame('イベプラ', $p->department);
        $this->assertSame('hanako@example.com', $p->email);
        $this->assertStringStartsWith('2027-04-01', (string) $p->hire_date);
        $this->assertSame(1, DB::table('people')->where('name', '内定花子')->count());   // 2人にならない
    }

    public function test_email_left_empty_keeps_current(): void
    {
        $me = $this->admin();
        $this->person(['id' => 'S-051', 'role' => 'staff', 'permission' => 'staff', 'email' => 'keep@example.com']);

        $this->actingAsPerson($me)->post('/admin-console/staff-to-employee', ['id' => 'S-051', 'permission' => 'manager'])
            ->assertSessionHas('admin_status');

        $p = DB::table('people')->where('id', 'S-051')->first();
        $this->assertSame('keep@example.com', $p->email);
        $this->assertSame('manager', $p->permission);
    }

    public function test_manager_cannot_switch(): void
    {
        $mgr = $this->person(['id' => 'E-002', 'role' => 'employee', 'permission' => 'manager']);
        $this->person(['id' => 'S-052', 'role' => 'staff', 'permission' => 'staff']);

        $this->actingAsPerson($mgr)->post('/admin-console/staff-to-employee', ['id' => 'S-052', 'permission' => 'employee']);

        $this->assertSame('staff', DB::table('people')->where('id', 'S-052')->value('role'));
    }

    public function test_employee_is_not_a_target(): void
    {
        $me = $this->admin();
        $this->person(['id' => 'E-010', 'role' => 'employee', 'permission' => 'manager']);

        $this->actingAsPerson($me)->post('/admin-console/staff-to-employee', ['id' => 'E-010', 'permission' => 'employee'])
            ->assertSessionHas('admin_error');

        $this->assertSame('manager', DB::table('people')->where('id', 'E-010')->value('permission'));
    }

    public function test_email_used_by_someone_else_is_rejected(): void
    {
        $me = $this->admin();
        $this->person(['id' => 'E-011', 'role' => 'employee', 'permission' => 'employee', 'email' => 'taken@example.com']);
        $this->person(['id' => 'S-053', 'role' => 'staff', 'permission' => 'staff']);

        $this->actingAsPerson($me)->post('/admin-console/staff-to-employee', [
            'id' => 'S-053', 'permission' => 'employee', 'email' => 'taken@example.com',
        ])->assertSessionHasErrors('email');

        $this->assertSame('staff', DB::table('people')->where('id', 'S-053')->value('role'));
    }
}
