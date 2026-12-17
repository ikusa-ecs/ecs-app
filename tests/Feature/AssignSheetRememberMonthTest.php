<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * アサイン表：月を指定せずに開いたら、このログインで最後に見ていた月に戻す（2026-12-17 小沼さん「今月に戻っちゃう」）。
 */
class AssignSheetRememberMonthTest extends TestCase
{
    use RefreshDatabase;

    public function test_最後に見ていた月に戻る・覚えていなければ今月以降の最初の月(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $thisMonth = Carbon::today()->startOfMonth()->addDays(9);
        $later = Carbon::today()->addMonths(2)->startOfMonth()->addDays(9);
        ProjectFactory::new()->create(['office' => '東京', 'project_name' => 'こんげつの案件', 'start_date' => $thisMonth->format('Y-m-d')]);
        ProjectFactory::new()->create(['office' => '東京', 'project_name' => 'さきの月の案件', 'start_date' => $later->format('Y-m-d')]);

        // はじめて開く＝今月。
        $this->actingAsPerson($me)->get('/assign-sheet')->assertOk()
            ->assertSee('こんげつの案件')->assertDontSee('さきの月の案件');

        // 先の月を選ぶ → 月を指定せずに開き直しても、その月のまま。
        $this->get('/assign-sheet?month='.$later->format('Y-m'))->assertOk()->assertSee('さきの月の案件');
        $this->get('/assign-sheet')->assertOk()
            ->assertSee('さきの月の案件')->assertDontSee('こんげつの案件');

        // 今月を選び直せば、今月を覚え直す。
        $this->get('/assign-sheet?month='.$thisMonth->format('Y-m'))->assertOk();
        $this->get('/assign-sheet')->assertOk()->assertSee('こんげつの案件');
    }
}
