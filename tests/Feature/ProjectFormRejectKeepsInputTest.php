<?php

namespace Tests\Feature;

use App\Models\Project;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 案件の編集で「確定」を押して保存を断られたとき、黙って入力を捨てない（2026-12-14 小沼さん）。
 *
 * これまでは理由を出さず、DBの値（直す前）で開き直していた＝
 * 「確定を押したら画面が読み直されて、入力したものが消えた」に見えていた。
 * ⚠ このテストを消さない。理由の箱（saveErrorBox）と、打ち込んだ内容（ECS_OLD）の両方を見張る。
 */
class ProjectFormRejectKeepsInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_save_shows_reason_and_keeps_typed_values(): void
    {
        $employee = PersonFactory::new()->create();
        Project::create(['id' => 'P-T-1', 'project_name' => '水合戦', 'start_date' => '2027-01-18', 'required_count' => 5]);

        // 人数を空にして「確定」＝サーバーが断る
        $res = $this->actingAsPerson($employee)
            ->from('/project-form?project=P-T-1')
            ->post('/project-form', [
                'project_id'     => 'P-T-1',
                'content_names'  => '水合戦',
                'start_date'     => '2027-01-22',
                'required_count' => '',
                'note'           => '日付を変えたい',
                'intent'         => 'publish',
            ]);
        $res->assertRedirect('/project-form?project=P-T-1');

        // 保存はされていない
        $this->assertSame('2027-01-18', substr((string) Project::find('P-T-1')->start_date, 0, 10));

        // 開き直した画面に、理由と打ち込んだ内容が出る
        // ⚠ actingAsPerson() を付け直すと持ち越しの知らせが消えるので、そのまま get() を続ける
        $page = $this->get('/project-form?project=P-T-1');
        $page->assertOk();
        $page->assertSee('id="saveErrorBox"', false);
        $page->assertSee('まだ保存されていません');
        $page->assertSee('運営人数（全体人数）を入力するか');
        $page->assertSee('2027-01-22', false);
        $page->assertSee('restoreOldInput', false);
    }

    public function test_normal_open_has_no_error_box_and_no_old_input(): void
    {
        $employee = PersonFactory::new()->create();
        Project::create(['id' => 'P-T-2', 'project_name' => '水合戦', 'start_date' => '2027-01-18', 'required_count' => 5]);

        $page = $this->actingAsPerson($employee)->get('/project-form?project=P-T-2');
        $page->assertOk();
        $page->assertDontSee('id="saveErrorBox"', false);
        $page->assertSee('window.ECS_OLD = null', false);
    }
}
