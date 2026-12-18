<?php

namespace Tests\Feature;

use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ARENA場所貸しは音響をアリーナのものを使う＝作るときに音響が空なら「会場音響」（2026-12-18 小沼さん）。
 * 入口（案件登録・Salesforce受信箱・CSV取込）に関係なく、案件を作るときに入る。
 */
class ArenaDefaultAudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_ARENA場所貸しで音響が空なら会場音響になる(): void
    {
        $p = ProjectFactory::new()->create(['format' => 'ARENA場所貸し', 'audio_equipment' => null]);
        $this->assertSame('会場音響', $p->fresh()->audio_equipment);
    }

    public function test_選んである音響は変えない(): void
    {
        $p = ProjectFactory::new()->create(['format' => 'ARENA場所貸し', 'audio_equipment' => 'CLASSIC PRO中']);
        $this->assertSame('CLASSIC PRO中', $p->fresh()->audio_equipment);
    }

    public function test_ARENA以外は入れない・あとで空にしても戻さない(): void
    {
        $p = ProjectFactory::new()->create(['format' => 'イベント東(リアル)', 'audio_equipment' => null]);
        $this->assertNull($p->fresh()->audio_equipment);

        $arena = ProjectFactory::new()->create(['format' => 'ARENA場所貸し', 'audio_equipment' => null]);
        $arena->update(['audio_equipment' => null]);
        $this->assertNull($arena->fresh()->audio_equipment);
    }
}
