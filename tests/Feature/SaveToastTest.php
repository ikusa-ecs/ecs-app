<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 保存の結果を画面の下に必ず出す（partials/save_toast・2026-12-15 小沼さん
 * 「ボタンを押したら、保存しましたか、エラー（理由）で保存できていませんにしてほしい」）。
 * 外す・入れ忘れると、下の方で押したときに結果が見えず「押せない」と思われる。
 */
class SaveToastTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_invoice_shows_saved_and_not_saved_with_reason(): void
    {
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京']);

        // 保存できなかった＝理由つき
        $this->actingAsPerson($me)->from('/staff/invoice?ym=2026-11')->followingRedirects()
            ->post('/staff/invoice/item', ['ym' => '2026-11', 'label' => 'テスト', 'qty' => '0', 'unit' => '回', 'unit_price' => '100', 'tax_type' => '10'])
            ->assertOk()->assertSee('id="ecsToast"', false)->assertSee('err = '.json_encode(['数量は0.01以上の数値にしてください。']), false);

        // 保存できた
        $this->actingAsPerson($me)->followingRedirects()
            ->post('/staff/invoice/item', ['ym' => '2026-11', 'label' => 'テスト', 'qty' => '1', 'unit' => '回', 'unit_price' => '100', 'tax_type' => '10'])
            ->assertOk()->assertSee('var ok = '.json_encode('品目を足しました。'), false);
    }

    public function test_toast_is_on_the_common_frame_and_staff_screens(): void
    {
        foreach (['layouts/app', 'staff_invoice', 'staff_portal', 'staff_billing_profile', 'onboarding', 'assign_wishlist', 'projects_agg'] as $v) {
            $this->assertStringContainsString("@include('partials.save_toast')", file_get_contents(resource_path('views/'.$v.'.blade.php')), $v.' に保存の知らせが無い');
        }
    }
}
