<?php

namespace Tests\Feature;

use App\Models\ProjectHistory;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * LINEまわりのチェックの置き場所を分けた（2026-12-15）。
 * - 日別ボードの「📱 LINE」＝「LINE作成（箱を作った・prep_line_box）」「LINE招待（prep_line_created）」の2つだけ。上と下の2か所に出す。
 * - アサイン表＝「ダブチェ」「概要」「引継」「台本」。編集を押さなくても押せて、押したら色が変わる。
 * ⚠ prep_line_created はアサイン表の✅（＝招待した）を取り込んでいた列なので、名前を「LINE招待」にした。
 */
class LineChecksSplitTest extends TestCase
{
    use RefreshDatabase;

    private function manager()
    {
        return PersonFactory::new()->manager()->create(['office' => '東京']);
    }

    private function project()
    {
        return ProjectFactory::new()->published()->create([
            'office' => '東京',
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
            'client' => '東京水道株式会社様',
            'content_names' => ['謎パ'],
        ]);
    }

    /** ① 「LINE作成（箱）」は新しい列に保存され、日別ボード・案件一覧の両方に出る。履歴は「LINE作成」、前の列は「LINE招待」。 */
    public function test_line_box_is_saved_and_shown_on_both_screens(): void
    {
        $p = $this->project();
        $me = $this->manager();

        $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'prep_line_box' => true])->assertOk();
        $this->actingAsPerson($me)->postJson('/projects/cells', ['id' => $p->id, 'prep_line_created' => true])->assertOk();

        $fresh = $p->fresh();
        $this->assertTrue((bool) $fresh->prep_line_box);
        $this->assertTrue((bool) $fresh->prep_line_created);

        $card = collect($this->actingAsPerson($me)->get('/assign')->assertOk()->original->getData()['boardCases'])
            ->firstWhere('id', $p->id);
        $this->assertTrue($card['lineBox'], '日別ボードに「LINE作成」が出ていません');

        $row = collect($this->actingAsPerson($me)->get('/projects?ym=' . Carbon::today()->addDays(5)->format('Y-m'))
            ->assertOk()->original->getData()['cases'])->firstWhere('id', $p->id);
        $this->assertTrue($row['lineBox'], '案件一覧に「LINE作成」が出ていません');

        // 編集履歴＝「誰が・いつ」が残る。名前は 箱＝LINE作成／前からの列＝LINE招待。
        $this->assertSame('準備：LINE作成', ProjectHistory::where('project_id', $p->id)->where('field', 'prep_line_box')->value('field_label'));
        $this->assertSame('準備：LINE招待', ProjectHistory::where('project_id', $p->id)->where('field', 'prep_line_created')->value('field_label'));
    }

    /** ② 日別ボードのLINE枠のチェックは「LINE作成」「LINE招待」の2つだけ（概要送付・ダブチェはアサイン表へ）。上にも出す。 */
    public function test_board_line_box_has_only_box_and_invite_checks(): void
    {
        $html = $this->actingAsPerson($this->manager())->get('/assign')->assertOk()->getContent();

        $this->assertStringContainsString("['lineBox', 'prep_line_box', 'LINE作成']", $html);
        $this->assertStringContainsString("['lineMade', 'prep_line_created', 'LINE招待']", $html);
        $this->assertStringNotContainsString("['lineSent', 'prep_line_sent'", $html, '概要送付は日別ボードから外したはず');
        $this->assertStringNotContainsString("['lineDouble', 'prep_line_double_check'", $html, 'ダブチェは日別ボードから外したはず');
        $this->assertStringContainsString('line-checks line-checks-top', $html, '上（閉じるの下）のチェックが消えています');
    }

    /** ③ アサイン表に4つのチェックが並び、編集モードでなくても押せる。 */
    public function test_assign_sheet_shows_four_checks_always_clickable(): void
    {
        $me = $this->manager();
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => now()->toDateString(), 'prep_line_double_check' => true]);

        $html = $this->actingAsPerson($me)->get('/assign-sheet?month=' . now()->format('Y-m'))->assertOk()->getContent();

        foreach (['prep_line_double_check', 'prep_line_sent', 'prep_handover', 'prep_script'] as $f) {
            $this->assertStringContainsString("ecsSheetToggleChip(this,'{$f}')", $html);
        }
        foreach (['>ダブチェ</label>', '>概要</label>', '>引継</label>', '>台本</label>'] as $lb) {
            $this->assertStringContainsString($lb, $html);
        }
        // 押してあるものは最初から色つき（on）＋チェックが入っている。
        $this->assertMatchesRegularExpression('/chip-ck on"><input type="checkbox" checked\s+onchange="ecsSheetToggleChip\(this,\'prep_line_double_check\'\)"/', $html);
        // 「編集モード以外では無反応」の門が残っていない。
        $this->assertStringNotContainsString("classList.contains('editing')) return;   // 編集モード以外では誤操作防止", $html);
    }

    /** ④ アサイン表から4つとも保存できる（ダブチェは今回から）。外すこともできる。 */
    public function test_assign_sheet_saves_all_four_checks(): void
    {
        $me = $this->manager();
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => now()->toDateString()]);

        foreach (['prep_line_double_check', 'prep_line_sent', 'prep_handover', 'prep_script'] as $f) {
            $this->actingAsPerson($me)->postJson('/assign-sheet/project', ['project_id' => $p->id, 'field' => $f, 'value' => '1'])
                ->assertOk()->assertJson(['ok' => true]);
            $this->assertTrue((bool) $p->fresh()->{$f}, "{$f} が保存されていません");
        }
        $this->actingAsPerson($me)->postJson('/assign-sheet/project', ['project_id' => $p->id, 'field' => 'prep_line_double_check', 'value' => '0'])->assertOk();
        $this->assertFalse((bool) $p->fresh()->prep_line_double_check);
    }
}
