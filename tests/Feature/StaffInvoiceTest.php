<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceExpense;
use App\Support\StaffInvoiceView;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * スタッフ本人の「🧾 請求書」（第1歩・下書き・2026-12-09 小沼さん）。
 * 確かめたいこと：
 *   ・自分の確定アサインから明細と金額が出る（仮・ほかの人の分は出ない）
 *   ・交通費を日ごとに保存でき、次の日・次の月には前に同じ会場で入れた金額が入っている（初めての会場は空・2026-12-15）。3,000円超えは注意（止めない）
 *   ・立替は写真が必須・写真は private に置かれ、ほかのスタッフは開けない。社員は開ける
 *   ・ほかの人の立替は消せない。社員の請求書チェックに本人の入れた分が見える
 */
class StaffInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staff(string $name = '請求花子')
    {
        return PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'name' => $name]);
    }

    public function test_default_month_follows_deadline_5th(): void
    {
        $this->assertSame('2026-10', StaffInvoiceView::defaultMonth(Carbon::parse('2026-11-05'))->format('Y-m'));
        $this->assertSame('2026-11', StaffInvoiceView::defaultMonth(Carbon::parse('2026-11-06'))->format('Y-m'));
        // 13か月より前は選べない＝はじめの月に戻す
        $this->assertSame('2026-11', StaffInvoiceView::resolveMonth('2025-01', Carbon::parse('2026-11-20'))->format('Y-m'));
    }

    public function test_staff_sees_own_month_items_and_total(): void
    {
        $me = $this->staff();
        $other = $this->staff('ほかの人');
        $a = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-03', 'project_name' => '戦国運動会', 'format' => 'リアル']);
        $b = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-03', 'project_name' => '水合戦', 'format' => 'リアル']);
        $c = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-10', 'project_name' => '仮のやつ', 'format' => 'リアル']);
        Assignment::create(['project_id' => $a->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-03']);
        Assignment::create(['project_id' => $b->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-03']);
        Assignment::create(['project_id' => $c->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '仮', 'date' => '2026-11-10']);
        Assignment::create(['project_id' => $a->id, 'staff_id' => $other->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-03']);

        $res = $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()
            ->assertSee('戦国運動会')->assertSee('水合戦')
            // 1日2案件＝×1.5（9,000×1.5＝13,500）
            ->assertSee('リアルイベント2案件/日：11/3')
            ->assertSee('13,500円')
            ->assertSee('まだ確定していないアサインが1日あります')
            ->assertDontSee('仮のやつ')
            // 社員向けの「要確認」は出さない
            ->assertDontSee('手当の記録」にまだ入っていません');
        $this->assertSame(13500, $res->viewData('draft')['total']);
    }

    public function test_travel_save_prefill_and_cap_warning(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12', 'format' => 'リアル', 'location' => '幕張メッセ 千葉市美浜区中瀬2-1']);
        $q = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-03', 'format' => 'リアル', 'location' => '初めての会場']);
        // 11/10＝10月と同じ会場（書き方の空白・全角だけ違う）
        $r = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-10', 'format' => 'リアル', 'location' => '幕張メッセ　千葉市美浜区中瀬２－１']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-13']);
        Assignment::create(['project_id' => $q->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-03']);
        Assignment::create(['project_id' => $r->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-10']);

        $this->actingAsPerson($me)->post('/staff/invoice/travel', ['ym' => '2026-10', 'travel' => [
            ['date' => '2026-10-12', 'amount' => '980', 'memo' => '新宿〜幕張'],
            ['date' => '2026-10-13', 'amount' => '3500', 'memo' => '遠い会場'],
        ]])->assertRedirect('/staff/invoice?ym=2026-10')->assertSessionHas('warn');

        $inv = StaffInvoice::where('staff_id', $me->id)->where('ym', '2026-10')->firstOrFail();
        $this->assertSame('draft', $inv->status);
        $this->assertSame(4480, (int) $inv->travels()->sum('amount'));

        // 10月の画面：保存した金額と合計（9,000×2＋4,480）
        $res = $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-10')->assertOk()->assertSee('22,480円');
        $this->assertSame(4480, $res->viewData('travelTotal'));

        // 11月：初めての会場（11/3）は空のまま。前に行った会場（11/10）には、その会場のいちばん新しい日の金額（10/13 の 3,500円）。
        $nov = $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()->assertSee('前に同じ会場で入れた金額です');
        [$first, $same] = $nov->viewData('travels');
        $this->assertSame('2026-11-03', $first['ymd']);
        $this->assertNull($first['amount'], '初めての会場の日は入れない');
        $this->assertSame('', $first['memo']);
        $this->assertFalse($first['prefilled']);
        $this->assertSame('初めての会場', $first['place']);
        $this->assertSame('2026-11-10', $same['ymd']);
        $this->assertSame(3500, $same['amount']);
        $this->assertSame('遠い会場', $same['memo']);
        $this->assertTrue($same['prefilled']);
    }

    /** 集合形式も見る：事務所集合の日は会場に関係なく同じ金額／同じ会場でも現地集合と事務所集合は混ぜない（2026-12-15）。 */
    public function test_travel_memory_follows_assembly_type(): void
    {
        $me = $this->staff();
        $mk = function (string $date, string $place, string $asm) use ($me) {
            $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'format' => 'リアル', 'location' => $place, 'assembly_type' => $asm]);
            Assignment::create(['project_id' => $p->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => $date]);
        };
        $mk('2026-10-05', '幕張メッセ', 'One-Ikebukuro');   // 事務所集合 → 600円
        $mk('2026-10-06', '幕張メッセ', '会場現地');         // 現地集合 → 1,200円
        $mk('2026-11-02', '東京ビッグサイト', 'One-Ikebukuro'); // 別の会場でも事務所集合 → 600円
        $mk('2026-11-03', '幕張メッセ', '会場現地');           // 同じ会場・現地 → 1,200円
        $mk('2026-11-04', '東京ビッグサイト', '会場現地');     // 初めての会場（現地）→ 空

        $this->actingAsPerson($me)->post('/staff/invoice/travel', ['ym' => '2026-10', 'travel' => [
            ['date' => '2026-10-05', 'amount' => '600', 'memo' => '自宅〜池袋'],
            ['date' => '2026-10-06', 'amount' => '1200', 'memo' => '自宅〜海浜幕張'],
        ]])->assertRedirect();

        $rows = collect($this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()->viewData('travels'))->keyBy('ymd');
        $this->assertSame(600, $rows['2026-11-02']['amount'], '事務所集合の日は会場に関係なく同じ金額');
        $this->assertSame('東京ビッグサイト', $rows['2026-11-02']['place']);
        $this->assertSame('One-Ikebukuro', $rows['2026-11-02']['assembly']);
        $this->assertSame(1200, $rows['2026-11-03']['amount'], '同じ会場・現地集合の金額');
        $this->assertNull($rows['2026-11-04']['amount'], '初めての会場（現地）は空');

        // ほかの月の日付は混ぜられない
        $this->actingAsPerson($me)->post('/staff/invoice/travel', ['ym' => '2026-11', 'travel' => [['date' => '2026-10-12', 'amount' => '1']]])
            ->assertStatus(422);
    }

    public function test_expense_photo_is_private_and_only_owner_or_employee_can_open(): void
    {
        Storage::fake('local');
        $me = $this->staff();
        $other = $this->staff('ほかの人');
        $emp = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'office' => '東京']);

        // 写真なしは入らない
        $this->actingAsPerson($me)->post('/staff/invoice/expense', ['ym' => '2026-11', 'date' => '2026-11-03', 'amount' => '1200', 'memo' => '新幹線'])
            ->assertSessionHasErrors('photo');
        $this->assertSame(0, StaffInvoiceExpense::count());

        $this->actingAsPerson($me)->post('/staff/invoice/expense', ['ym' => '2026-11', 'date' => '2026-11-03', 'amount' => '1200', 'memo' => '新幹線',
            'photo' => UploadedFile::fake()->image('receipt.jpg')])->assertRedirect();
        $e = StaffInvoiceExpense::firstOrFail();
        $this->assertStringStartsWith('staff_invoices/'.$me->id.'/2026-11/', $e->photo_path);
        Storage::disk('local')->assertExists($e->photo_path);
        $this->assertFalse(Storage::disk('public')->exists($e->photo_path));

        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()->assertSee('新幹線')->assertSee('1,200円');
        $this->actingAsPerson($me)->get('/staff/invoice/photo/'.$e->id)->assertOk();
        $this->actingAsPerson($emp)->get('/staff/invoice/photo/'.$e->id)->assertOk();
        $this->actingAsPerson($other)->get('/staff/invoice/photo/'.$e->id)->assertNotFound();

        // ほかの人は消せない・本人は消せる（写真も消える）
        $this->actingAsPerson($other)->post('/staff/invoice/expense/'.$e->id.'/delete')->assertNotFound();
        $this->assertSame(1, StaffInvoiceExpense::count());
        $this->actingAsPerson($me)->post('/staff/invoice/expense/'.$e->id.'/delete')->assertRedirect();
        $this->assertSame(0, StaffInvoiceExpense::count());
        Storage::disk('local')->assertMissing($e->photo_path);
    }

    public function test_staff_only_sees_own_invoice(): void
    {
        $me = $this->staff();
        $other = $this->staff('ほかの人');
        $inv = StaffInvoice::create(['staff_id' => $other->id, 'ym' => '2026-11']);
        $inv->travels()->create(['date' => '2026-11-03', 'amount' => 777, 'memo' => 'ひみつの区間']);

        // URLに人を指定しても、いつも本人の分（ほかの人の区間・金額は出ない）
        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11&staff_id='.$other->id)->assertOk()
            ->assertDontSee('ひみつの区間');
        // 本人が保存しても、ほかの人の下書きは変わらない
        $this->actingAsPerson($me)->post('/staff/invoice/travel', ['ym' => '2026-11', 'staff_id' => $other->id, 'travel' => []]);
        $this->assertSame(777, (int) $inv->travels()->sum('amount'));
    }

    public function test_employee_check_shows_staff_draft(): void
    {
        $emp = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'employee', 'office' => '東京']);
        $s = $this->staff();
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-03', 'format' => 'リアル']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-03']);
        $inv = StaffInvoice::create(['staff_id' => $s->id, 'ym' => '2026-11']);
        $inv->travels()->create(['date' => '2026-11-03', 'amount' => 3200]);
        $e = $inv->expenses()->create(['date' => '2026-11-03', 'amount' => 500, 'memo' => '養生テープ', 'photo_path' => 'staff_invoices/x/y.jpg']);

        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11&tab=check')->assertOk()
            ->assertSee('本人が入れた分')
            ->assertSee('交通費 3,200円')
            ->assertSee('11/3 3,200円')
            ->assertSee('養生テープ')
            ->assertSee('/staff/invoice/photo/'.$e->id, false);
    }

    public function test_portal_links_to_invoice(): void
    {
        $me = $this->staff();
        $this->actingAsPerson($me)->get('/staff-portal')->assertOk()->assertSee('href="/staff/invoice"', false);
    }
}
