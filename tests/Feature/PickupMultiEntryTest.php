<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Assignment;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ピックアップ：2件以上エントリーしている人に色（2026-12-10 小沼さん）。
 * 色はエントリーで数えるので、候補者ごとに「本人がエントリーしたか（applied）」を渡す。
 * エントリーせずに入れたメンバーは applied=false（数えない）。
 */
class PickupMultiEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_entrants_carry_applied_flag(): void
    {
        $emp = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京']);
        $applied = PersonFactory::new()->staff()->create(['name' => 'エントリーした人', 'office' => '東京']);
        $direct = PersonFactory::new()->staff()->create(['name' => '直接入れた人', 'office' => '東京']);
        $date = Carbon::today()->addDays(3)->format('Y-m-d');
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'status' => '未着手']);
        Application::create(['staff_id' => $applied->id, 'project_id' => $p->id, 'intent' => '希望']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $direct->id, 'date' => $date, 'role' => 'OP', 'status' => '仮']);

        $cases = collect($this->actingAsPerson($emp)->get('/pickup')->assertOk()->original->getData()['pickupCases']);
        $ents = collect($cases->firstWhere('id', $p->id)['entrants'])->keyBy('id');

        $this->assertTrue($ents[$applied->id]['applied']);
        $this->assertFalse($ents[$direct->id]['applied']);
    }

    public function test_screen_has_entry_colors(): void
    {
        $emp = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京']);
        $html = $this->actingAsPerson($emp)->get('/pickup')->assertOk()->getContent();

        $this->assertStringContainsString('function entryMap()', $html);
        $this->assertStringContainsString('multi-entry', $html);
        $this->assertStringContainsString('multi-done', $html);
    }
}
