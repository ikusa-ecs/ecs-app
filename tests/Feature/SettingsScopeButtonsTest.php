<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 共通設定の上の［全拠点共通］［東京］［大阪］…のボタン（2026-12-21 小沼さん「集計ダッシュボードみたいに」）。
 * 出し分けはブラウザ（CSS）でするので、ここでは「仕分けの印が付いているか」を見張る。
 */
class SettingsScopeButtonsTest extends TestCase
{
    use RefreshDatabase;

    public function test_buttons_and_parts_are_marked(): void
    {
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);

        $html = $this->actingAsPerson($admin)->get('/settings?scope=common')->assertOk()->getContent();

        // ボタンの置き場所と、モードの切り替え（?scope=common）
        $this->assertStringContainsString('id="setOfficeBtns"', $html);
        $this->assertStringContainsString("get('scope') === 'common'", $html);
        $this->assertStringContainsString('/settings?scope=common', $html);

        // 危険日：①拠点／②全拠点 に分けてある
        $this->assertStringContainsString('<div data-set-part="office">', $html);
        $this->assertStringContainsString('<div data-set-part="common">', $html);

        // チャットワーク：拠点ごとのメンション行は office、部屋の欄・共通のメンションは common
        $this->assertStringContainsString('class="cw-ment" data-set-part="office"', $html);
        $this->assertStringContainsString('class="cw-ment" data-set-part="common"', $html);
        $this->assertStringContainsString('<div class="set-control" data-set-part="common">', $html);
    }

    /** 拠点のボタンで開いても、今までどおりその拠点の値が入る。 */
    public function test_office_button_still_selects_office(): void
    {
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);

        $this->actingAsPerson($admin)->get('/settings?office=' . urlencode('大阪'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="office" value="大阪">', false);
    }
}
