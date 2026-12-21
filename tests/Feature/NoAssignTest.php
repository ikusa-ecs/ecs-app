<?php

namespace Tests\Feature;

use App\Models\Project;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 「アサイン不要（IKUSAは運営に入らない）」（2026-10-09 baba要望・正本=Project::scopeNeedsAssign）。
 * 例：会場備え付けのBBQ。運営人数0で登録でき、人を入れる画面には出さない。案件一覧には残す。
 */
class NoAssignTest extends TestCase
{
    use RefreshDatabase;

    private function manager()
    {
        return PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
    }

    public function test_チェックすれば運営人数0で登録できる(): void
    {
        $this->actingAsPerson($this->manager())->post('/project-form', [
            'content_names' => 'BBQ', 'start_date' => '2026-11-01',
            'required_count' => '0', 'ikusa_count' => '0', 'no_assign' => '1', 'intent' => 'publish',
        ])->assertRedirectContains('/project-form?project=');

        $p = Project::firstOrFail();
        $this->assertTrue($p->no_assign);
        $this->assertSame(0, $p->required_count);
    }

    public function test_チェックしなければこれまでどおり0は弾く(): void
    {
        $this->actingAsPerson($this->manager())->post('/project-form', [
            'content_names' => 'BBQ', 'start_date' => '2026-11-01',
            'required_count' => '0', 'ikusa_count' => '0', 'intent' => 'publish',
        ])->assertSessionHasErrors('required_count');
        $this->assertSame(0, Project::count());
    }

    public function test_日別ボードには出ず案件一覧には出る(): void
    {
        $date = Carbon::today()->addDays(5)->format('Y-m-d');
        $bbq = ProjectFactory::new()->published()->create(['office' => '東京', 'start_date' => $date, 'no_assign' => true, 'project_name' => 'BBQ']);
        $normal = ProjectFactory::new()->published()->create(['office' => '東京', 'start_date' => $date]);
        $me = $this->manager();

        $ids = collect($this->actingAsPerson($me)->get('/assign')->assertOk()->viewData('boardCases'))->pluck('id')->all();
        $this->assertContains($normal->id, $ids);
        $this->assertNotContains($bbq->id, $ids);

        $this->assertSame([$normal->id], Project::query()->needsAssign()->pluck('id')->all());
        $this->assertStringContainsString($bbq->id, $this->actingAsPerson($me)->get('/projects?ym='.Carbon::parse($date)->format('Y-m'))->assertOk()->getContent());
    }

    /** 2026-12-17 小沼さん「社員がアサインされてるのに日別ボードに出ないのはこまる」。 */
    public function test_アサイン不要でも人が入っていれば日別ボードに出る(): void
    {
        $date = Carbon::today()->addDays(5)->format('Y-m-d');
        $me = $this->manager();
        $emp = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $withD = ProjectFactory::new()->published()->create(['office' => '東京', 'start_date' => $date, 'no_assign' => true, 'director_id' => $emp->id]);
        $withAsg = ProjectFactory::new()->published()->create(['office' => '東京', 'start_date' => $date, 'no_assign' => true]);
        \App\Models\Assignment::create(['project_id' => $withAsg->id, 'staff_id' => $emp->id, 'date' => $date, 'status' => '確定']);
        $onlyCancelled = ProjectFactory::new()->published()->create(['office' => '東京', 'start_date' => $date, 'no_assign' => true]);
        \App\Models\Assignment::create(['project_id' => $onlyCancelled->id, 'staff_id' => $emp->id, 'date' => $date, 'status' => 'キャンセル']);
        $empty = ProjectFactory::new()->published()->create(['office' => '東京', 'start_date' => $date, 'no_assign' => true]);

        $ids = collect($this->actingAsPerson($me)->get('/assign')->assertOk()->viewData('boardCases'))->pluck('id')->all();
        $this->assertContains($withD->id, $ids);
        $this->assertContains($withAsg->id, $ids);
        $this->assertNotContains($onlyCancelled->id, $ids);
        $this->assertNotContains($empty->id, $ids);
    }

    /** 2026-12-17 小沼さん「他拠点が自拠点では人がいらないからアサイン不要にしている場合もある」。 */
    public function test_ヘルプや巻き取りで受け取った拠点ではアサイン不要を見ない(): void
    {
        $date = Carbon::today()->addDays(5)->format('Y-m-d');
        $take = ProjectFactory::new()->published()->create(['office' => '名古屋', 'start_date' => $date, 'no_assign' => true]);
        \App\Models\ProjectShare::create(['project_id' => $take->id, 'office' => '東京', 'kind' => '巻き取り']);
        $help = ProjectFactory::new()->published()->create(['office' => '名古屋', 'start_date' => $date, 'no_assign' => true]);
        \App\Models\ProjectShare::create(['project_id' => $help->id, 'office' => '東京', 'kind' => 'ヘルプ']);
        $toOsaka = ProjectFactory::new()->published()->create(['office' => '名古屋', 'start_date' => $date, 'no_assign' => true]);
        \App\Models\ProjectShare::create(['project_id' => $toOsaka->id, 'office' => '大阪', 'kind' => 'ヘルプ']);

        $tokyo = collect($this->actingAsPerson($this->manager())->get('/assign?office=東京')->assertOk()->viewData('boardCases'))->pluck('id')->all();
        $this->assertContains($take->id, $tokyo);
        $this->assertContains($help->id, $tokyo);
        $this->assertNotContains($toOsaka->id, $tokyo);

        // 登録した名古屋のボードでは、これまでどおりアサイン不要は出さない。
        $nagoya = PersonFactory::new()->create(['permission' => 'manager', 'office' => '名古屋', 'must_onboard' => false]);
        $ids = collect($this->actingAsPerson($nagoya)->get('/assign?office=名古屋')->assertOk()->viewData('boardCases'))->pluck('id')->all();
        $this->assertNotContains($help->id, $ids);
        $this->assertNotContains($toOsaka->id, $ids);
    }
}
