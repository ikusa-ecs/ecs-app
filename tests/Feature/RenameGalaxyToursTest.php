<?php

namespace Tests\Feature;

use App\Models\Content;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** AI研修 → ギャラクシーツアーズ（2026-12-22 小沼さん）。案件の名前も書きかえる。 */
class RenameGalaxyToursTest extends TestCase
{
    use RefreshDatabase;

    public function test_名前を変えて案件も書きかえる(): void
    {
        Content::firstOrCreate(['id' => 'CT-052'], ['content_name' => 'AI研修', 'is_physical' => false, 'active' => true]);
        $p = ProjectFactory::new()->create(['content_names' => ['AI研修', '謎パ']]);
        $q = ProjectFactory::new()->create(['content_names' => ['謎パ']]);

        (require database_path('migrations/2026_12_22_000002_rename_ai_training_to_galaxy_tours.php'))->up();

        $c = Content::find('CT-052');
        $this->assertSame('ギャラクシーツアーズ', $c->content_name);
        $this->assertSame('AI研修', $c->short_name);
        $this->assertSame('ギャラクシーツアーズ', $c->drive_service);
        $this->assertSame(['ギャラクシーツアーズ', '謎パ'], $p->fresh()->content_names);
        $this->assertSame(['謎パ'], $q->fresh()->content_names);
    }
}
