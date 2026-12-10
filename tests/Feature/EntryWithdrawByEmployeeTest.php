<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Assignment;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 社員がスタッフのエントリーを外す（POST /entries/withdraw・2026-12-10 小沼さん）。
 * 入れなくなったのに本人がスタッフ画面で外していない人を、エントリー一覧から片づけるため。
 */
class EntryWithdrawByEmployeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_removes_only_that_entry_and_keeps_assignment(): void
    {
        $emp = PersonFactory::new()->create();
        $p = ProjectFactory::new()->create(['start_date' => '2026-12-20']);
        $a = PersonFactory::new()->staff()->create();
        $b = PersonFactory::new()->staff()->create();
        Application::create(['staff_id' => $a->id, 'project_id' => $p->id, 'intent' => '希望']);
        Application::create(['staff_id' => $b->id, 'project_id' => $p->id, 'intent' => '希望']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $a->id, 'date' => '2026-12-20', 'role' => 'FC', 'status' => '仮']);

        $this->actingAsPerson($emp)->postJson('/entries/withdraw', ['project_id' => $p->id, 'staff_id' => $a->id])
            ->assertOk()->assertJson(['ok' => true, 'withdrawn' => true]);

        // A のエントリーだけ消え、B のエントリーと A のアサインは残る。
        $this->assertFalse(Application::where('project_id', $p->id)->where('staff_id', $a->id)->exists());
        $this->assertTrue(Application::where('project_id', $p->id)->where('staff_id', $b->id)->exists());
        $this->assertTrue(Assignment::where('project_id', $p->id)->where('staff_id', $a->id)->exists());
    }

    public function test_staff_cannot_withdraw_others_entry(): void
    {
        $p = ProjectFactory::new()->create(['start_date' => '2026-12-20']);
        $a = PersonFactory::new()->staff()->create();
        $b = PersonFactory::new()->staff()->create();
        Application::create(['staff_id' => $a->id, 'project_id' => $p->id, 'intent' => '希望']);

        $res = $this->actingAsPerson($b)->postJson('/entries/withdraw', ['project_id' => $p->id, 'staff_id' => $a->id]);
        $this->assertContains($res->status(), [302, 403]);
        $this->assertTrue(Application::where('project_id', $p->id)->where('staff_id', $a->id)->exists());
    }
}
