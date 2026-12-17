<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Support\TrialStaff;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 🧪お試しスタッフ（2026-12-17 小沼さん）。社員がスタッフ側の画面を開くと、お試しの子（S-TRIAL）になりかわる。
 * エントリーなどは S-TRIAL の本物の記録として残る（日別ボード・確定・請求書まで試せる）。社員の画面は社員のまま。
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

    public function test_employee_acts_as_trial_staff_on_staff_portal(): void
    {
        $emp = $this->person(['id' => 'E-501', 'name' => '大阪太郎', 'role' => 'employee', 'permission' => 'employee']);

        $this->actingAsPerson($emp)->get('/staff-portal')->assertOk()
            ->assertSee('お試しスタッフとして動いています')->assertSee('大阪太郎さんが操作中');

        $trial = DB::table('people')->where('id', TrialStaff::ID)->first();
        $this->assertNotNull($trial, 'お試しスタッフが作られていない');
        $this->assertSame(1, (int) $trial->is_trial);
        $this->assertSame('staff', $trial->role);
        $this->assertSame('大阪', $trial->office);   // 押した社員の拠点に合わせる

        // 社員の画面は社員のまま（左メニューに入口がある）。
        $this->actingAsPerson($emp)->get('/dashboard')->assertOk()->assertSee('スタッフ画面（お試し）');
    }

    public function test_entry_is_saved_for_trial_staff_not_employee(): void
    {
        $emp = $this->person(['id' => 'E-501', 'role' => 'employee', 'permission' => 'manager']);
        $this->project();

        $this->actingAsPerson($emp)->get('/staff-portal')->assertOk();
        $this->actingAsPerson($emp)->postJson('/staff-portal/entry', ['project_id' => 'P-TRY'])
            ->assertOk()->assertJson(['ok' => true, 'saved' => true]);

        $this->assertSame(1, DB::table('applications')->where('staff_id', TrialStaff::ID)->count());
        $this->assertSame(0, DB::table('applications')->where('staff_id', 'E-501')->count());

        // 開き直してもエントリー済み。
        $html = $this->actingAsPerson($emp)->get('/staff-portal')->getContent();
        $this->assertMatchesRegularExpression('/"id":"P-TRY"[^}]*"applied":true/', $html);
    }

    public function test_staff_is_not_impersonated_and_no_banner(): void
    {
        $staff = $this->person(['id' => 'S-501', 'role' => 'staff', 'permission' => 'staff']);
        $this->project();

        $this->actingAsPerson($staff)->get('/staff-portal')->assertOk()->assertDontSee('お試しスタッフとして動いています');
        $this->actingAsPerson($staff)->postJson('/staff-portal/entry', ['project_id' => 'P-TRY'])->assertJson(['saved' => true]);

        $this->assertSame(1, DB::table('applications')->where('staff_id', 'S-501')->count());
        $this->assertNull(DB::table('people')->where('id', TrialStaff::ID)->first());
    }

    public function test_trial_id_does_not_change_staff_numbering(): void
    {
        $emp = $this->person(['id' => 'E-501', 'role' => 'employee', 'permission' => 'admin']);
        $this->person(['id' => 'S-010', 'role' => 'staff', 'permission' => 'staff']);
        $this->actingAsPerson($emp)->get('/staff-portal')->assertOk();   // S-TRIAL ができる

        \App\Support\SpotStaff::create('番号 確認', '大阪');
        $this->assertTrue(DB::table('people')->where('id', 'S-011')->exists(), '次のスタッフ番号が S-011 にならない');
    }
}
