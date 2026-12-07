<?php

namespace Tests\Feature;

use App\Models\ContentRoleRequirement;
use App\Models\Project;
use App\Support\PositionTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 必要ポジションの枠は、案件規模ではなく参加人数で決める（2026-12-07 小沼さん
 * 「中型でもお客様の人数で基本はアサインするから倍にしないでほしい」）。
 */
class PositionTemplateScaleTest extends TestCase
{
    use RefreshDatabase;

    private function req(string $scale, string $pos, int $n): void
    {
        ContentRoleRequirement::create(['content_id' => 'CT-R', 'scale' => $scale, 'position' => $pos, 'count' => $n]);
    }

    public function test_guest_count_decides_the_scale(): void
    {
        $this->req('小型', 'OP', 2);
        $this->req('中型', 'OP', 4);   // 中型＝2組

        // 規模は「中型」だが参加35名（～49名＝小型）→ 小型の枠。
        $p = new Project(['content_ids' => ['CT-R'], 'scale' => '中型', 'guest_count' => 35]);
        $this->assertSame('小型', PositionTemplate::scaleOf($p));
        $this->assertSame(['OP' => 2], PositionTemplate::of($p));

        // 参加人数が無ければ、書いてある規模のまま。
        $q = new Project(['content_ids' => ['CT-R'], 'scale' => '中型', 'guest_count' => null]);
        $this->assertSame(['OP' => 4], PositionTemplate::of($q));
    }
}
