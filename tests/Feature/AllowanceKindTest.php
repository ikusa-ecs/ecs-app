<?php

namespace Tests\Feature;

use App\Models\AllowanceKindAmount;
use App\Models\StaffAllowance;
use App\Support\StaffAllowances;
use App\Support\StaffInvoiceDraft;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 手当の種類と金額（請求書チェックの「⚙ 手当の種類と金額」タブ・2026-12-09 小沼さん）。
 * 確かめたいこと：
 *   ・金額を変えると「適用開始日から」新しい金額。それより前の手当（手入力も、アサインから自動で数えるMCも）は前の金額。
 *     1か月の中で金額が変わったら、請求書の目安は金額ごとに別の行。
 *   ・手当を足せる＝選択肢に出る・入れられる・請求書の目安に1件1行。止めると選択肢から消えるが、入っている手当は数える。
 *   ・見るのは社員も（入力欄なし）、変える・足す・止めるのは管理者以上（社員は403）。
 */
class AllowanceKindTest extends TestCase
{
    use RefreshDatabase;

    private function mainCase(string $ymd, string $role = 'FC'): array
    {
        return ['ymd' => $ymd, 'name' => '案件', 'format' => 'リアル', 'roleCode' => $role, 'dayType' => '本番',
            'lodging' => '', 'cancelled' => false, 'status' => '確定', 'scale' => ''];
    }

