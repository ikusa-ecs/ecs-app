<?php

namespace Tests\Feature;

use App\Support\OfficeOptions;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 拠点ごとの選択肢（集合形式・音響機材・移動車両・運営場所）。2026-08-21 baba要望。
 *
 * 9月から東京・名古屋の2拠点で使い始めるため、東京にしか無いもの（大住・広宣・IKUSAカー）が
 * 他拠点で出ないようにする。まだ設定していない拠点は東京と同じ（既定）が出る＝すぐ使い始められる。
 */
class OfficeOptionsTest extends TestCase
{
    use RefreshDatabase;

    /** 未設定の拠点は既定（＝これまで画面に直書きしていた内容）が出る。 */
    public function test_unset_office_falls_back_to_defaults(): void
    {
        $this->assertSame(OfficeOptions::DEFAULTS['transport'], OfficeOptions::get('名古屋', 'transport'));
        $this->assertContains('大住', OfficeOptions::get('名古屋', 'assembly_type'));
    }

    /** 拠点ごとに書き換えられる。書き換えた拠点だけが変わる。 */
    public function test_saving_changes_only_that_office(): void
    {
        OfficeOptions::put('名古屋', 'transport', "電車\nレンタカー");

        // 「車不要」はマスタに無くても必ず足す（OfficeOptions::ALWAYS・12/3）
        $this->assertSame(['電車', 'レンタカー', '車不要'], OfficeOptions::get('名古屋', 'transport'));
        OfficeOptions::put('名古屋', 'audio_equipment', "サンワ");
        $this->assertSame(['サンワ'], OfficeOptions::get('名古屋', 'audio_equipment'), '音響には足さない');
        $this->assertSame(OfficeOptions::DEFAULTS['transport'], OfficeOptions::get('東京', 'transport'));
    }

    /** 空行・前後の空白・重複は落として保存する。 */
    public function test_text_is_cleaned_up(): void
    {
        OfficeOptions::put('名古屋', 'assembly_type', "  会場現地  \n\n駅\n駅\n");

        $this->assertSame(['会場現地', '駅'], OfficeOptions::get('名古屋', 'assembly_type'));
    }

    /** 運営場所には、ほかの拠点への「○○依頼」が自動で足される。 */
    public function test_operation_places_add_other_offices(): void
    {
        $list = OfficeOptions::operationPlaces('東京', ['東京', '名古屋', '札幌']);

        $this->assertContains('現地', $list);
        $this->assertContains('名古屋依頼', $list);
        $this->assertContains('札幌依頼', $list);
        $this->assertNotContains('東京依頼', $list, '自分の拠点への依頼は出さない');
    }

    /** マスタ管理から保存できる（管理者以上）。 */
    public function test_master_screen_can_save(): void
    {
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);

        $this->actingAsPerson($admin)
            ->post('/masters/office-options', [
                'office' => '名古屋',
                'kinds'  => [
                    'assembly_type'   => "会場現地\n駅",
                    'audio_equipment' => '会場音響',
                    'transport'       => '電車',
                    'operation_place' => '現地',
                ],
            ])
            ->assertRedirect('/settings?office=' . urlencode('名古屋') . '#office-options');   // 12/21〜 画面は共通設定

        $this->assertSame(['会場現地', '駅'], OfficeOptions::get('名古屋', 'assembly_type'));
    }

    /** 共通設定に、上の拠点の切り替えで選んだ拠点の選択肢だけ出る（2026-12-21 小沼さん）。 */
    public function test_settings_shows_options_of_selected_office(): void
    {
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);
        OfficeOptions::put('大阪', 'audio_equipment', "ALTO\nCUBE");

        $this->actingAsPerson($admin)->get('/settings?office=' . urlencode('大阪'))
            ->assertOk()
            ->assertSee('id="office-options"', false)
            ->assertSee('<input type="hidden" name="office" value="大阪">', false)
            ->assertSee("ALTO\nCUBE</textarea>", false);

        // 東京に切り替えたら東京（既定）の一覧。大阪の一覧は出ない。
        $this->actingAsPerson($admin)->get('/settings?office=' . urlencode('東京'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="office" value="東京">', false)
            ->assertDontSee("ALTO\nCUBE</textarea>", false);
    }

    /** マスタ管理には、共通設定へ移ったことと入口だけ出る。 */
    public function test_masters_points_to_settings(): void
    {
        $admin = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);

        $this->actingAsPerson($admin)->get('/masters')
            ->assertOk()
            ->assertSee('共通設定で開く', false)
            ->assertDontSee('action="/masters/office-options"', false);
    }

    /** 案件登録画面に、全拠点ぶんの選択肢が渡っている。 */
    public function test_project_form_receives_the_map(): void
    {
        $emp = PersonFactory::new()->create(['office' => '東京']);

        $this->actingAsPerson($emp)->get('/project-form')
            ->assertOk()
            ->assertSee('ECS_OFFICE_OPTIONS');
    }

    /**
     * 案件一覧にも、全拠点ぶんの選択肢が渡っている（2026-08-27）。
     * この画面だけ選択肢を直書きしていて、マスタ管理で拠点ごとに変えても反映されなかった。
     * 直書きに戻したらここで落ちる。
     */
    public function test_project_list_receives_the_map(): void
    {
        OfficeOptions::put('東京', 'transport', "電車\nタクシー");

        $emp = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京']);

        $res = $this->actingAsPerson($emp)->get('/projects')->assertOk();

        // マスタで足した「タクシー」が画面まで届いていること（＝直書きの一覧ではない）。
        // ※ 画面のJSON（@json）では日本語が \uXXXX に変わるので、渡した中身そのものを見る。
        $res->assertViewHas('officeOptionMap', function ($map) {
            return isset($map['東京']['transport']) && in_array('タクシー', $map['東京']['transport'], true);
        });
        $res->assertSee('ECS_OFFICE_OPTIONS');
        // 直書き時代の並びがそのまま残っていないこと。
        $res->assertDontSee('const TRANSPORTS = [', false);
    }
}
