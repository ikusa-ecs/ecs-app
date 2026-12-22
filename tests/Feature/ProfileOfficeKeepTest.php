<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\Person;
use App\Support\ProfileBasics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 停止した拠点の人がプロフィールを保存しても、事務所が空（＝東京）に変わらない（2026-12-22）。 */
class ProfileOfficeKeepTest extends TestCase
{
    use RefreshDatabase;

    public function test_stopped_office_is_kept_when_value_is_not_a_valid_choice(): void
    {
        Office::firstOrCreate(['name' => '東京'], ['active' => true, 'sort_order' => 1]);
        Office::firstOrCreate(['name' => '旧拠点'], ['active' => false, 'sort_order' => 99]);
        $p = new Person(['name' => 'A']);
        $p->office = '旧拠点';

        ProfileBasics::apply($p, ['office' => '']);
        $this->assertSame('旧拠点', $p->office);

        ProfileBasics::apply($p, ['office' => '存在しない']);
        $this->assertSame('旧拠点', $p->office);

        ProfileBasics::apply($p, ['office' => '東京']);
        $this->assertSame('東京', $p->office);
    }
}
