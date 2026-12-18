<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\Project;
use App\Support\TrialStaff;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 🧪お試しスタッフで見る拠点を選べる（2026-12-18 小沼さん「東京の画面しか見れない」）。
 * 選ばなければ自分の拠点・選んだらその拠点のスタッフと同じ案件・知らない拠点や空なら自分の拠点に戻る。
 */
class TrialStaffOfficePickTest extends TestCase
{
    use RefreshDatabase;

    private function emp(): Person
    {
        return PersonFactory::new()->create([
            'id' => 'E-601', 'name' => '東京花子', 'role' => 'employee', 'permission' => 'employee',
            'office' => '東京', 'must_onboard' => false,
        ]);
    }

    private function project(string $id, string $name, string $office): void
    {
        Project::create([
            'id' => $id, 'project_name' => $name, 'content_names' => ['水合戦'],
            'start_date' => Carbon::today()->copy()->addDays(10)->toDateString(),
            'office' => $office, 'status' => '調整中',
            'is_recruiting' => true, 'staff_published' => true, 'required_count' => 5,
        ]);
    }

    public function test_default_is_my_office_and_picked_office_switches(): void
    {
        $emp = $this->emp();
        $this->project('P-TKY', '東京の案件', '東京');
        $this->project('P-NGY', '名古屋の案件', '名古屋');

        // 選ぶ前＝自分の拠点（東京）。
        $this->actingAsPerson($emp)->get('/staff-portal')->assertOk()
            ->assertSee('見る拠点', false)
            ->assertSee('東京の案件')->assertDontSee('名古屋の案件');
        $this->assertSame('東京', Person::find(TrialStaff::ID)->office);

        // 名古屋を選ぶ → 名古屋の案件が出る。
        $this->actingAsPerson($emp)->post('/staff-trial/office', ['office' => '名古屋'])->assertRedirect('/staff-portal');
        $this->actingAsPerson($emp)->get('/staff-portal')->assertOk()
            ->assertSee('名古屋の案件')->assertDontSee('東京の案件');
        $this->assertSame('名古屋', Person::find(TrialStaff::ID)->office);

        // 知らない拠点を送ったら自分の拠点に戻る。
        $this->actingAsPerson($emp)->post('/staff-trial/office', ['office' => 'どこか'])->assertRedirect('/staff-portal');
        $this->actingAsPerson($emp)->get('/staff-portal')->assertOk()->assertSee('東京の案件');
        $this->assertSame('東京', Person::find(TrialStaff::ID)->office);
    }

    public function test_staff_cannot_pick_office(): void
    {
        $staff = PersonFactory::new()->create([
            'id' => 'S-601', 'role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'must_onboard' => false,
        ]);
        $this->actingAsPerson($staff)->post('/staff-trial/office', ['office' => '名古屋']);
        $this->assertNull(session(TrialStaff::SESSION_OFFICE));
        $this->actingAsPerson($staff)->get('/staff-portal')->assertOk()->assertDontSee('見る拠点', false);
    }
}
