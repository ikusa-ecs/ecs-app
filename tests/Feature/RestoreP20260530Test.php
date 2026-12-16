<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** P-2026-0530 を、まちがえた取込（2026-12-16）の前に戻すデータ直し。 */
class RestoreP20260530Test extends TestCase
{
    use RefreshDatabase;

    private function runFix(): void
    {
        (require database_path('migrations/2026_12_16_000001_restore_p2026_0530_after_wrong_import.php'))->up();
    }

    private function imported(): Project
    {
        return ProjectFactory::new()->create([
            'id' => 'P-2026-0530',
            'start_date' => '2026-01-21',
            'start_time' => '15:00',
            'guest_count' => 100,
            'team_count' => 8,
            'operation_place' => '三宮コンベンションセンター',
            'lodging' => '無',
            'ops_sheet_url' => '260121_格付けバトル_関西拠点_株式会社NTTデータMHIシステムズ様_運営シート_本多',
        ]);
    }

    public function test_項目と足した人を元に戻し_もとからいた人は残す(): void
    {
        $p = $this->imported();
        $added = PersonFactory::new()->create(['id' => 'S-901', 'name' => '菅井 遥']);
        $kept = PersonFactory::new()->create(['id' => 'S-902', 'name' => '福岡 太郎']);
        foreach ([$added, $kept] as $who) {
            Assignment::create(['project_id' => $p->id, 'staff_id' => $who->id, 'date' => '2026-01-21', 'role' => 'FC', 'status' => '確定']);
        }

        $this->runFix();

        $p->refresh();
        $this->assertSame('15:30', $p->start_time);
        $this->assertSame(115, $p->guest_count);
        $this->assertSame(3, $p->team_count);
        $this->assertSame('現地', $p->operation_place);
        $this->assertSame('全体管理シート_NTTデータMHIシステムズ様', $p->ops_sheet_url);
        $this->assertFalse(Assignment::where('staff_id', 'S-901')->exists(), '足した人が残っている');
        $this->assertTrue(Assignment::where('staff_id', 'S-902')->exists(), 'もとからいた人まで消えた');
    }

    public function test_そのあと直されていたら触らない(): void
    {
        $p = $this->imported();
        $p->update(['ops_sheet_url' => '人が直したURL']);

        $this->runFix();

        $this->assertSame(100, $p->fresh()->guest_count);
    }
}
