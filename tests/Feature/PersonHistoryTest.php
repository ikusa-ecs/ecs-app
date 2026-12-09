<?php

namespace Tests\Feature;

use App\Models\PersonHistory;
use App\Models\StaffRelation;
use App\Models\StaffRoleEligibility;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 人の情報の編集履歴（先人 #48・2026-12-09 小沼さん）のテスト。
 *
 * 確かめたいこと：
 *   ・人の情報を変えたら「誰が・どの項目を・何から何に」が人の読める形で残る（モデル保存の1か所で）。
 *   ・ポジション・NGペア（人の表の外）も、名簿の保存から残る。
 *   ・生年月日は値を残さない（個人情報）。パスワードなど対象外の列は残さない。
 *   ・履歴を見られるのは社員以上（スタッフは見られない）。
 */
class PersonHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_a_person_records_readable_history(): void
    {
        $editor = PersonFactory::new()->manager()->create(['name' => '山田 太郎']);
        $staff = PersonFactory::new()->staff()->create(['office' => '東京', 'is_exclusive' => false]);
        $this->actingAsPerson($editor);

        $staff->office = '名古屋';
        $staff->is_exclusive = true;
        $staff->permission = 'employee';
        $staff->password = 'new-secret-123';   // 対象外の列＝残らない
        $staff->save();

        $rows = PersonHistory::where('target_id', $staff->id)->where('action', 'updated')->get();
        $this->assertCount(3, $rows, '拠点・専属・権限の3行だけ（パスワードは残さない）');

        $office = $rows->firstWhere('field', 'office');
        $this->assertSame('拠点', $office->field_label);
        $this->assertSame('東京', $office->old_value);
        $this->assertSame('名古屋', $office->new_value);
        $this->assertSame('山田 太郎', $office->person_name);

        $this->assertSame('いいえ', $rows->firstWhere('field', 'is_exclusive')->old_value);
        $this->assertSame('はい', $rows->firstWhere('field', 'is_exclusive')->new_value);
        $this->assertSame('スタッフ', $rows->firstWhere('field', 'permission')->old_value);
        $this->assertSame('社員', $rows->firstWhere('field', 'permission')->new_value);
    }

    public function test_birth_date_change_does_not_keep_the_value(): void
    {
        $staff = PersonFactory::new()->staff()->create();
        $this->actingAsPerson(PersonFactory::new()->manager()->create());

        $staff->birth_date = '2000-04-01';
        $staff->save();

        $row = PersonHistory::where('target_id', $staff->id)->where('field', 'birth_date')->first();
        $this->assertNotNull($row, '変わったことは残る');
        $this->assertNull($row->old_value);
        $this->assertStringNotContainsString('2000', (string) $row->new_value, '値（生年月日）は残さない');
    }

    public function test_staff_screen_records_positions_and_ng_pairs(): void
    {
        $staff = PersonFactory::new()->staff()->create();
        StaffRoleEligibility::create(['staff_id' => $staff->id, 'position' => 'FC']);
        $this->actingAsPerson(PersonFactory::new()->manager()->create());

        $this->postJson('/staff/'.$staff->id.'/edit', [
            'positions' => ['FC', 'MC'],
            'ng' => "鈴木花子",
        ])->assertOk();

        $pos = PersonHistory::where('target_id', $staff->id)->where('field_label', 'できるポジション')->first();
        $this->assertNotNull($pos);
        $this->assertSame('FC', $pos->old_value);
        $this->assertSame('FC、MC', $pos->new_value);

        $ng = PersonHistory::where('target_id', $staff->id)->where('field_label', 'NGペア')->first();
        $this->assertSame('（空）', $ng->old_value);
        $this->assertSame('鈴木花子', $ng->new_value);

        // 同じ内容で保存し直しても、ポジション・NGペアの行は増えない。
        $this->postJson('/staff/'.$staff->id.'/edit', ['positions' => ['FC', 'MC'], 'ng' => "鈴木花子"])->assertOk();
        $this->assertSame(1, PersonHistory::where('target_id', $staff->id)->where('field_label', 'できるポジション')->count());
        $this->assertSame(1, StaffRelation::where('staff_id', $staff->id)->count());
    }

    public function test_history_endpoint_is_for_employees_only(): void
    {
        $staff = PersonFactory::new()->staff()->create(['office' => '東京']);
        $this->actingAsPerson(PersonFactory::new()->create());
        $staff->office = '大阪';
        $staff->save();

        $this->getJson('/people/'.$staff->id.'/history')
            ->assertOk()
            ->assertJsonPath('rows.0.field', '拠点')
            ->assertJsonPath('rows.0.new', '大阪');

        $this->actingAsPerson(PersonFactory::new()->staff()->create());
        $res = $this->getJson('/people/'.$staff->id.'/history');
        $this->assertNotSame(200, $res->status(), 'スタッフは見られない');
    }
}
