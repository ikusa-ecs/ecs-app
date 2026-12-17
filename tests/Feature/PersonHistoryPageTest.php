<?php

namespace Tests\Feature;

use App\Models\PersonHistory;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 人の情報の編集履歴（/person-history・2026-12-17 小沼さん）。
 * 編集履歴の3つめのタブ。はじめは「本人が自分で直したもの」だけ。
 */
class PersonHistoryPageTest extends TestCase
{
    use RefreshDatabase;

    private function person(array $attrs)
    {
        return PersonFactory::new()->create(array_merge(['office' => '東京', 'must_onboard' => false], $attrs));
    }

    private function history(string $target, ?string $by, string $label, string $new): void
    {
        PersonHistory::create([
            'target_id' => $target, 'target_name' => $target.'さん', 'action' => 'updated',
            'field' => 'x', 'field_label' => $label, 'old_value' => '前', 'new_value' => $new,
            'person_id' => $by, 'person_name' => $by ? $by.'さん' : null, 'source' => 'マイプロフィール',
        ]);
    }

    public function test_self_edits_shown_by_default_and_others_on_switch(): void
    {
        $admin = $this->person(['id' => 'E-001', 'role' => 'employee', 'permission' => 'admin']);
        $this->person(['id' => 'S-001', 'role' => 'staff', 'permission' => 'staff']);
        $this->history('S-001', 'S-001', '電話番号', '本人が直した値');
        $this->history('S-001', 'E-001', '専属', '管理者が直した値');

        $this->actingAsPerson($admin)->get('/person-history')->assertOk()
            ->assertSee('本人が直した値')->assertDontSee('管理者が直した値')
            ->assertSee('人の情報');

        $this->actingAsPerson($admin)->get('/person-history?by=others')->assertOk()
            ->assertSee('管理者が直した値')->assertDontSee('本人が直した値');

        $this->actingAsPerson($admin)->get('/person-history?by=all')->assertOk()
            ->assertSee('管理者が直した値')->assertSee('本人が直した値');
    }

    public function test_other_office_people_are_hidden_when_scoped(): void
    {
        $admin = $this->person(['id' => 'E-001', 'role' => 'employee', 'permission' => 'admin']);
        $this->person(['id' => 'S-001', 'role' => 'staff', 'permission' => 'staff', 'office' => '東京']);
        $this->person(['id' => 'S-002', 'role' => 'staff', 'permission' => 'staff', 'office' => '大阪']);
        $this->history('S-001', 'S-001', '電話番号', '東京の人の値');
        $this->history('S-002', 'S-002', '電話番号', '大阪の人の値');

        $this->actingAsPerson($admin)->get('/person-history?office='.urlencode('東京'))->assertOk()
            ->assertSee('東京の人の値')->assertDontSee('大阪の人の値');
    }

    public function test_staff_cannot_open(): void
    {
        $staff = $this->person(['id' => 'S-001', 'role' => 'staff', 'permission' => 'staff']);

        $res = $this->actingAsPerson($staff)->get('/person-history');
        $this->assertNotSame(200, $res->getStatusCode());
    }

    public function test_project_history_has_person_tab(): void
    {
        $admin = $this->person(['id' => 'E-001', 'role' => 'employee', 'permission' => 'admin']);

        $this->actingAsPerson($admin)->get('/project-history')->assertOk()
            ->assertSee('/person-history', false)->assertSee('案件の情報')
            ->assertSee('.ph-tab.active', false);   // 共通の見た目（partials.history_style）が入っている

        $this->actingAsPerson($admin)->get('/person-history')->assertSee('.ph-tab.active', false);
    }
}
