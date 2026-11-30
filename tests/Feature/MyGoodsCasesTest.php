<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Support\MyGoodsCases;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * マイページの「物品担当の案件」（2026-11-30 小沼さん）。
 *   ・自分が物品担当の、今日以降の案件だけ（終わった案件・キャンセル・他人の分は出さない）
 *   ・今日から2週間＝soon／それより先＝later
 *   ・自分がDではない／アサインされていない＝要注意（上に並ぶ）
 *   ・0件の人には枠ごと出さない
 */
class MyGoodsCasesTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $email)
    {
        return PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'office' => '東京', 'email' => $email]);
    }

    private function project($me, int $days, array $more = [])
    {
        return ProjectFactory::new()->create(array_merge([
            'office' => '東京',
            'start_date' => Carbon::today()->addDays($days)->format('Y-m-d'),
            'goods_owner_id' => $me->id,
        ], $more));
    }

    private function assign($p, $person, string $role): void
    {
        Assignment::create(['project_id' => $p->id, 'staff_id' => $person->id, 'date' => $p->start_date->format('Y-m-d'), 'role' => $role, 'status' => '確定']);
    }

    public function test_splits_by_two_weeks_and_marks_caution(): void
    {
        $me = $this->person('me@ikusa.co.jp');
        $other = $this->person('other@ikusa.co.jp');

        $mine = $this->project($me, 3, ['project_name' => '自分がDの案件', 'director_id' => $me->id]);
        $this->assign($mine, $me, 'D');
        $fc = $this->project($me, 5, ['project_name' => 'FCで入る案件', 'director_id' => $other->id]);
        $this->assign($fc, $me, 'FC');
        $none = $this->project($me, 13, ['project_name' => 'アサインなしの案件', 'director_id' => $other->id]);
        $far = $this->project($me, 14, ['project_name' => '2週間より先の案件', 'director_id' => $other->id]);

        // 出さないもの：終わった案件／キャンセル／他の人が物品担当。
        $this->project($me, -1, ['project_name' => '終わった案件']);
        $this->project($me, 2, ['project_name' => 'キャンセルの案件', 'is_cancelled' => true]);
        $this->project($other, 2, ['project_name' => '他人の案件']);

        $g = MyGoodsCases::for($me);

        // 要注意が上・そのあと日付が近い順。
        $this->assertSame([$fc->id, $none->id, $mine->id], array_column($g['soon'], 'id'));
        $this->assertSame(['自分はDではない', 'アサインされていない', ''], array_column($g['soon'], 'caution'));
        $this->assertSame(['FC', '', 'D'], array_column($g['soon'], 'my_role'));
        $this->assertSame([$far->id], array_column($g['later'], 'id'));
        $this->assertSame(14, $g['later'][0]['days_left']);
    }

    public function test_mypage_shows_the_box_only_for_goods_owners(): void
    {
        $me = $this->person('me@ikusa.co.jp');
        $other = $this->person('other@ikusa.co.jp');
        $this->project($me, 4, ['project_name' => '物品だけ担当の案件', 'director_id' => $other->id]);
        $this->project($me, 30, ['project_name' => '来月の案件', 'director_id' => $other->id]);

        $this->actingAsPerson($me)->get('/mypage')->assertOk()
            ->assertSee('物品担当の案件')
            ->assertSee('要注意 2件')
            ->assertSee('要注意：アサインされていない')
            ->assertSee('それより先の一覧を見る（1件・うち要注意 1件）');

        // 物品担当が1件も無い人には、枠ごと出さない。
        $this->actingAsPerson($other)->get('/mypage')->assertOk()->assertDontSee('id="myGoods"', false);
    }
}