    public function test_amount_change_applies_from_the_effective_date(): void
    {
        $mgr = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'manager', 'name' => '管理花子']);
        $s = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京']);

        // 運転手当 2,000 → 2026-10-15 から 2,500。MC手当 1,000 → 2026-10-15 から 1,500。
        $this->actingAsPerson($mgr)->post('/staff-invoice-check/kinds/update', ['kind' => '運転手当', 'amount' => 2500, 'effective_from' => '2026-10-15'])
            ->assertRedirect()->assertSessionHas('ok');
        $this->post('/staff-invoice-check/kinds/update', ['kind' => 'MC手当', 'amount' => 1500, 'effective_from' => '2026-10-15'])->assertRedirect();
        $this->assertSame('管理花子', AllowanceKindAmount::where('kind', '運転手当')->value('created_by'));

        $this->assertSame(2000, StaffAllowances::amountOn('運転手当', '2026-10-14'));
        $this->assertSame(2500, StaffAllowances::amountOn('運転手当', '2026-10-15'));
        $this->assertSame(1000, StaffAllowances::amountOn('MC手当', '2026-10-01'));

        // 手入力の手当：前の日は前の金額、あとの日は新しい金額。
        $old = StaffAllowance::create(['staff_id' => $s->id, 'date' => '2026-10-10', 'kind' => '運転手当', 'count' => 1]);
        $new = StaffAllowance::create(['staff_id' => $s->id, 'date' => '2026-10-20', 'kind' => '運転手当', 'count' => 1]);
        $this->assertSame(2000, StaffAllowances::unit($old->fresh()));
        $this->assertSame(2500, StaffAllowances::unit($new->fresh()));

        // 請求書の目安：MC（アサインから自動）も運転（手入力）も、金額ごとに別の行。
        $rows = [StaffAllowances::row($old->fresh()), StaffAllowances::row($new->fresh())];
        $d = StaffInvoiceDraft::build([$this->mainCase('2026-10-10', 'MC'), $this->mainCase('2026-10-20', 'MC')], '', $rows);
        $byLabel = array_column($d['items'], 'price', 'label');
        $this->assertSame(1000, $byLabel['MC手当：10/10']);
        $this->assertSame(1500, $byLabel['MC手当：10/20']);
        $this->assertSame(2000, $byLabel['運転手当：10/10']);
        $this->assertSame(2500, $byLabel['運転手当：10/20']);

        // 大型手当（自動）も同じ。
        $this->post('/staff-invoice-check/kinds/update', ['kind' => '大型手当', 'amount' => 3500, 'effective_from' => '2026-11-01'])->assertRedirect();
        $big = fn ($ymd) => ['scale' => '大型'] + $this->mainCase($ymd);
        $d = StaffInvoiceDraft::build([$big('2026-10-31'), $big('2026-11-02')]);
        $byLabel = array_column($d['items'], 'price', 'label');
        $this->assertSame(3000, $byLabel['大型手当：10/31']);
        $this->assertSame(3500, $byLabel['大型手当：11/2']);

        // タブ：今の金額・いつから・前の金額が出る。
        $this->get('/staff-invoice-check?ym=2026-10&tab=kinds')->assertOk()
            ->assertSee('⚙ 手当の種類と金額')
            ->assertSee('2026/10/15')
            ->assertSee('2,000円（はじめ）')
            ->assertSee('action="/staff-invoice-check/kinds/update"', false);
    }

    public function test_custom_kind_add_choose_draft_and_stop(): void
    {
        $mgr = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'manager']);
        $s = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京']);

        $this->actingAsPerson($mgr)->post('/staff-invoice-check/kinds/add', ['kind' => '雨天手当', 'mode' => 'fixed', 'amount' => 800, 'hint' => '雨の日の屋外'])
            ->assertRedirect()->assertSessionHas('ok');
        $this->post('/staff-invoice-check/kinds/add', ['kind' => '備品立替', 'mode' => 'each'])->assertRedirect();
        // もとからある名前・同じ名前はだめ。
        $this->post('/staff-invoice-check/kinds/add', ['kind' => 'MC手当', 'mode' => 'fixed', 'amount' => 1])->assertSessionHasErrors('kind');
        $this->post('/staff-invoice-check/kinds/add', ['kind' => '雨天手当', 'mode' => 'fixed', 'amount' => 1])->assertSessionHasErrors('kind');

        $this->assertSame(800, StaffAllowances::kinds()['雨天手当']);
        $this->assertTrue(StaffAllowances::needsAmount('備品立替'));
        $this->assertSame('雨の日の屋外', StaffAllowances::hints()['雨天手当']);

        // 選べる・入れられる（毎回金額を入れる種類は金額が要る）。
        $this->get('/staff-invoice-check?ym=2026-10&tab=allowances')->assertOk()->assertSee('<option value="雨天手当"', false);
        $this->post('/staff-allowances', ['staff_id' => $s->id, 'date' => '2026-10-05', 'kind' => '雨天手当', 'count' => 2])->assertSessionHasNoErrors();
        $this->post('/staff-allowances', ['staff_id' => $s->id, 'date' => '2026-10-06', 'kind' => '備品立替'])->assertSessionHasErrors('amount');
        $this->post('/staff-allowances', ['staff_id' => $s->id, 'date' => '2026-10-06', 'kind' => '備品立替', 'amount' => 1200])->assertSessionHasNoErrors();

        // 止める＝選択肢から消える・新しくは入れられない。入っている手当は請求書の目安で数える。
        $this->post('/staff-invoice-check/kinds/toggle', ['kind' => '雨天手当'])->assertRedirect();
        $this->assertArrayNotHasKey('雨天手当', StaffAllowances::kinds());
        $this->get('/staff-invoice-check?ym=2026-10&tab=allowances')->assertOk()->assertDontSee('<option value="雨天手当"', false);
        $this->post('/staff-allowances', ['staff_id' => $s->id, 'date' => '2026-10-07', 'kind' => '雨天手当'])->assertSessionHasErrors('kind');

        $rows = StaffAllowance::where('staff_id', $s->id)->orderBy('date')->get()->map(fn ($a) => StaffAllowances::row($a))->all();
        $d = StaffInvoiceDraft::build([], '', $rows);
        $byLabel = array_column($d['items'], 'amount', 'label');
        $this->assertSame(1600, $byLabel['雨天手当：10/5']);
        $this->assertSame(1200, $byLabel['備品立替：10/6']);

        // もとからある手当は止められない。戻すと選べる。
        $this->post('/staff-invoice-check/kinds/toggle', ['kind' => 'MC手当'])->assertStatus(422);
        $this->post('/staff-invoice-check/kinds/toggle', ['kind' => '雨天手当'])->assertRedirect();
        $this->assertArrayHasKey('雨天手当', StaffAllowances::kinds());
    }

    public function test_hint_can_be_changed_and_reset(): void
    {
        $mgr = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'manager']);
        $this->actingAsPerson($mgr)->post('/staff-invoice-check/kinds/update', ['kind' => 'キャンセル料', 'hint' => '新しい説明'])->assertRedirect();
        $this->assertSame('新しい説明', StaffAllowances::hints()['キャンセル料']);
        // 金額を入れる種類は金額を送っても履歴を作らない。
        $this->post('/staff-invoice-check/kinds/update', ['kind' => 'キャンセル料', 'amount' => 500, 'hint' => '新しい説明'])->assertRedirect();
        $this->assertSame(0, AllowanceKindAmount::count());
        // 空にすると規定の説明に戻る。
        $this->post('/staff-invoice-check/kinds/update', ['kind' => 'キャンセル料', 'hint' => ''])->assertRedirect();
        $this->assertSame(StaffAllowances::HINTS['キャンセル料'], StaffAllowances::hints()['キャンセル料']);
    }

    public function test_employee_sees_read_only_and_cannot_save(): void
    {
        $emp = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee']);
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-10&tab=kinds')->assertOk()
            ->assertSee('⚙ 手当の種類と金額')
            ->assertSee('ディレクター手当')
            ->assertSee('5,000円')
            ->assertSee('毎回入れる')
            ->assertSee('見るだけ')
            ->assertDontSee('action="/staff-invoice-check/kinds/update"', false)
            ->assertDontSee('＋ 手当を足す');

        $this->post('/staff-invoice-check/kinds/update', ['kind' => '運転手当', 'amount' => 9999])->assertStatus(403);
        $this->post('/staff-invoice-check/kinds/add', ['kind' => '雨天手当', 'mode' => 'fixed', 'amount' => 800])->assertStatus(403);
        $this->post('/staff-invoice-check/kinds/toggle', ['kind' => '雨天手当'])->assertStatus(403);
        $this->assertSame(0, AllowanceKindAmount::count());
    }
}
