<?php

namespace Tests\Feature;

use App\Models\Assignment;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 案件別アサイン（/project-assign）に、入っている社員と「巡回 合計」が出るか（2026-12-07 小沼さん）。
 */
class ProjectAssignEmployeesTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_employee_and_patrol_total_are_shown(): void
    {
        $me = PersonFactory::new()->create();
        $emp = PersonFactory::new()->create(['name' => '社員花子']);
        $project = ProjectFactory::new()->create(['start_date' => '2026-12-20', 'team_count' => 20]);
        Assignment::create([
            'project_id' => $project->id, 'staff_id' => $emp->id, 'date' => '2026-12-20',
            'role' => 'D', 'status' => '確定', 'patrol' => 4,
        ]);

        $res = $this->actingAsPerson($me)->get('/project-assign?project=' . urlencode($project->id));

        $res->assertOk();
        $res->assertSee('社員花子(D)', false);
        $res->assertSee('id="patrolWrap" data-teams="20" data-base="4"', false);
        // 社員も人数に入る＝必要人数から引く（派遣と同じ）。
        $res->assertSee('data-emp="1"', false);
        $res->assertSee('うち社員 1名＝選ぶのは残り', false);
    }
}
