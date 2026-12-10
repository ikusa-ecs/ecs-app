<?php

namespace Tests\Feature;

use App\Models\Assignment;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * アサイン表でも兼任（サブ役割・role2）を選べる（2026-12-10 小沼さん）。
 *
 * ・保存先は assignments.role2＝日別ボード・案件別アサイン・ピックアップの「＋兼任」と同じ欄。
 * ・見るときは役割の下に「兼OP」、✎編集では選ぶ欄。補ったD行（アサインの行が無い）には選ぶ欄を出さない。
 */
class AssignSheetRole2Test extends TestCase
{
    use RefreshDatabase;

    public function test_兼任が表示され選ぶ欄で選ばれている(): void
    {
        $date = Carbon::today()->addDays(5)->format('Y-m-d');
        $manager = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'scale' => '中型']);
        $emp = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $emp->id, 'date' => $date, 'role' => 'D', 'role2' => 'OP', 'status' => '確定']);

        $html = $this->actingAsPerson($manager)
            ->get('/assign-sheet?month='.Carbon::parse($date)->format('Y-m'))
            ->assertOk()->getContent();

        $this->assertStringContainsString('<span class="m-kenin">兼OP</span>', $html);
        $this->assertStringContainsString("ecsSheetSave(this,'role2',this.value)", $html);
        $this->assertMatchesRegularExpression('/<option value="OP"\s+selected\s*>兼OP<\/option>/', $html);
    }

    public function test_写しだけのD行には兼任の選ぶ欄を出さない(): void
    {
        $date = Carbon::today()->addDays(5)->format('Y-m-d');
        $manager = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $dir = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'scale' => '中型', 'director_id' => $dir->id]);

        $html = $this->actingAsPerson($manager)
            ->get('/assign-sheet?month='.Carbon::parse($date)->format('Y-m'))
            ->assertOk()->getContent();

        $this->assertStringNotContainsString('class="m-edit m-role2"', $html);
    }

    public function test_アサイン表と同じ保存で兼任を付けたり外したりできる(): void
    {
        $date = Carbon::today()->addDays(5)->format('Y-m-d');
        $manager = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'scale' => '中型']);
        $emp = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $emp->id, 'date' => $date, 'role' => 'D', 'note' => '軍師', 'status' => '確定']);

        $this->actingAsPerson($manager)->postJson('/entries/assign', [
            'project_id' => $p->id, 'staff_id' => $emp->id, 'action' => 'assign', 'status' => '確定', 'role2' => 'OP',
        ])->assertOk()->assertJson(['ok' => true]);
        $a = Assignment::where('project_id', $p->id)->where('staff_id', $emp->id)->first();
        $this->assertSame('OP', $a->role2);
        $this->assertSame('D', $a->role);       // 主役割はそのまま
        $this->assertSame('軍師', $a->note);    // 担当も消えない

        $this->actingAsPerson($manager)->postJson('/entries/assign', [
            'project_id' => $p->id, 'staff_id' => $emp->id, 'action' => 'assign', 'status' => '確定', 'role2' => '',
        ])->assertOk();
        $this->assertNull($a->fresh()->role2);
    }
}
