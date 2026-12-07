<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AutoAssignRun;
use App\Models\ShiftPreference;
use App\Support\MonthAutoAssign;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 月まとめの自動アサイン（/auto-assign-month）を守るテスト（2026-09-07 baba要望）。
 *
 * 【この機能のいちばん大事な約束】
 *  ① プレビューは **DBを一切書き換えない**（何が起きるか先に全部見せる）
 *  ② 入るのは全部「仮」
 *  ③ **取り消せる**（1回ぶんに番号を振る）。ただし人が「確定」に上げたものは残す
 *  ④ 同じ人が同じ日に2つの案件へ入らない
 *  ⑤ 締めた案件・NGの人・今月上限には触らない
 */
class MonthAutoAssignTest extends TestCase
{
    use RefreshDatabase;

    // 月まとめ自動アサインは過ぎた日の案件を対象にしない（2026-11-25）。月の終わりに回しても落ちないよう、テストの「今日」を月初に固定する。
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::today()->startOfMonth());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function wish($staff, Carbon $day): void
    {
        ShiftPreference::create([
            'staff_id' => $staff->id, 'period' => $day->format('Y-m'),
            'date' => $day->format('Y-m-d'), 'availability' => '稼働可',
        ]);
    }

    private function ng($staff, Carbon $day): void
    {
        ShiftPreference::create([
            'staff_id' => $staff->id, 'period' => $day->format('Y-m'),
            'date' => $day->format('Y-m-d'), 'availability' => 'NG',
        ]);
    }

    /** 〇を出している人が、足りない案件に入る計画になる。 */
    public function test_plan_fills_a_short_project(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $p = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 2, 'office' => '東京',
        ]);
        $a = PersonFactory::new()->staff()->create(['name' => 'あ子', 'office' => '東京']);
        $b = PersonFactory::new()->staff()->create(['name' => 'い子', 'office' => '東京']);
        $this->wish($a, $day);
        $this->wish($b, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame(1, $plan['totals']['projects']);
        $this->assertSame(2, $plan['totals']['added']);
        $this->assertSame(0, $plan['totals']['stillShort']);
        // ⚠ プレビューはDBを書き換えない。
        $this->assertSame(0, Assignment::count());
    }

    /**
     * 過ぎた日の案件は対象にしない・チェック欄にも並べない（2026-11-25 小沼さん）。今日の案件は対象のまま。
     * チェック欄はふだん畳んである（open=1 のときだけ開く）。
     */
    public function test_past_days_are_left_out_and_checks_are_folded(): void
    {
        $today = Carbon::today()->startOfMonth()->addDays(10);
        Carbon::setTestNow($today);
        $past = $today->copy()->subDays(3);
        foreach ([[$past, 'PAST-CASE-X'], [$today, 'TODAY-CASE-X']] as [$day, $name]) {
            ProjectFactory::new()->published()->create([
                'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京', 'project_name' => $name,
            ]);
            $s = PersonFactory::new()->staff()->create(['office' => '東京']);
            $this->wish($s, $day);
        }

        $engine = new MonthAutoAssign($today->format('Y-m'));
        $this->assertSame([$today->format('Y-m-d')], array_keys($engine->candidateDays()));
        $this->assertSame(['TODAY-CASE-X'], array_column($engine->candidateProjects(), 'name'));
        $this->assertSame(1, $engine->plan()['totals']['added']);

        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $url = '/auto-assign-month?period='.$today->format('Y-m');
        $this->actingAsPerson($me)->get($url)->assertOk()
            ->assertSee('TODAY-CASE-X')->assertDontSee('PAST-CASE-X')
            ->assertSee('<details class="s-fold" >', false);
        $this->actingAsPerson($me)->get($url.'&open=1')->assertOk()->assertSee('<details class="s-fold" open>', false);
    }

    /** ⚠ その日がNGの人は入れない。 */
    public function test_ng_staff_is_not_picked(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
        ]);
        $ng = PersonFactory::new()->staff()->create(['name' => 'NG子', 'office' => '東京']);
        $this->ng($ng, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame(0, $plan['totals']['added']);
    }

    /** ⚠ 同じ人が同じ日に2つの案件へ入らない。 */
    public function test_no_double_booking_on_the_same_day(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->published()->count(2)->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
        ]);
        $only = PersonFactory::new()->staff()->create(['name' => '一人だけ', 'office' => '東京']);
        $this->wish($only, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame(1, $plan['totals']['added'], '1件にしか入らない');
        $this->assertSame(1, $plan['totals']['stillShort'], 'もう1件は足りないまま');
    }

    /** ⚠ 「🔒 この人数で足りている」で締めた案件（公開ずみ・募集オフ）には触らない。 */
    public function test_settled_project_is_skipped(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 3,
            'staff_published' => true, 'is_recruiting' => false, 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->create(['office' => '東京']);
        $this->wish($s, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame(0, $plan['totals']['projects']);
    }

    /**
     * ⚠ **まだスタッフに公開していない案件は埋めない**（2026-09-09 baba要望）。
     *
     * 公開していない＝まだ募集を出していない＝エントリー（手を挙げた人）が集まっていない。
     * そこを機械が先に埋めると、本人が知らないうちに予定を押さえたことになり、
     * 公開したときには枠が埋まっていて、希望を出す意味が無くなる。
     */
    public function test_unpublished_project_is_left_alone(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->create([   // ⚠ published() を付けない＝未公開のまま
            'start_date' => $day->format('Y-m-d'), 'required_count' => 2, 'office' => '東京',
            'project_name' => 'まだ公開していない案件',
        ]);
        $s = PersonFactory::new()->staff()->create(['name' => '空いてる子', 'office' => '東京']);
        $this->wish($s, $day);

        $engine = new MonthAutoAssign($day->format('Y-m'));
        $plan = $engine->plan();

        $this->assertSame(0, $plan['totals']['projects'], '未公開の案件を下見に出してしまっている');
        $this->assertSame(0, $plan['totals']['added']);

        // ⚠ 黙って外さない＝「なぜ下見に出ないのか」が画面で分かるようにしている。
        $names = collect($engine->unpublishedProjects())->pluck('name')->all();
        $this->assertContains('まだ公開していない案件', $names);
    }

    /** 公開すれば、これまでどおり対象になる（公開が唯一の入口）。 */
    public function test_published_project_is_filled_again(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->create(['office' => '東京']);
        $this->wish($s, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame(1, $plan['totals']['added']);
    }


    /**
     * ⚠ FC・CK は「みんなできる」扱い（2026-09-09 baba
     * 「みんなFCとCKはできる認識をもってほしい。特別扱いしてほしいのは MC, OP, 軍師、サポーター」）。
     *
     * これまで FC の枠にも「できる登録」を求めていたので、
     * 枠のほとんどが FC の案件で、候補がいるのに1人も入らないことがあった。
     */
    public function test_everyone_can_do_fc_and_ck(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        \App\Models\ContentRoleRequirement::create([
            'content_id' => 'CT-FC', 'scale' => '中型', 'position' => 'FC', 'count' => 1,
        ]);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
            'content_ids' => ['CT-FC'], 'scale' => '中型',
        ]);
        // ⚠ 「できる役割」を1つも登録していない人。
        $s = PersonFactory::new()->staff()->create(['name' => '登録なし子', 'office' => '東京']);
        $this->wish($s, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame(1, $plan['totals']['added'], 'FCの枠は登録が無くても入れること');
        $this->assertSame('FC', $plan['projects'][0]['picks'][0]['role']);
    }

    /**
     * ⚠ 役割の埋まらない枠は**空けたまま**にする（2026-09-15 baba「空き枠は空き枠でいい」）。
     *   2026-09-09 は「担当を未定にして人だけ入れる」動きにしていたが、やめた。
     *   理由＝その役割ができる人がいないのに人だけ入ると、アサイン担当が
     *   「埋まっている」と思って見落とす。空いていれば一目で分かる。
     */
    public function test_unfillable_role_slots_are_left_empty(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        \App\Models\ContentRoleRequirement::create([
            'content_id' => 'CT-MC', 'scale' => '中型', 'position' => 'MC', 'count' => 1,
        ]);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
            'content_ids' => ['CT-MC'], 'scale' => '中型',
        ]);
        // MC ができる登録が無い人だけ（MC は特別扱いの役割）。
        $s = PersonFactory::new()->staff()->create(['name' => 'MCできない子', 'office' => '東京']);
        $this->wish($s, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame(0, $plan['totals']['added'], 'MCができないのに人を入れてしまっている');
        $this->assertSame([], $plan['projects'][0]['picks'] ?? [], '空き枠は空けたままにすること');
    }

    /** ⚠ 役割つきの枠を先に埋める（未定を先に埋めると、MCができる人が取られてMCが埋まらない）。 */
    public function test_named_slots_are_filled_before_undecided_ones(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        \App\Models\ContentRoleRequirement::create([
            'content_id' => 'CT-MC2', 'scale' => '中型', 'position' => 'MC', 'count' => 1,
        ]);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 2, 'office' => '東京',
            'content_ids' => ['CT-MC2'], 'scale' => '中型',
        ]);
        $mc = PersonFactory::new()->staff()->create(['name' => 'MCできる子', 'office' => '東京']);
        \App\Models\StaffRoleEligibility::create(['staff_id' => $mc->id, 'position' => 'MC']);
        $other = PersonFactory::new()->staff()->create(['name' => 'ふつうの子', 'office' => '東京']);
        $this->wish($mc, $day);
        $this->wish($other, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();
        $roles = collect($plan['projects'][0]['picks'])->pluck('role', 'name')->all();

        $this->assertSame('MC', $roles['MCできる子'] ?? null, 'MCの枠はMCができる人に入れること');
        $this->assertSame('', $roles['ふつうの子'] ?? null);
    }

    /** ⚠ 運営人数が未入力（0）の案件は対象外（何人必要か決まっていない）。 */
    public function test_project_without_required_count_is_skipped(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 0, 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->create(['office' => '東京']);
        $this->wish($s, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame(0, $plan['totals']['projects']);
    }

    /**
     * ⚠ 取り合いが厳しい案件から先に埋める。
     * 候補が1人しかいない案件を後回しにすると、その案件は埋まらない。
     */
    public function test_the_tight_project_is_filled_first(): void
    {
        $month = Carbon::today()->startOfMonth();
        $day1 = $month->copy()->addDays(10);   // 候補が多い日
        $day2 = $month->copy()->addDays(20);   // 候補が1人だけの日

        $easy = ProjectFactory::new()->published()->create([
            'start_date' => $day1->format('Y-m-d'), 'required_count' => 1,
            'project_name' => 'ゆとりのある案件', 'office' => '東京',
        ]);
        $tight = ProjectFactory::new()->published()->create([
            'start_date' => $day2->format('Y-m-d'), 'required_count' => 1,
            'project_name' => 'きびしい案件', 'office' => '東京',
        ]);

        $many = PersonFactory::new()->staff()->count(3)->create(['office' => '東京']);
        foreach ($many as $m) {
            $this->wish($m, $day1);
        }
        $rare = PersonFactory::new()->staff()->create(['name' => '希少さん', 'office' => '東京']);
        $this->wish($rare, $day2);

        $plan = (new MonthAutoAssign($month->format('Y-m')))->plan();

        $this->assertSame('きびしい案件', $plan['projects'][0]['name'], '候補が少ない案件が先');
        $this->assertSame(2, $plan['totals']['added'], '両方とも埋まる');
        $this->assertSame($tight->id, $plan['projects'][0]['id']);
        $this->assertNotNull(collect($plan['projects'])->firstWhere('id', $easy->id));
    }

    /** 実行すると「仮」で保存され、番号（auto_run_id）が付く。 */
    public function test_run_saves_as_tentative_with_a_run_id(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->create(['office' => '東京']);
        $this->wish($s, $day);

        $this->actingAsPerson($me)
            ->post('/auto-assign-month/run', ['period' => $day->format('Y-m')])
            ->assertRedirect();

        $a = Assignment::first();
        $this->assertNotNull($a);
        $this->assertSame('仮', $a->status);
        $this->assertNotNull($a->auto_run_id);
        $this->assertSame(1, AutoAssignRun::first()->added);
    }

    /**
     * ⚠ 取り消しは「その回の仮」だけ。人が「確定」に上げたものは残す
     * ＝人の判断を機械が消さない。
     */
    public function test_undo_removes_only_the_tentative_ones(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 2, 'office' => '東京',
        ]);
        PersonFactory::new()->staff()->count(2)->create(['office' => '東京'])
            ->each(fn ($s) => $this->wish($s, $day));

        $this->actingAsPerson($me)->post('/auto-assign-month/run', ['period' => $day->format('Y-m')]);
        $this->assertSame(2, Assignment::count());

        // 1人だけ人が「確定」に上げた。
        $kept = Assignment::first();
        $kept->update(['status' => '確定']);

        $run = AutoAssignRun::first();
        $this->actingAsPerson($me)
            ->post('/auto-assign-month/undo', ['run_id' => $run->id])
            ->assertRedirect();

        $this->assertSame(1, Assignment::count(), '確定にしたものは残る');
        $this->assertSame('確定', Assignment::first()->status);
        $this->assertSame(1, $run->fresh()->undone);
    }

    /** 一般社員は実行できない（まとめて動く操作は管理者以上）。 */
    public function test_a_normal_employee_cannot_run_it(): void
    {
        $emp = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京']);
        $day = Carbon::today()->startOfMonth()->addDays(10);

        $this->actingAsPerson($emp)
            ->post('/auto-assign-month/run', ['period' => $day->format('Y-m')])
            ->assertForbidden();
    }

    /** 画面が開けて、下見であることが書いてある。 */
    public function test_the_screen_opens(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);

        $this->actingAsPerson($me)->get('/auto-assign-month')
            ->assertOk()
            ->assertSee('この画面を開いただけでは、何も保存されていません', false);
    }

    /**
     * ⚠「この日はアサインしない」で外した日は、計画に**出さない**（2026-09-07 baba要望）。
     * 下見に出ると「入るもの」と勘違いする。実行のときも同じ日を外す。
     */
    public function test_skipped_day_is_excluded(): void
    {
        $month = Carbon::today()->startOfMonth();
        $day1 = $month->copy()->addDays(10);
        $day2 = $month->copy()->addDays(11);
        ProjectFactory::new()->published()->create([
            'start_date' => $day1->format('Y-m-d'), 'required_count' => 1,
            'project_name' => '外す日の案件', 'office' => '東京',
        ]);
        ProjectFactory::new()->published()->create([
            'start_date' => $day2->format('Y-m-d'), 'required_count' => 1,
            'project_name' => '残す日の案件', 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->count(2)->create(['office' => '東京']);
        foreach ($s as $one) {
            $this->wish($one, $day1);
            $this->wish($one, $day2);
        }

        $plan = (new MonthAutoAssign($month->format('Y-m'), null, [$day1->format('Y-m-d')]))->plan();

        $names = collect($plan['projects'])->pluck('name')->all();
        $this->assertNotContains('外す日の案件', $names);
        $this->assertContains('残す日の案件', $names);
    }

    /** ⚠ 外した日も含めて日の一覧を返す（外さないと、チェックを戻せなくなる）。 */
    public function test_candidate_days_include_skipped_ones(): void
    {
        $month = Carbon::today()->startOfMonth();
        $day = $month->copy()->addDays(10);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
        ]);

        $engine = new MonthAutoAssign($month->format('Y-m'), null, [$day->format('Y-m-d')]);

        $this->assertArrayHasKey($day->format('Y-m-d'), $engine->candidateDays());
        $this->assertSame(0, $engine->plan()['totals']['projects']);
    }

    /** ⚠ 実行のときも外した日は入れない（プレビューで外したのに入る、では意味がない）。 */
    public function test_run_respects_skipped_days(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        $day = Carbon::today()->startOfMonth()->addDays(10);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->create(['office' => '東京']);
        $this->wish($s, $day);

        $this->actingAsPerson($me)->post('/auto-assign-month/run', [
            'period' => $day->format('Y-m'),
            'skip' => [$day->format('Y-m-d')],
        ])->assertRedirect();

        $this->assertSame(0, Assignment::count());
    }

    /**
     * ⚠「この案件は入れない」で外した案件は、計画に出さない（2026-09-07 baba要望）。
     * 実行のときも同じものを外す。
     */
    public function test_skipped_project_is_excluded(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $skip = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1,
            'project_name' => '外す案件', 'office' => '東京',
        ]);
        $keep = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1,
            'project_name' => '残す案件', 'office' => '東京',
        ]);
        PersonFactory::new()->staff()->count(2)->create(['office' => '東京'])
            ->each(fn ($s) => $this->wish($s, $day));

        $plan = (new MonthAutoAssign($day->format('Y-m'), null, [], [$skip->id]))->plan();
        $names = collect($plan['projects'])->pluck('name')->all();
        $this->assertNotContains('外す案件', $names);
        $this->assertContains('残す案件', $names);

        // 実行でも外れる。
        $this->actingAsPerson($me)->post('/auto-assign-month/run', [
            'period' => $day->format('Y-m'),
            'skipProject' => [$skip->id],
        ])->assertRedirect();

        $this->assertSame(0, Assignment::where('project_id', $skip->id)->count());
        $this->assertSame(1, Assignment::where('project_id', $keep->id)->count());
    }

    /** ⚠ 外した案件も一覧には返す（返さないとチェックを戻せなくなる）。 */
    public function test_candidate_projects_include_skipped_ones(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $p = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
        ]);

        $engine = new MonthAutoAssign($day->format('Y-m'), null, [], [$p->id]);

        $this->assertContains($p->id, collect($engine->candidateProjects())->pluck('id')->all());
        $this->assertSame(0, $engine->plan()['totals']['projects']);
    }

    /**
     * ⚠ 表示は日ごとにしたが、**埋める順は変えていない**。
     * その証拠として、各行に「何番目に埋めたか」（order）が入っていること。
     */
    public function test_each_row_keeps_the_fill_order(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        $month = Carbon::today()->startOfMonth();
        $day1 = $month->copy()->addDays(20);   // 候補が多い日（あとで埋まる）
        $day2 = $month->copy()->addDays(10);   // 候補が1人だけの日（先に埋まる）

        ProjectFactory::new()->published()->create([
            'start_date' => $day1->format('Y-m-d'), 'required_count' => 1,
            'project_name' => 'ゆとり', 'office' => '東京',
        ]);
        ProjectFactory::new()->published()->create([
            'start_date' => $day2->format('Y-m-d'), 'required_count' => 1,
            'project_name' => 'きびしい', 'office' => '東京',
        ]);
        PersonFactory::new()->staff()->count(3)->create(['office' => '東京'])
            ->each(fn ($s) => $this->wish($s, $day1));
        $this->wish(PersonFactory::new()->staff()->create(['office' => '東京']), $day2);

        $data = $this->actingAsPerson($me)
            ->get('/auto-assign-month?period=' . $month->format('Y-m'))
            ->assertOk()->original->getData();

        $byName = collect($data['plan']['projects'])->keyBy('name');
        $this->assertSame(1, $byName['きびしい']['order'], '候補が少ない案件が1番目');
        $this->assertSame(2, $byName['ゆとり']['order']);

        // 表示は日ごと（日付をキーにまとまっている・日付順）。
        $this->assertSame(
            [$day2->format('Y-m-d'), $day1->format('Y-m-d')],
            array_keys($data['byDay']),
            '見出しは日付の早い順'
        );
    }

    /**
     * ⚠ 希望数の数え方は「スタッフ一覧」と**同じ**であること（2026-09-07 baba指摘）。
     *
     * はじめ2か所で別々に数えていた（スタッフ一覧＝入れる枠の数／月まとめ＝〇の日数だけ）。
     * 同じ「希望数」「充足率」という言葉なのに画面で数が違う＝どちらが正しいのか分からなくなる。
     * 正本＝[[App\Support\WishCount]]。ここで数え直さないこと。
     */
    public function test_wish_count_matches_the_staff_list(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        $month = Carbon::today()->startOfMonth();
        $day = $month->copy()->addDays(10);

        // 同じ日に案件を3件つくる＝〇1日ぶんが「3枠」と数えられる。
        $ps = ProjectFactory::new()->published()->count(3)->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->create(['name' => '数え方さん', 'office' => '東京']);
        $this->wish($s, $day);
        \App\Models\Application::create([
            'project_id' => $ps->first()->id, 'staff_id' => $s->id, 'intent' => '希望',
        ]);

        // 正本の数え方＝〇1日 × その日の案件3件 ＝ 3（エントリーは同じ日なので足さない）。
        $expected = \App\Support\WishCount::forMonth($month->format('Y-m'))[$s->id];
        $this->assertSame(3, $expected['wish']);
        $this->assertSame(1, $expected['okDays']);
        $this->assertSame(1, $expected['entries']);

        // 出られる日数＝〇の日とエントリーの日を合わせて1日（2026-12-07 小沼さん）。
        $this->assertSame(1, $expected['days']);

        // 月まとめの下見は「出られる日数」を充足率の分母に使う（1日に入れるのは1件なので・2026-12-07 小沼さん）。
        // 〇・応募の内訳はスタッフ一覧と同じ正本から出す。
        $data = $this->actingAsPerson($me)
            ->get('/auto-assign-month?period=' . $month->format('Y-m'))
            ->assertOk()->original->getData();
        $row = collect($data['plan']['staff'])->firstWhere('name', '数え方さん');
        $this->assertSame(1, $row['wishDays']);
        $this->assertSame(1, $row['okDays']);
        $this->assertSame(1, $row['entries']);

        // スタッフ一覧も同じ数。
        $wl = $this->actingAsPerson($me)
            ->get('/assign-wishlist?period=' . $month->format('Y-m'))
            ->assertOk()->original->getData();
        $wlRow = collect($wl['people'])->firstWhere('name', '数え方さん');
        $this->assertSame(3, $wlRow['wish']);
        $this->assertSame(1, $wlRow['entries']);
    }

    /**
     * まず全員30％（2026-12-07 小沼さん「できるだけ30％は確保できたらうれしい」）。
     *
     * エントリーの多い人が、0件を抜けたあと経験のある人に負け続けて1件で止まっていた。
     * 30％に届いていない人には大きく加点する＝経験のある人より先に入る。
     */
    public function test_people_below_30_percent_come_first(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        $month = Carbon::today()->startOfMonth()->addMonth();

        // 3日・各1人の案件。2人とも3日ともエントリー。
        $days = [3, 10, 17];
        $projects = [];
        foreach ($days as $n) {
            $projects[] = ProjectFactory::new()->published()->create([
                'start_date' => $month->copy()->addDays($n)->format('Y-m-d'),
                'required_count' => 1, 'office' => '東京', 'project_name' => '案件'.$n,
            ]);
        }
        $a = PersonFactory::new()->staff()->create(['name' => 'あさん', 'office' => '東京']);
        $b = PersonFactory::new()->staff()->create(['name' => 'いさん', 'office' => '東京']);
        foreach ($projects as $p) {
            foreach ([$a, $b] as $s) {
                \App\Models\Application::create(['project_id' => $p->id, 'staff_id' => $s->id, 'intent' => '希望']);
            }
        }
        // 2人とも出られる日＝3日・0件＝30％未満。片方が3件全部を取らず、2人とも入ること。
        $data = $this->actingAsPerson($me)
            ->get('/auto-assign-month?period=' . $month->format('Y-m'))
            ->assertOk()->original->getData();
        $staff = collect($data['plan']['staff'])->keyBy('name');
        $this->assertGreaterThanOrEqual(1, $staff['あさん']['add'] ?? 0, 'エントリーした人は少なくとも1件');
        $this->assertGreaterThanOrEqual(1, $staff['いさん']['add'] ?? 0, 'エントリーした人は少なくとも1件');
        $this->assertSame(3, ($staff['あさん']['add'] ?? 0) + ($staff['いさん']['add'] ?? 0));
        // 出られる日＝3日（〇なし・エントリーの日だけ）。
        $this->assertSame(3, $staff['いさん']['wishDays']);
        // おすすめ度の理由に「30％にまだ届いていない」が出る（なぜ選ばれたかが画面で分かる）。
        $reasons = collect($data['plan']['projects'])->flatMap(fn ($p) => collect($p['picks'] ?? [])->flatMap(fn ($k) => $k['reasons'] ?? []));
        $this->assertContains('30％にまだ届いていない', $reasons->all());
    }

    /** 名簿に「できるポジション」を登録する。 */
    private function canDo($staff, array $roles): void
    {
        foreach ($roles as $r) {
            \App\Models\StaffRoleEligibility::create(['staff_id' => $staff->id, 'position' => $r]);
        }
    }

    /** コンテンツの必要ポジションを登録する。 */
    private function requireRoles(string $contentId, string $scale, array $roles): void
    {
        foreach ($roles as $pos => $n) {
            \App\Models\ContentRoleRequirement::create([
                'content_id' => $contentId, 'scale' => $scale, 'position' => $pos, 'count' => $n,
            ]);
        }
    }

    /**
     * ⚠ 必要ポジションのとおりに入れること（2026-09-07 baba指摘）。
     *
     * 前は**その人の主ポジションをそのまま付けていた**ので、
     * 「MCが2人いる」「謎解きなのに軍師がいる」が起きていた。
     */
    public function test_picks_follow_the_position_template(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $this->requireRoles('CT-TEST', '中型', ['D' => 1, 'MC' => 1]);
        $p = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 2,
            'content_ids' => ['CT-TEST'], 'scale' => '中型', 'office' => '東京',
        ]);

        $d = PersonFactory::new()->staff()->create(['name' => 'Dできる', 'office' => '東京']);
        $mc = PersonFactory::new()->staff()->create(['name' => 'MCできる', 'office' => '東京']);
        $sp = PersonFactory::new()->staff()->create(['name' => '軍師だけ', 'office' => '東京']);
        $this->canDo($d, ['D']);
        $this->canDo($mc, ['MC']);
        $this->canDo($sp, ['SP']);
        foreach ([$d, $mc, $sp] as $one) {
            $this->wish($one, $day);
        }

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();
        $picks = collect($plan['projects'])->firstWhere('id', $p->id)['picks'];

        $byRole = collect($picks)->pluck('name', 'role')->all();
        $this->assertSame('Dできる', $byRole['D'] ?? null);
        $this->assertSame('MCできる', $byRole['MC'] ?? null);
        // ⚠ 必要ポジションに無い「軍師」は入れない。
        $this->assertNotContains('軍師だけ', collect($picks)->pluck('name')->all());
    }

    /** ⚠ 同じ役割を必要数より多く入れない（MCが2人になる、を防ぐ）。 */
    public function test_does_not_exceed_a_role_count(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $this->requireRoles('CT-TEST', '中型', ['MC' => 1]);
        $p = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1,
            'content_ids' => ['CT-TEST'], 'scale' => '中型', 'office' => '東京',
        ]);

        foreach (['MC1', 'MC2'] as $n) {
            $s = PersonFactory::new()->staff()->create(['name' => $n, 'office' => '東京']);
            $this->canDo($s, ['MC']);
            $this->wish($s, $day);
        }

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();
        $picks = collect($plan['projects'])->firstWhere('id', $p->id)['picks'];

        $this->assertCount(1, $picks);
        $this->assertSame('MC', $picks[0]['role']);
    }

    /**
     * ⚠ すでに入っている人の役割も数える（MCがもう1人いるのに、また入れない）。
     *
     * ⚠ 2026-09-08 の baba選択で「**手でスタッフを入れた案件はまるごと触らない**」に変えたので、
     *   この案件は既定では対象外になる。ここで確かめたいのは
     *   「**対象に戻したとき**に、すでに入っている役割を数えるか」なので、
     *   第5引数（この案件も自動で埋める）にこの案件を渡している。
     *   ＝人が「埋めていいよ」と言ったときだけ働く、という形。
     */
    public function test_counts_roles_already_filled(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $this->requireRoles('CT-TEST', '中型', ['MC' => 1, 'OP' => 1]);
        $p = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 2,
            'content_ids' => ['CT-TEST'], 'scale' => '中型', 'office' => '東京',
        ]);

        // すでにMCが1人入っている。
        $already = PersonFactory::new()->staff()->create(['name' => 'もういるMC', 'office' => '東京']);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $already->id,
            'date' => $day->format('Y-m-d'), 'role' => 'MC', 'status' => '仮',
        ]);

        $mc = PersonFactory::new()->staff()->create(['name' => 'もう一人のMC', 'office' => '東京']);
        $op = PersonFactory::new()->staff()->create(['name' => 'OPできる', 'office' => '東京']);
        $this->canDo($mc, ['MC']);
        $this->canDo($op, ['OP']);
        $this->wish($mc, $day);
        $this->wish($op, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m'), null, [], [], [$p->id]))->plan();
        $picks = collect($plan['projects'])->firstWhere('id', $p->id)['picks'];

        $this->assertCount(1, $picks, 'あと1人だけ');
        $this->assertSame('OP', $picks[0]['role'], '空いているのはOPの枠');
        $this->assertSame('OPできる', $picks[0]['name']);
    }

    /**
     * ⚠ 必要ポジションが分からない案件（コンテンツ・規模が未入力）は、
     * 役割を決めずに人数だけ入れる。分からないのに勝手に役割を付けない。
     */
    public function test_without_a_template_the_role_is_left_blank(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $p = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1,
            'content_ids' => [], 'scale' => null, 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->create(['name' => '誰か', 'office' => '東京']);
        $this->canDo($s, ['SP']);
        $this->wish($s, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();
        $picks = collect($plan['projects'])->firstWhere('id', $p->id)['picks'];

        $this->assertCount(1, $picks);
        $this->assertSame('', $picks[0]['role'], '役割は空（あとで人が決める）');
    }


    /**
     * ⚠ MC は「どの規模までできるか」も見る（2026-09-09 baba要望
     * 「このMCさんは最近MCオーディション合格したから少人数の案件でMCにしたい」）。
     *
     * 空（未設定）＝制限なし＝今までどおり。値の決まりは App\Support\RoleScale が正本。
     */
    public function test_mc_scale_limits_who_can_take_the_mc_slot(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $this->requireRoles('CT-BIG', '大型', ['MC' => 1]);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1,
            'content_ids' => ['CT-BIG'], 'scale' => '大型', 'office' => '東京',
        ]);
        // MC はできるが「小型まで」の人＝大型案件のMC枠には入れない。
        $small = PersonFactory::new()->staff()->create([
            'name' => '小型までのMC', 'office' => '東京', 'mc_max_scale' => '小型',
        ]);
        $this->canDo($small, ['MC']);
        $this->wish($small, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();
        $picks = collect($plan['projects'])->first()['picks'];

        // 2026-09-15 baba「空き枠は空き枠でいい」＝入れられないなら人も入れない。
        $this->assertSame([], $picks ?? [], '大型のMC枠には入れないこと（空き枠のまま）');
    }

    /** 「大型まで」の人は、大型案件のMC枠に入れる。 */
    public function test_mc_scale_allows_the_bigger_ones(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $this->requireRoles('CT-BIG2', '大型', ['MC' => 1]);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1,
            'content_ids' => ['CT-BIG2'], 'scale' => '大型', 'office' => '東京',
        ]);
        $big = PersonFactory::new()->staff()->create([
            'name' => '大型OKのMC', 'office' => '東京', 'mc_max_scale' => '大型',
        ]);
        $this->canDo($big, ['MC']);
        $this->wish($big, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame('MC', collect($plan['projects'])->first()['picks'][0]['role']);
    }

    /** 未設定（空）の人は、今までどおりどの規模のMCにも入れる。 */
    public function test_mc_scale_is_optional(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $this->requireRoles('CT-BIG3', '大型', ['MC' => 1]);
        ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1,
            'content_ids' => ['CT-BIG3'], 'scale' => '大型', 'office' => '東京',
        ]);
        $any = PersonFactory::new()->staff()->create(['name' => '未設定のMC', 'office' => '東京']);
        $this->canDo($any, ['MC']);
        $this->wish($any, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();

        $this->assertSame('MC', collect($plan['projects'])->first()['picks'][0]['role']);
    }

    /**
     * 役割ができる人がいないときは、**その枠を空けたままにする**。
     *
     * ⚠ 決まりが2回変わっている。
     *   〜2026-09-08 … 空けたまま
     *   2026-09-09 … 担当を「未定」にして人だけ入れる（候補が残るのが気になったため）
     *   2026-09-15 … **空けたままに戻した**（baba「自動アサインの空き枠は空き枠でいい」）。
     *   人だけ入れると「埋まっている」ように見えて、アサイン担当が見落とすため。
     */
    public function test_unfillable_slot_is_left_empty(): void
    {
        $day = Carbon::today()->startOfMonth()->addDays(10);
        $this->requireRoles('CT-TEST', '中型', ['MC' => 1]);
        $p = ProjectFactory::new()->published()->create([
            'start_date' => $day->format('Y-m-d'), 'required_count' => 1,
            'content_ids' => ['CT-TEST'], 'scale' => '中型', 'office' => '東京',
        ]);
        $s = PersonFactory::new()->staff()->create(['name' => 'MCできない', 'office' => '東京']);
        $this->canDo($s, ['FC']);
        $this->wish($s, $day);

        $plan = (new MonthAutoAssign($day->format('Y-m')))->plan();
        $row = collect($plan['projects'])->firstWhere('id', $p->id);

        $this->assertSame([], $row['picks'] ?? [], 'MCができない人を入れてしまっている（空き枠は空けたまま）');
    }
}
