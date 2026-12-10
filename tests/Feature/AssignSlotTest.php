<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ProjectSlot;
use App\Support\AssignSlots;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * アサイン表の「まだ人が決まっていない枠」（2026-09-28 baba要望）。
 *
 * 現場のアサイン表では、人を決める前に
 *   「ここはOP」「ここはIKUSAマスト」「ここは派遣でOK」
 * と枠だけ先に書いている。それをECSでもできるようにした。
 *
 * 【守りたいこと】
 *   ・**誰がアサインされているかの正本は assignments ひとつ**。枠に staff_id は持たせない。
 *   ・Dは必ず1番上に来る（現場のアサイン表がそうで、「1番のPがDか」でDの有無を見ている）。
 *   ・Dが決まっていない案件では、D枠だけ先に立てて「イベプラ待ち」にできる。
 *     それを **D決めの画面が拾う**（拾えないと、立てた意味がない）。
 */
class AssignSlotTest extends TestCase
{
    use RefreshDatabase;

    private function manager()
    {
        return PersonFactory::new()->create([
            'permission' => 'manager', 'office' => '東京', 'must_onboard' => false,
        ]);
    }

    private function project()
    {
        return ProjectFactory::new()->create([
            'office' => '東京',
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
            'scale' => '中型',
        ]);
    }

    private function sheet($p)
    {
        return $this->actingAsPerson($this->manager())
            ->get('/assign-sheet?month='.$p->start_date->format('Y-m'));
    }

