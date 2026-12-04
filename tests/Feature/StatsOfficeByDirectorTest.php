<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 集計（/stats）の拠点＝Dがいる拠点（運営している拠点）で数える（2026-12-04 小沼さん）。
 * ⚠ 巻き取りで他拠点が運営した案件（東→他拠点）は、登録が東京でも東京のイベント数に入れない。
 *   Dが未定なら今までどおり登録拠点。
 */
class StatsOfficeByDirectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_counts_in_directors_office(): void
    {
        $admin = PersonFactory::new()->create([
            'name' => '集計担当', 'permission' => 'admin', 'office' => '東京', 'must_onboard' => false, 'role' => 'employee',
        ]);
        $tokyoD = PersonFactory::new()->create(['name' => '東京のD', 'role' => 'employee', 'office' => '東京']);
        $nagoyaD = PersonFactory::new()->create(['name' => '名古屋のD', 'role' => 'employee', 'office' => '名古屋']);

        $date = Carbon::today()->startOfMonth()->toDateString();
        $base = ['start_date' => $date, 'status' => '未着手', 'office' => '東京'];
        ProjectFactory::new()->create($base + ['director_id' => $tokyoD->id]);    // 東京が運営
        ProjectFactory::new()->create($base + ['director_id' => $nagoyaD->id]);   // 東→名古屋の巻き取り
        ProjectFactory::new()->create($base + ['director_id' => null]);           // D未定＝登録拠点（東京）
        // D未定でも、名古屋が巻き取っていれば名古屋（他拠点のDはECSに入っていないことが多い）
        $taken = ProjectFactory::new()->create($base + ['director_id' => null]);
        \App\Models\ProjectShare::create(['project_id' => $taken->id, 'office' => '名古屋', 'kind' => '巻き取り']);

        $tokyo = $this->actingAsPerson($admin)->get('/stats?office=東京')->assertOk()->original->getData();
        $nagoya = $this->actingAsPerson($admin)->get('/stats?office=名古屋')->assertOk()->original->getData();

        $this->assertSame(2, $tokyo['totalEvents'], '他拠点が運営した案件が東京に数えられています。');
        $this->assertSame(2, $nagoya['totalEvents']);
    }
}
