<?php

namespace Tests\Feature;

use App\Models\Content;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** BOSAI TRIAL をマスタに足す（2026-12-22 小沼さん）。 */
class AddBosaiTrialTest extends TestCase
{
    use RefreshDatabase;

    public function test_次のIDで足して二度目は増やさない(): void
    {
        Content::where('content_name', 'BOSAI TRIAL')->delete();
        Content::firstOrCreate(['id' => 'CT-998'], ['content_name' => 'てすと', 'is_physical' => true, 'active' => true]);
        $m = require database_path('migrations/2026_12_22_000005_add_bosai_trial_content.php');
        $m->up();
        $m->up();

        $c = Content::where('content_name', 'BOSAI TRIAL')->get();
        $this->assertCount(1, $c);
        $this->assertSame('CT-999', $c[0]->id);
        $this->assertSame('防災トライアル', $c[0]->short_name);
        $this->assertSame('BOSAI TRIAL', $c[0]->drive_service);
        $this->assertTrue((bool) $c[0]->active);
    }
}
