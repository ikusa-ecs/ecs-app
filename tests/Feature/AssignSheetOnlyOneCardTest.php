<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * アサイン表：保存したあとは、さわった案件のカード1枚だけ取り直す（?only=案件ID・2026-12-17 小沼さん「保存したら重い」）。
 * 番号（No.）は月の中の並びのまま。その月に無い案件なら0枚（画面側が月まるごとに戻す）。
 */
class AssignSheetOnlyOneCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_onlyでカード1枚だけ・番号は月の並びのまま(): void
    {
        $day = Carbon::today()->addMonth()->startOfMonth()->addDays(9);
        $month = $day->format('Y-m');
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $mk = fn (string $name, string $time) => ProjectFactory::new()->create([
            'office' => '東京', 'project_name' => $name, 'start_date' => $day->format('Y-m-d'), 'start_time' => $time,
        ]);
        $mk('いちまいめテスト', '8:00');
        $second = $mk('にまいめテスト', '9:00');
        $mk('さんまいめテスト', '10:00');

        $html = $this->actingAsPerson($me)
            ->get('/assign-sheet?month='.$month.'&only='.$second->id)
            ->assertOk()
            ->assertSee('にまいめテスト')
            ->assertDontSee('いちまいめテスト')
            ->assertDontSee('さんまいめテスト')
            ->getContent();
        $this->assertSame(1, substr_count($html, 'class="acard"'));
        $this->assertStringContainsString('data-no="2"', $html);   // 月の中では2番目

        // ふだんの表示は今までどおり3枚。
        $all = $this->actingAsPerson($me)->get('/assign-sheet?month='.$month)->assertOk()->getContent();
        $this->assertSame(3, substr_count($all, 'class="acard"'));
    }

    public function test_その月に無い案件はカード0枚(): void
    {
        $day = Carbon::today()->addMonth()->startOfMonth()->addDays(9);
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        ProjectFactory::new()->create(['office' => '東京', 'project_name' => 'こんげつテスト', 'start_date' => $day->format('Y-m-d')]);
        $other = ProjectFactory::new()->create(['office' => '東京', 'project_name' => 'らいげつテスト', 'start_date' => $day->copy()->addMonth()->format('Y-m-d')]);

        $html = $this->actingAsPerson($me)
            ->get('/assign-sheet?month='.$day->format('Y-m').'&only='.$other->id)
            ->assertOk()
            ->getContent();
        $this->assertSame(0, substr_count($html, 'class="acard"'));
    }
}
