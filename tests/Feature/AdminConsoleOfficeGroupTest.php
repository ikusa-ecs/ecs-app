<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Administrator画面「権限の変更」は拠点ごとに分けて並べる（2026-12-02 小沼さん）。
 * 並び＝拠点マスタの順（東京が名古屋より先）。拠点が空の人は東京に入る。マスタに無い拠点の人も消えない。
 */
class AdminConsoleOfficeGroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_拠点ごとに分けて並ぶ(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'admin', 'office' => '東京', 'must_onboard' => false]);
        PersonFactory::new()->create(['role' => 'employee', 'office' => '名古屋', 'name' => '名古屋の人']);
        PersonFactory::new()->create(['role' => 'employee', 'office' => null, 'name' => '拠点なしの人']);
        PersonFactory::new()->create(['role' => 'employee', 'office' => '幻の拠点', 'name' => 'マスタ外の人']);

        $res = $this->actingAsPerson($me)->get('/admin-console?office=all')->assertOk();

        $groups = $res->viewData('employeeGroups');
        $keys = array_keys($groups);
        $this->assertLessThan(array_search('名古屋', $keys), array_search('東京', $keys), '東京が名古屋より先');
        $this->assertSame('幻の拠点', end($keys), 'マスタに無い拠点は最後');
        $this->assertContains('拠点なしの人', $groups['東京']->pluck('name')->all(), '拠点が空の人は東京');
        $this->assertSame($res->viewData('employees')->count(), collect($groups)->sum(fn ($g) => $g->count()), 'だれも消えない');
        $res->assertSee('🏢 名古屋', false);
    }

    /** イベプラをまとめて管理者に：上げるのは在籍中のイベプラの「社員」だけ。ほかは触らない。 */
    public function test_イベプラをまとめて管理者にする(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'admin', 'office' => '東京', 'department' => 'イベプラ', 'must_onboard' => false]);
        $up = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'department' => 'イベプラ']);
        $kenmu = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'department' => 'セールス', 'departments' => ['イベプラ']]);
        $sales = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'department' => 'セールス']);
        $retired = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'department' => 'イベプラ', 'active' => false]);
        $staff = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'department' => 'イベプラ']);

        $this->actingAsPerson($me)->get('/admin-console?office=all')->assertSee('イベプラをまとめて管理者にする（全拠点・2名）', false);

        // 管理者は押せない
        $mgr = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'manager']);
        $this->actingAsPerson($mgr)->post('/admin-console/permission/promote-evepla')->assertForbidden();
        $this->assertSame('employee', $up->fresh()->permission);

        $this->actingAsPerson($me)->post('/admin-console/permission/promote-evepla', ['office' => 'all'])->assertSessionHas('admin_status');

        $this->assertSame('manager', $up->fresh()->permission);
        $this->assertSame('manager', $kenmu->fresh()->permission, '兼務のイベプラも上げる');
        $this->assertSame('employee', $sales->fresh()->permission, 'イベプラ以外は触らない');
        $this->assertSame('employee', $retired->fresh()->permission, '退職した人は触らない');
        $this->assertSame('staff', $staff->fresh()->permission, 'スタッフは触らない');
        $this->assertSame('admin', $me->fresh()->permission, 'Administratorは下げない');
    }

    /** 表示する拠点で絞れる。はじめは自分の拠点。まとめて管理者も、見ている拠点の人だけ。 */
    public function test_表示する拠点で絞れて_まとめて管理者も見ている拠点だけ(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'admin', 'office' => '東京', 'must_onboard' => false]);
        $tokyo = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'office' => '東京', 'department' => 'イベプラ']);
        $nagoya = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'office' => '名古屋', 'department' => 'イベプラ']);

        $first = $this->actingAsPerson($me)->get('/admin-console')->assertOk()->assertSee('表示する拠点', false);
        $this->assertSame(['東京'], array_keys($first->viewData('employeeGroups')), 'はじめは自分の拠点');

        $n = $this->actingAsPerson($me)->get('/admin-console?office='.urlencode('名古屋'))->assertOk();
        $this->assertSame(['名古屋'], array_keys($n->viewData('employeeGroups')));
        $n->assertSee('イベプラをまとめて管理者にする（名古屋・1名）', false);

        $this->actingAsPerson($me)->post('/admin-console/permission/promote-evepla', ['office' => '名古屋']);
        $this->assertSame('manager', $nagoya->fresh()->permission);
        $this->assertSame('employee', $tokyo->fresh()->permission, '見ていない拠点の人は変えない');
    }
}
