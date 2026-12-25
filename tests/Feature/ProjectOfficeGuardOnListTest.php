<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Project;
use App\Models\ProjectShare;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 案件一覧の「削除・アーカイブ・ケータリング」の拠点チェック（2026-12-25 小沼さん「調べて直す」）。
 *
 * キャンセルやセルの保存には App\Support\ProjectAccess の確認があったのに、この3つだけ抜けていて、
 * 案件IDを直接送れば、一般社員でも他拠点の案件を消したり隠したりできた。
 * ⚠ 案件の編集画面の保存（POST /project-form）は、他拠点の案件でも社員が直せるまま（同日 小沼さん決定）。
 */
class ProjectOfficeGuardOnListTest extends TestCase
{
    use RefreshDatabase;

    private function me(string $permission = 'employee', string $office = '東京')
    {
        return PersonFactory::new()->create(['office' => $office, 'permission' => $permission]);
    }

    private function job(string $office = '大阪'): Project
    {
        return ProjectFactory::new()->create(['office' => $office, 'is_archived' => false, 'catering' => null]);
    }

    public function test_employee_cannot_delete_other_office_project(): void
    {
        $job = $this->job();
        $staff = PersonFactory::new()->staff()->create(['office' => '大阪']);
        Assignment::create(['project_id' => $job->id, 'staff_id' => $staff->id, 'date' => $job->start_date, 'role' => 'OP', 'status' => '確定']);

        $this->actingAsPerson($this->me())->post('/projects/'.$job->id.'/delete')
            ->assertRedirect('/projects')
            ->assertSessionHas('status', fn ($m) => str_contains($m, '他の拠点の案件'));

        $this->assertNotNull(Project::find($job->id), '他拠点の案件が消えた');
        $this->assertSame(1, Assignment::where('project_id', $job->id)->count(), 'アサインが消えた');
    }

    public function test_employee_cannot_archive_other_office_project(): void
    {
        $job = $this->job();

        $this->actingAsPerson($this->me())->postJson('/projects/archive', ['id' => $job->id, 'archived' => true])
            ->assertStatus(403)->assertJsonPath('ok', false);

        $this->assertFalse((bool) $job->fresh()->is_archived);
    }

    public function test_employee_cannot_change_catering_of_other_office_project(): void
    {
        $job = $this->job();

        $this->actingAsPerson($this->me())->postJson('/projects/catering', ['id' => $job->id, 'catering' => '有'])
            ->assertStatus(403)->assertJsonPath('ok', false);

        $this->assertNull($job->fresh()->catering);
    }

    /** 自分の拠点・東北（東京の一部）・共有された案件・管理者は、これまでどおり使える。 */
    public function test_allowed_people_can_still_use_all_three(): void
    {
        $shared = $this->job();
        ProjectShare::create(['project_id' => $shared->id, 'office' => '東京', 'kind' => 'ヘルプ']);

        foreach ([
            '自拠点' => [$this->me(), $this->job('東京')],
            '東北' => [$this->me(), $this->job('東北')],
            '共有' => [$this->me(), $shared],
            '管理者' => [$this->me('manager'), $this->job()],
        ] as $case => [$me, $job]) {
            $this->actingAsPerson($me);
            $this->postJson('/projects/catering', ['id' => $job->id, 'catering' => '有'])->assertOk();
            $this->postJson('/projects/archive', ['id' => $job->id, 'archived' => true])->assertOk();
            $this->assertSame('有', $job->fresh()->catering, $case);
            $this->assertTrue((bool) $job->fresh()->is_archived, $case);

            $this->post('/projects/'.$job->id.'/delete')->assertRedirect('/projects');
            $this->assertNull(Project::find($job->id), $case);
        }
    }
}
