<?php

namespace Tests\Feature;

use App\Models\Project;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 社員のスタッフ画面の試し見（2026-12-17 小沼さん「案件ちゃんと出てるかな・エントリーボタン押せるかな」）。
 * 社員が開くと自拠点のスタッフと同じ案件が出る。エントリーは押せるが保存しない（エントリー一覧に社員が混ざらない）。
 */
class StaffPortalEmployeeTrialTest extends TestCase
{
    use RefreshDatabase;

    private function person(array $attrs)
    {
        return PersonFactory::new()->create(array_merge(['office' => '大阪', 'must_onboard' => false], $attrs));
    }

    private function project(): Project
    {
        return Project::create([
            'id' => 'P-TRY', 'project_name' => '試し見の案件', 'content_names' => ['水合戦'],
            'start_date' => Carbon::today()->copy()->addDays(10)->toDateString(),
            'office' => '大阪', 'status' => '調整中',
            'is_recruiting' => true, 'staff_published' => true, 'required_count' => 5,
        ]);
    }

    public function test_employee_sees_banner_and_sidebar_link(): void
    {
        $emp = $this->person(['id' => 'E-501', 'role' => 'employee', 'permission' => 'employee']);

        $this->actingAsPerson($emp)->get('/staff-portal')->assertOk()
            ->assertSee('社員の試し見です')->assertSee('大阪の');

        $this->actingAsPerson($emp)->get('/dashboard')->assertOk()
            ->assertSee('スタッフ画面（試し見）');
    }

    public function test_employee_entry_is_not_saved(): void
    {
        $emp = $this->person(['id' => 'E-501', 'role' => 'employee', 'permission' => 'manager']);
        $this->project();

        $this->actingAsPerson($emp)->postJson('/staff-portal/entry', ['project_id' => 'P-TRY'])
            ->assertOk()->assertJson(['ok' => true, 'saved' => false]);
        $this->actingAsPerson($emp)->postJson('/staff-portal/entry-series', ['project_id' => 'P-TRY'])
            ->assertOk()->assertJson(['ok' => true, 'saved' => false]);

        $this->assertSame(0, DB::table('applications')->where('staff_id', 'E-501')->count());
    }

    public function test_staff_entry_is_still_saved_and_no_banner(): void
    {
        $staff = $this->person(['id' => 'S-501', 'role' => 'staff', 'permission' => 'staff']);
        $this->project();

        $this->actingAsPerson($staff)->get('/staff-portal')->assertOk()->assertDontSee('社員の試し見です');

        $this->actingAsPerson($staff)->postJson('/staff-portal/entry', ['project_id' => 'P-TRY'])
            ->assertOk()->assertJson(['ok' => true, 'saved' => true]);

        $this->assertSame(1, DB::table('applications')->where('staff_id', 'S-501')->count());
    }
}