    /** 書くと枠ができる。同じ行に2回書いても枠は1つのまま。 */
    public function test_枠を作って直せる(): void
    {
        $p = $this->project();
        $me = $this->manager();

        $r1 = $this->actingAsPerson($me)->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'field' => 'role', 'value' => 'OP',
        ])->assertOk()->json();
        $this->assertNotNull($r1['slot_id']);

        $this->actingAsPerson($me)->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'slot_id' => $r1['slot_id'],
            'field' => 'remark', 'value' => 'IKUSAマスト',
        ])->assertOk();

        $this->assertSame(1, ProjectSlot::where('project_id', $p->id)->count(), '枠は1つのまま');
        $slot = ProjectSlot::where('project_id', $p->id)->first();
        $this->assertSame('OP', $slot->role);
        $this->assertSame('IKUSAマスト', $slot->remark);
    }

    /** 中身が空になったら枠ごと消える（空っぽの行が残り続けないように）。 */
    public function test_空にすると枠は消える(): void
    {
        $p = $this->project();
        $me = $this->manager();

        $id = $this->actingAsPerson($me)->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'field' => 'role', 'value' => 'OP',
        ])->json('slot_id');

        $res = $this->actingAsPerson($me)->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'slot_id' => $id, 'field' => 'role', 'value' => '',
        ])->assertOk()->json();

        $this->assertNull($res['slot_id']);
        $this->assertSame(0, ProjectSlot::where('project_id', $p->id)->count());
    }

    /** 知らないポジションは受け付けない（画面から自由な文字が入らないように）。 */
    public function test_知らないポジションは弾く(): void
    {
        $p = $this->project();

        $this->actingAsPerson($this->manager())->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'field' => 'role', 'value' => 'でたらめ',
        ])->assertStatus(422);

        $this->assertSame(0, ProjectSlot::where('project_id', $p->id)->count());
    }

    /** 「D枠を作る」＝役割Dの枠＋イベプラの印。2回押しても増えない。 */
    public function test_D枠を作る(): void
    {
        $p = $this->project();
        $me = $this->manager();

        $this->actingAsPerson($me)->postJson('/assign-sheet/director-slot', ['project_id' => $p->id])->assertOk();
        $this->actingAsPerson($me)->postJson('/assign-sheet/director-slot', ['project_id' => $p->id])->assertOk();

        $slots = ProjectSlot::where('project_id', $p->id)->get();
        $this->assertCount(1, $slots, '2回押しても増えない');
        $this->assertSame('D', $slots[0]->role);
        $this->assertSame(AssignSlots::EVENT_PLANNER, $slots[0]->placeholder);

        // アサイン表で枠ごと消せる（イベプラの印も・2026-11-11 小沼さん）
        $html = $this->sheet($p)->assertSee('✕ 枠を消す', false)->assertSee('ecsSheetDeleteSlot(this)', false)->getContent();
        // ⚠ 2026-11-11：JSの文字列の中に本物の改行が入り、画面の処理がまるごと止まった（検索も ✎編集 も効かない）。見張る。
        $this->assertDoesNotMatchRegularExpression("/\? '\r?\n/", $html, 'JSの文字列が改行で切れています');
        $this->actingAsPerson($me)->postJson('/assign-sheet/slot', ['project_id' => $p->id, 'slot_id' => $slots[0]->id, 'field' => 'delete'])->assertOk();
        $this->assertSame(0, ProjectSlot::where('project_id', $p->id)->count());
    }

    /** Dの枠は、アサイン済みの人より上（1番）に来る。 */
    public function test_D枠は1番上に来る(): void
    {
        $p = $this->project();
        $me = $this->manager();
        $staff = PersonFactory::new()->staff()->create(['office' => '東京', 'name' => 'オペ太郎']);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $staff->id,
            'date' => $p->start_date->format('Y-m-d'), 'role' => 'OP', 'status' => '確定',
        ]);
        $this->actingAsPerson($me)->postJson('/assign-sheet/director-slot', ['project_id' => $p->id])->assertOk();

        $card = collect($this->sheet($p)->assertOk()->original->getData()['cards'])->firstWhere('id', $p->id);
        $lines = $card['blockLines'];

        $this->assertSame(1, $lines[0]['no']);
        $this->assertSame('slot', $lines[0]['kind'], '1番はD枠');
        $this->assertSame('D', $lines[0]['role']);
        $this->assertSame('member', $lines[1]['kind'], 'その下にアサイン済みのOP');
    }

    /**
     * Dが決まっていない案件は、1番の行が「D未定」の枠（2026-11-30 小沼さん「日別ボードみたいにD枠があって選べるように」）。
     * その行で名前を選べて（Dで入る）、「イベプラ」ボタンでイベプラ待ちの枠にできる。
     */
    public function test_D未定の枠が1番に出て選べる(): void
    {
        $p = $this->project();

        $card = collect($this->sheet($p)->assertOk()->original->getData()['cards'])->firstWhere('id', $p->id);
        $this->assertSame(1, $card['blockLines'][0]['no']);
        $this->assertSame('D', $card['blockLines'][0]['role']);
        $this->assertTrue(! empty($card['blockLines'][0]['s']['dAuto']), '1番は自動のD未定');

        $html = $this->sheet($p)->getContent();
        $row1 = strpos($html, '<span class="c-no">1</span>');
        $row2 = strpos($html, '<span class="c-no">2</span>');
        $this->assertNotFalse($row1);
        $inRow1 = substr($html, $row1, ($row2 ?: strlen($html)) - $row1);
        $this->assertStringContainsString('D未定', $inRow1);
        $this->assertStringContainsString('list="sheetDirList"', $inRow1, 'Dの候補（イベプラが上）から選べる');
        $this->assertStringContainsString('ecsSheetAddDirectorSlot(this)', $inRow1, '「イベプラ」ボタン');
        $this->assertStringContainsString('<datalist id="sheetDirList">', $html);
    }

    /** イベプラ待ちの枠を作ったら、自動の「D未定」は出さない（Dの枠が2つ並ばない）。そのD枠でも名前を選べる。 */
    public function test_イベプラ待ちの枠があればD未定は出さない(): void
    {
        $p = $this->project();
        $this->actingAsPerson($this->manager())->postJson('/assign-sheet/director-slot', ['project_id' => $p->id])->assertOk();

        $card = collect($this->sheet($p)->assertOk()->original->getData()['cards'])->firstWhere('id', $p->id);
        $dLines = collect($card['blockLines'])->filter(fn ($l) => $l['role'] === 'D');
        $this->assertCount(1, $dLines);
        $this->assertTrue(empty($dLines->first()['s']['dAuto']), '手で作ったイベプラの枠だけ');

        $this->sheet($p)->assertSee('data-role="D" title="Dの枠です', false);
    }

    /** Dに人が入っている案件には「D枠を作る」ボタンを出さない。 */
    public function test_Dが決まっていればボタンは出さない(): void
    {
        $p = $this->project();
        $emp = PersonFactory::new()->create(['office' => '東京', 'name' => 'ディレ子']);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $emp->id,
            'date' => $p->start_date->format('Y-m-d'), 'role' => 'D', 'status' => '確定',
        ]);

        $card = collect($this->sheet($p)->assertOk()->original->getData()['cards'])->firstWhere('id', $p->id);

        $this->assertFalse($card['dUndecided']);
    }

    /** ⚠ 立てたD枠を、D決めの画面が「イベプラ待ち」として拾えること（拾えないと立てた意味がない）。 */
    public function test_D決めの画面がイベプラ待ちを拾う(): void
    {
        $p = $this->project();
        $me = $this->manager();
        $this->actingAsPerson($me)->postJson('/assign-sheet/director-slot', ['project_id' => $p->id])->assertOk();

        $cases = $this->actingAsPerson($me)->get('/assign-director')->assertOk()
            ->original->getData()['dirCases'] ?? null;
        if ($cases === null) {
            // 画面へ渡す名前が違う場合に備えて、渡っているデータから探す。
            $data = $this->actingAsPerson($me)->get('/assign-director')->assertOk()->original->getData();
            $cases = collect($data)->first(fn ($v) => is_iterable($v) && collect($v)->contains(fn ($x) => is_array($x) && array_key_exists('plannerWait', $x)));
        }

        $case = collect($cases)->firstWhere('id', $p->id);
        $this->assertNotNull($case, 'D決めの画面にこの案件が並んでいること');
        $this->assertTrue($case['plannerWait'], 'イベプラ待ちとして拾えること');
    }

    /**
     * 名前が決まる前に備考を書く（2026-12-03 小沼さん「この人に声をかけてる・当日この役をやってもらう」）。
     * 自動の空き枠（FC 空き）に書くと FC の枠として残り、日別ボードにも出て、そこから入れると備考が人に引き継がれて枠は消える。
     */
    public function test_空き枠に備考を書いて日別ボードから入れると引き継ぐ(): void
    {
        $p = $this->project();
        $me = $this->manager();

        $id = $this->actingAsPerson($me)->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'field' => 'remark', 'value' => '山田さんに声かけ中', 'role' => 'FC',
        ])->assertOk()->json('slot_id');
        $slot = ProjectSlot::find($id);
        $this->assertSame('FC', $slot->role, '自動の空き枠の役割のまま残る');
        $this->assertSame('山田さんに声かけ中', $slot->remark);

        // 日別ボード（空き枠の取り直し）に出る
        $memo = $this->actingAsPerson($me)->getJson('/assign/auto-slots?id='.$p->id)->assertOk()->json('memoSlots');
        $this->assertSame([['id' => $id, 'role' => 'FC', 'note' => '', 'patrol' => null, 'remark' => '山田さんに声かけ中', 'mark' => '']], $memo);

        // そこから人を入れる＝役割と備考を引き継ぎ、枠は消える
        $staff = PersonFactory::new()->create(['office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($me)->postJson('/entries/assign', [
            'project_id' => $p->id, 'staff_id' => $staff->id, 'action' => 'assign', 'status' => '仮', 'slot_id' => $id,
        ])->assertOk();
        $a = Assignment::where('project_id', $p->id)->where('staff_id', $staff->id)->first();
        $this->assertSame('FC', $a->role);
        $this->assertSame('山田さんに声かけ中', $a->remark);
        $this->assertSame(0, ProjectSlot::where('project_id', $p->id)->count(), '枠は消える（同じ役が2行にならない）');
    }

    /** ポジションを選ばずに備考だけ書いたら、いったん FC（2026-12-03 小沼さん）。入れた人も FC で入る。 */
    public function test_ポジションが無ければいったんFC(): void
    {
        $p = $this->project();
        $me = $this->manager();

        $id = $this->actingAsPerson($me)->postJson('/assign-sheet/slot', [
            'project_id' => $p->id, 'field' => 'remark', 'value' => '当日受付をお願いする',
        ])->assertOk()->json('slot_id');
        $this->assertSame('FC', ProjectSlot::find($id)->role);

        $emp = PersonFactory::new()->create(['office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($me)->postJson('/entries/assign', [
            'project_id' => $p->id, 'staff_id' => $emp->id, 'action' => 'assign', 'status' => '仮', 'slot_id' => $id,
        ])->assertOk();
        $this->assertSame('FC', Assignment::where('project_id', $p->id)->where('staff_id', $emp->id)->value('role'));
    }

    /**
     * よその拠点が巻き取った案件は、ヘルプ（登録した拠点からも人を出す印）が無ければ
     * D未定・自動の空き・黄色い枠を出さない（2026-12-03 小沼さん）。ヘルプの印があれば今までどおり出す。
     */
    public function test_巻き取られた案件はヘルプが無ければD枠と空き枠を出さない(): void
    {
        $p = $this->project();
        $p->update(['required_count' => 5]);
        $share = \App\Models\ProjectShare::create(['project_id' => $p->id, 'office' => '大阪', 'kind' => '巻き取り']);

        $card = collect($this->sheet($p)->assertOk()->original->getData()['cards'])->firstWhere('id', $p->id);
        $this->assertTrue($card['noStaffing']);
        $this->assertFalse(collect($card['blockLines'])->contains(fn ($l) => ! empty($l['s']['auto'])), 'D未定・自動の空きは出ない');
        $this->assertDoesNotMatchRegularExpression('/class="mrow mblk slot[^"]*need-empty/', $this->sheet($p)->getContent(), '黄色い枠も出ない');

        $share->update(['origin_helps' => true]);
        $card = collect($this->sheet($p)->original->getData()['cards'])->firstWhere('id', $p->id);
        $this->assertFalse($card['noStaffing']);
        $this->assertTrue(! empty($card['blockLines'][0]['s']['dAuto']), 'ヘルプを出すならD未定が出る');
    }

    /**
     * 運営人数が仮（取込で空だったので仮の5名）の案件は、決まった人数に見せない（2026-12-03 小沼さん）。
     * 「0/仮5名」と出し、黄色い枠・人数不足にしない。アサイン表で人数を入れ直すと仮が外れる。
     */
    public function test_運営人数が仮なら仮と出して黄色くしない(): void
    {
        $p = $this->project();
        $p->update(['required_count' => 5, 'count_tentative' => true]);

        $html = $this->sheet($p)->assertOk()->getContent();
        $this->assertStringContainsString('0/仮5名', $html);
        $this->assertDoesNotMatchRegularExpression('/class="mrow mblk slot[^"]*need-empty/', $html, '黄色くしない');

        $this->actingAsPerson($this->manager())->postJson('/assign-sheet/project', [
            'project_id' => $p->id, 'field' => 'required_count', 'value' => '6',
        ])->assertOk();
        $this->assertFalse((bool) $p->fresh()->count_tentative, '人が入れ直したら仮ではない');
        $this->assertStringContainsString('0/6名', $this->sheet($p)->getContent());
    }

    /** イベプラ待ちのD枠は、日別ボードの「書いた枠」には出さない（今までどおり赤い「空き D」）。 */
    public function test_イベプラの枠は日別ボードの書いた枠に出さない(): void
    {
        $p = $this->project();
        $me = $this->manager();
        $this->actingAsPerson($me)->postJson('/assign-sheet/director-slot', ['project_id' => $p->id])->assertOk();

        $this->assertSame([], $this->actingAsPerson($me)->getJson('/assign/auto-slots?id='.$p->id)->json('memoSlots'));
    }

    /** 他拠点の案件は、URLを直打ちしても枠を作れない（保存の入口で必ず止める）。 */
    public function test_他拠点の案件には作れない(): void
    {
        $other = ProjectFactory::new()->create([
            'office' => '大阪', 'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
        ]);
        $emp = PersonFactory::new()->create(['office' => '東京', 'must_onboard' => false]);

        $this->actingAsPerson($emp)->postJson('/assign-sheet/slot', [
            'project_id' => $other->id, 'field' => 'role', 'value' => 'OP',
        ])->assertStatus(403);

        $this->assertSame(0, ProjectSlot::where('project_id', $other->id)->count());
    }
}
