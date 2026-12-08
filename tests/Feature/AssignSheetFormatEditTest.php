<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * アサイン表の印から実施形態を選び直せる（2026-12-09 小沼さん要望「ロング→リアルロングにすぐ変えたい」）。
 * 選べるのは ProjectFormats::ALL だけ。
 */
class AssignSheetFormatEditTest extends TestCase
{
    use RefreshDatabase;

    private function save(string $value, $project)
    {
        return $this->post('/assign-sheet/project', [
            'project_id' => $project->id, 'field' => 'format', 'value' => $value,
        ]);
    }

    public function test_format_can_be_changed_cleared_and_rejects_unknown(): void
    {
        $this->actingAsPerson(PersonFactory::new()->create([
            'id' => 'E-001', 'role' => 'employee', 'permission' => 'manager', 'office' => '東京', 'must_onboard' => false,
        ]));
        $project = ProjectFactory::new()->create(['office' => '東京', 'format' => 'リアル']);

        $this->save('リアルロング', $project)->assertOk();
        $this->assertSame('リアルロング', $project->fresh()->format);

        $this->save('ロングっぽい何か', $project)->assertStatus(422);
        $this->assertSame('リアルロング', $project->fresh()->format, '一覧に無い値は入らない');

        $this->save('', $project)->assertOk();
        $this->assertNull($project->fresh()->format);
    }
}
