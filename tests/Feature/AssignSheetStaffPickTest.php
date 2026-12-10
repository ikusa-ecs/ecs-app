<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ProjectSlot;
use App\Models\ShiftPreference;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * アサイン表（2026-12-10 小沼さん）
 * ・名前の欄（空き行・入れ替え）でスタッフも選べる。そのカードの希望者（エントリー or その日〇）を上に出す＝data-wish。
 * ・空き枠に「派遣」の印を選べる。日別ボードの枠にも【派遣】で出る。
 */
class AssignSheetStaffPickTest extends TestCase
{
    use RefreshDatabase;

    public function test_スタッフが候補に入り希望者がカードに付く(): void
    {
        $date = Carbon::today()->addDays(5)->format('Y-m-d');
        $manager = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'scale' => '中型']);
        $applied = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => 'エントリーした人']);
        $ok = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '丸を付けた人']);
        $ng = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => 'NGの人']);
        Application::create(['staff_id' => $applied->id, 'project_id' => $p->id, 'intent' => '希望']);
        ShiftPreference::create(['staff_id' => $ok->id, 'period' => substr($date, 0, 7), 'date' => $date, 'availability' => '稼働可']);
        ShiftPreference::create(['staff_id' => $ng->id, 'period' => substr($date, 0, 7), 'date' => $date, 'availability' => 'NG']);

        $html = $this->actingAsPerson($manager)
            ->get('/assign-sheet?month='.Carbon::parse($date)->format('Y-m'))
            ->assertOk()->getContent();

        // 候補（社員＋スタッフ）にスタッフも入る。NGの人も下には出る（選べなくはしない）。
        $this->assertStringContainsString('window.ECS_SHEET_PICK', $html);
        // ⚠ @json は日本語を \u の形で書くので、名前ではなくIDで見る。
        $this->assertStringContainsString('["'.$applied->id.'",', $html);
        $this->assertStringContainsString('["'.$ng->id.'",', $html);
        // 希望者＝エントリーが先、その日〇があと。NGは入らない。
        $this->assertStringContainsString('data-wish="'.$applied->id.','.$ok->id.'"', $html);
        // 名前の欄は社員＋スタッフの候補を使う
        $this->assertStringContainsString('list="sheetPickList"', $html);
        $this->assertStringContainsString('ecsSheetFillPick', $html);
    }

    public function test_空き枠に派遣の印を付けると日別ボードにも出る(): void
    {
        $date = Carbon::today()->addDays(5)->format('Y-m-d');
        $manager = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'scale' => '中型']);

        $id = $this->actingAsPerson($manager)->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'field' => 'placeholder', 'value' => '派遣',
        ])->assertOk()->json('slot_id');
        $this->assertSame('派遣', ProjectSlot::find($id)->placeholder);

        $html = $this->actingAsPerson($manager)
            ->get('/assign-sheet?month='.Carbon::parse($date)->format('Y-m'))
            ->assertOk()->getContent();
        $this->assertStringContainsString('<span class="slot-mark">派遣</span>', $html);
        $this->assertMatchesRegularExpression('/<option value="派遣"\s+selected\s*>派遣<\/option>/', $html);

        $memo = $this->actingAsPerson($manager)->getJson('/assign/auto-slots?id='.$p->id)->assertOk()->json('memoSlots');
        $this->assertSame('派遣', $memo[0]['mark'] ?? null);

        // 決まった言葉以外の印は受け付けない
        $this->actingAsPerson($manager)->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'field' => 'placeholder', 'value' => 'てきとう',
        ])->assertStatus(422);
    }
}
