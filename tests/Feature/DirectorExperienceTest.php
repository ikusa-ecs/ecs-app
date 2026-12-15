<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Support\DirectorExperience;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 未経験の人をDにしようとしたら確かめる（2026-12-15 小沼さん）。正本＝App\Support\DirectorExperience。
 *
 * 「経験あり」＝①名簿の経験コンテンツ ②名簿のD経験コンテンツ ③実際に出た（役割は問わない）のどれか。
 * コンテンツが決まっていない案件は窓を出さない。
 * 画面（D決め・アサイン表・日別ボード・案件一覧・案件別アサイン）は、Dを保存する前に ecsConfirmDirector を呼ぶ。
 */
class DirectorExperienceTest extends TestCase
{
    use RefreshDatabase;

    private function project(array $names, array $extra = [])
    {
        return ProjectFactory::new()->create(['content_names' => $names, 'start_date' => '2027-01-20'] + $extra);
    }

    /** 一度も入ったことがない＝未経験。そのコンテンツ名が返る。 */
    public function test_never_in_content_is_inexperienced(): void
    {
        $p = PersonFactory::new()->create();
        $project = $this->project(['謎解き脱出']);

        $this->assertSame(['謎解き脱出'], DirectorExperience::inexperiencedContents($p, $project));
    }

    /** ① 名簿の「経験のあるコンテンツ」に入っていれば経験あり（スペースの違いは同じとみなす）。 */
    public function test_experienced_contents_counts(): void
    {
        $p = PersonFactory::new()->create(['experienced_contents' => ['謎解き　脱出']]);
        $project = $this->project(['謎解き脱出']);

        $this->assertFalse(DirectorExperience::isInexperienced($p, $project));
    }

    /** ② 名簿の「D経験のあるコンテンツ」でも経験あり。 */
    public function test_director_contents_counts(): void
    {
        $p = PersonFactory::new()->create(['director_contents' => ['謎解き脱出']]);
        $project = $this->project(['謎解き脱出']);

        $this->assertFalse(DirectorExperience::isInexperienced($p, $project));
    }

    /** ③ 実際に出たことがあれば（FCでも）経験あり。数え方は ExperienceCount（確定・過去）。 */
    public function test_past_confirmed_assignment_any_role_counts(): void
    {
        $p = PersonFactory::new()->create();
        $past = ProjectFactory::new()->create(['content_names' => ['謎解き脱出'], 'start_date' => '2026-01-10']);
        Assignment::create(['project_id' => $past->id, 'staff_id' => $p->id, 'date' => '2026-01-10', 'role' => 'FC', 'status' => '確定']);

        $this->assertFalse(DirectorExperience::isInexperienced($p, $this->project(['謎解き脱出'])));
    }

    /** 仮のアサイン（まだ出ていない扱い）は経験に数えない＝ExperienceCount と同じ。 */
    public function test_tentative_assignment_does_not_count(): void
    {
        $p = PersonFactory::new()->create();
        $past = ProjectFactory::new()->create(['content_names' => ['謎解き脱出'], 'start_date' => '2026-01-10']);
        Assignment::create(['project_id' => $past->id, 'staff_id' => $p->id, 'date' => '2026-01-10', 'role' => 'FC', 'status' => '仮']);

        $this->assertTrue(DirectorExperience::isInexperienced($p, $this->project(['謎解き脱出'])));
    }

    /** コンテンツが複数なら、未経験のものだけ返す。 */
    public function test_multiple_contents_lists_only_missing(): void
    {
        $p = PersonFactory::new()->create(['experienced_contents' => ['A']]);
        $project = $this->project(['A', 'B']);

        $this->assertSame(['B'], DirectorExperience::inexperiencedContents($p, $project));
    }

    /** コンテンツが決まっていない案件は未経験にしない（窓を出さない）。 */
    public function test_project_without_content_is_not_inexperienced(): void
    {
        $p = PersonFactory::new()->create();

        $this->assertFalse(DirectorExperience::isInexperienced($p, $this->project([])));
        $this->assertFalse(DirectorExperience::isInexperienced($p, $this->project(['未定'])));
    }

    /** 窓口は JSON で答える。 */
    public function test_endpoint_returns_json(): void
    {
        $me = PersonFactory::new()->create();
        $d = PersonFactory::new()->create(['name' => '山田']);
        $project = $this->project(['謎解き脱出']);

        $this->actingAsPerson($me)
            ->getJson('/director-experience?person=' . urlencode($d->id) . '&project=' . urlencode($project->id))
            ->assertOk()
            ->assertExactJson(['inexperienced' => true, 'contents' => ['謎解き脱出'], 'name' => '山田']);

        // 人や案件が見つからない＝止めない（未経験ではない）
        $this->actingAsPerson($me)
            ->getJson('/director-experience?person=NOPE&project=' . urlencode($project->id))
            ->assertOk()
            ->assertJson(['inexperienced' => false]);
    }

    /** スタッフは聞けない（社員以上の画面のための窓口）。 */
    public function test_endpoint_is_closed_for_staff(): void
    {
        $staff = PersonFactory::new()->staff()->create();
        $project = $this->project(['謎解き脱出']);

        $this->actingAsPerson($staff)
            ->get('/director-experience?person=' . urlencode($staff->id) . '&project=' . urlencode($project->id))
            ->assertRedirect('/staff-portal');
    }

    /** Dを決められる画面は、どれも保存の前に確かめる部品を呼んでいる（窓の部品そのものも頭に入っている）。 */
    public function test_screens_call_the_confirm_helper(): void
    {
        $manager = PersonFactory::new()->manager()->create();
        $project = $this->project(['謎解き脱出']);

        foreach ([
            '/assign-director',
            '/assign-sheet',
            '/assign',
            '/projects',
            '/project-assign?project=' . urlencode($project->id),
        ] as $url) {
            $html = $this->actingAsPerson($manager)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('window.ecsConfirmDirector = function', $html, $url . ' に窓の部品が入っていない');
            $this->assertStringContainsString('window.ecsConfirmDirector(', $html, $url . ' がDの保存前に確かめていない');
        }
    }
}
