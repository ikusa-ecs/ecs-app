<?php

namespace Tests\Feature;

use App\Models\Content;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** オリジナルWS → オリジナルワークショップに1つにまとめる（2026-12-22 小沼さん）。 */
class MergeOriginalWsTest extends TestCase
{
    use RefreshDatabase;

    public function test_案件を書きかえて古いほうは使わないにする(): void
    {
        Content::firstOrCreate(['id' => 'CT-201'], ['content_name' => 'オリジナルWS', 'is_physical' => true, 'active' => true]);
        Content::firstOrCreate(['id' => 'CT-228'], ['content_name' => 'オリジナルワークショップ', 'is_physical' => true, 'active' => true]);
        $p = ProjectFactory::new()->create(['content_names' => ['オリジナルWS', '謎パ'], 'content_ids' => ['CT-201', 'CT-001']]);
        $q = ProjectFactory::new()->create(['content_names' => ['戦国WS'], 'content_ids' => ['CT-999']]);

        (require database_path('migrations/2026_12_22_000004_merge_original_ws.php'))->up();

        $this->assertSame(['オリジナルワークショップ', '謎パ'], $p->fresh()->content_names);
        $this->assertSame(['CT-228', 'CT-001'], $p->fresh()->content_ids);
        $this->assertSame(['戦国WS'], $q->fresh()->content_names);
        $this->assertFalse((bool) Content::find('CT-201')->active);
        $this->assertTrue((bool) Content::find('CT-228')->active);
    }
}
