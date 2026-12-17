<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\ShiftPreference;
use App\Support\ActiveBonus;
use App\Support\MonthAutoAssign;
use App\Support\PersonLookup;
use App\Support\TrialStaff;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 🧪お試しスタッフ（S-TRIAL）は「動きは本物・人数には入れない」（2026-12-17 小沼さん）。
 *
 * 社員がスタッフの一連の流れ（エントリー→確定→請求書）を試せるように、お試しの子は本物のスタッフとして動く。
 * ただし、募集の残り枠・集計・自動アサインの候補・名簿・請求書チェックの件数には数えない。
 * 行そのもの（日別ボード・請求書チェックの一覧）は出す＝試した結果が見えるように。
 */
class TrialStaffCountsTest extends TestCase
{
    use RefreshDatabase;

    private function trial(): Person
    {
        return TrialStaff::ensure('東京');
    }

    private function admin(): Person
    {
        return PersonFactory::new()->create([
            'id' => 'E-901', 'name' => '試し担当', 'role' => 'employee', 'permission' => 'admin',
            'office' => '東京', 'must_onboard' => false,
        ]);
    }

    /** お試しの子が「確定」でも、本物のスタッフの募集の残り枠は減らない。 */
    public function test_staff_portal_remaining_slots_ignore_trial(): void
    {
        $trial = $this->trial();
        $staff = PersonFactory::new()->create([
            'id' => 'S-901', 'name' => '本物一郎', 'role' => 'staff', 'permission' => 'staff',
            'office' => '東京', 'must_onboard' => false,
        ]);
        $day = Carbon::today()->addDays(12);
        $p = Project::create([
            'id' => 'P-TRIAL1', 'project_name' => '水合戦', 'content_names' => ['水合戦'],
            'start_date' => $day->toDateString(), 'office' => '東京', 'status' => '調整中',
            'is_recruiting' => true, 'staff_published' => true, 'required_count' => 1,
        ]);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $trial->id, 'date' => $day->toDateString(), 'role' => 'FC', 'status' => '確定']);

        $jobs = $this->actingAsPerson($staff)->get('/staff-portal')->assertOk()->viewData('recruitJobs');
        $job = collect($jobs)->firstWhere('id', $p->id);

        $this->assertNotNull($job, 'お試しの確定で、本物のスタッフに案件が見えなくなっている');
        $this->assertSame(0, $job['filled'], 'お試しの確定を残り枠に数えている');
    }

    /** スタッフ名簿（/staff）にお試しの子は出ない。 */
    public function test_staff_roster_hides_trial(): void
    {
        $this->trial();
        PersonFactory::new()->staff()->create(['name' => '本物二郎', 'office' => '東京']);

        $people = collect($this->actingAsPerson($this->admin())->get('/staff')->assertOk()->viewData('people'));

        $this->assertTrue($people->contains('name', '本物二郎'));
        $this->assertFalse($people->contains('id', TrialStaff::ID), '名簿にお試しスタッフが出ている');
    }

    /** 集計（/stats のアクティブ）と繁忙期ボーナスの対象に、お試しの子は入らない。 */
    public function test_stats_and_active_bonus_ignore_trial(): void
    {
        $trial = $this->trial();
        $admin = $this->admin();
        $d = Carbon::today()->startOfMonth();
        $p = ProjectFactory::new()->create(['start_date' => $d->toDateString(), 'status' => '未着手', 'office' => '東京', 'scale' => '大型']);
        Application::create(['project_id' => $p->id, 'staff_id' => $trial->id, 'intent' => '希望']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $trial->id, 'date' => $d->toDateString(), 'role' => 'FC', 'status' => '確定']);

        $es = $this->actingAsPerson($admin)->get('/stats?office=東京')->assertOk()->original->getData()['entryScale'];
        $this->assertNotContains(TrialStaff::NAME, array_column($es['rows'], 'name'));
        $this->assertSame(0, $es['activeCount']);
        $this->assertSame(0, $es['entries']['大型'] ?? 0, 'お試しのエントリーを数えている');

        $sum = ActiveBonus::summary($d->format('Y-m'), '東京');
        $this->assertSame(0, $sum['targetCount'], 'お試しスタッフが繁忙期ボーナスの対象に入っている');
    }

    /** 月まとめ自動アサイン：お試しの子は候補にならず、お試しの確定も「埋まった」に数えない。 */
    public function test_month_auto_assign_skips_trial(): void
    {
        Carbon::setTestNow(Carbon::today()->startOfMonth());
        try {
            $trial = $this->trial();
            $day = Carbon::today()->startOfMonth()->addDays(10);
            $p = ProjectFactory::new()->published()->create([
                'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
            ]);
            ShiftPreference::create(['staff_id' => $trial->id, 'period' => $day->format('Y-m'), 'date' => $day->format('Y-m-d'), 'availability' => '稼働可']);
            Application::create(['project_id' => $p->id, 'staff_id' => $trial->id, 'intent' => '希望']);

            // お試しの子しか〇を出していない＝だれも入らない。
            $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();
            $this->assertSame(0, $plan['totals']['added'], 'お試しスタッフが自動アサインの候補になっている');

            // お試しの子が確定で入っていても、本物のスタッフで1枠を埋めに行く。
            Assignment::create(['project_id' => $p->id, 'staff_id' => $trial->id, 'date' => $day->format('Y-m-d'), 'role' => 'FC', 'status' => '確定']);
            $real = PersonFactory::new()->staff()->create(['name' => '本物三郎', 'office' => '東京']);
            ShiftPreference::create(['staff_id' => $real->id, 'period' => $day->format('Y-m'), 'date' => $day->format('Y-m-d'), 'availability' => '稼働可']);

            $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();
            $this->assertSame(1, $plan['totals']['added'], 'お試しの確定で枠が埋まった扱いになっている');
        } finally {
            Carbon::setTestNow();
        }
    }

    /** 請求書チェック：お試しの子の請求書は一覧に出す（名前は🧪のまま）が、上の件数には数えない。 */
    public function test_invoice_check_lists_trial_but_counts_exclude_it(): void
    {
        $trial = $this->trial();
        $real = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '請求四郎']);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12', 'project_name' => '戦国運動会', 'format' => 'リアル']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $trial->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $real->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);

        $res = $this->actingAsPerson($this->admin())->get('/staff-invoice-check?ym=2026-10&tab=check')->assertOk();
        $list = collect($res->viewData('list'));

        $this->assertTrue($list->contains('name', TrialStaff::NAME), 'お試しの請求書が一覧に出ていない');
        $this->assertTrue($list->contains('name', '請求四郎'));
        $this->assertSame(1, $res->viewData('counts')['all'], 'お試しを件数に数えている');
        $this->assertFalse(collect($res->viewData('rateList'))->contains('id', TrialStaff::ID), '日当一覧にお試しが出ている');
    }

    /** 表の名前合わせ（PersonLookup）は、お試しの子に当たらない。 */
    public function test_person_lookup_never_matches_trial(): void
    {
        $this->trial();
        $this->assertSame([], PersonLookup::index()[PersonLookup::normName(TrialStaff::NAME)] ?? []);
    }

    /** 日別ボードの行には出すが、「埋まった数」には数えない。 */
    public function test_board_shows_trial_row_but_not_in_filled(): void
    {
        $trial = $this->trial();
        $day = Carbon::today()->addDays(3);
        $p = Project::create([
            'id' => 'P-TRIAL2', 'project_name' => '謎解き', 'content_names' => ['謎解き'],
            'start_date' => $day->toDateString(), 'office' => '東京', 'status' => '調整中',
            'is_recruiting' => true, 'staff_published' => true, 'required_count' => 3,
        ]);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $trial->id, 'date' => $day->toDateString(), 'role' => 'FC', 'status' => '確定']);

        $cases = collect($this->actingAsPerson($this->admin())->get('/assign?office=東京')->assertOk()->viewData('boardCases'));
        $c = $cases->firstWhere('id', $p->id);

        $this->assertNotNull($c);
        $this->assertTrue(collect($c['assigned'])->contains('id', TrialStaff::ID), '日別ボードにお試しの行が出ていない');
        $this->assertSame(0, $c['filled'], 'お試しを埋まった数に数えている');
    }
}
