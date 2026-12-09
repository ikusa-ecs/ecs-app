<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\StaffInvoiceCheck;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * スタッフ別アサイン（請求書チェック）（2026-10-13 baba）。
 * 確かめたいこと：
 *   ・その月にアサインのある「スタッフ」だけが並び、明細（日付・案件・役割）が出る。社員・キャンセルは出さない。
 *   ・📨／✅ は押した瞬間に保存され、誰が付けたかが残る。外せば消える。
 *   ・中止の案件も消さずに印を付けて出す（キャンセル料の請求があり得る）。
 */
class StaffInvoiceCheckTest extends TestCase
{
    use RefreshDatabase;

    /** 明細に前泊の有無（2026-11-02）。前泊・前後泊は札とコピー文に出す。無し・未定は出さない。 */
    public function test_detail_shows_pre_stay(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $s = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '前泊太郎']);
        $a = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12', 'project_name' => '泊まる案件', 'format' => 'リアル', 'lodging' => '前後泊あり']);
        $b = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-13', 'project_name' => '泊まらない案件', 'format' => 'リアル', 'lodging' => '無']);
        Assignment::create(['project_id' => $a->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);
        Assignment::create(['project_id' => $b->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-13']);

        $this->actingAsPerson($me)->get('/staff-invoice-check?ym=2026-10&tab=check')->assertOk()
            ->assertSee('<span class="si-fmt">前後泊あり</span>', false)
            ->assertSee("　FC（巡回ファシリ）\n　リアル／前後泊あり", false)
            ->assertSee("泊まらない案件")
            ->assertDontSee('<span class="si-fmt">無</span>', false);
    }

    public function test_staff_with_assignments_are_listed_with_details(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京', 'name' => '担当花子']);
        $s1 = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '請求太郎']);
        $s2 = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '出ない次郎']);
        $emp = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京', 'name' => '社員三郎']);

        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12', 'project_name' => '戦国運動会', 'client' => 'A社',
            'format' => 'リアルロング', 'start_time' => '7:00', 'end_time' => '18:30', 'location' => "代々木公園\n東京都渋谷区"]);
        $x = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-20', 'project_name' => '水合戦', 'client' => 'B社', 'is_cancelled' => true]);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $s1->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);
        Assignment::create(['project_id' => $x->id, 'staff_id' => $s1->id, 'role' => 'MC', 'status' => '確定', 'date' => '2026-10-20']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $s2->id, 'role' => 'FC', 'status' => 'キャンセル', 'date' => '2026-10-12']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $emp->id, 'role' => 'D', 'status' => '確定', 'date' => '2026-10-12']);

        $res = $this->actingAsPerson($me)->get('/staff-invoice-check?ym=2026-10&tab=check');
        $res->assertOk()
            ->assertSee('請求太郎')
            // 名前で探す（2026-10-15）＝行に名前の印が付いていること
            ->assertSee('id="siSearch"', false)
            ->assertSee('data-name="請求太郎"', false)
            ->assertSee('data-kana="', false)   // よみがなでも探せる（2026-10-15）
            ->assertSee('明細 1件・中止 1')   // 中止の案件は一覧に出すが件数に数えない（2026-10-21 baba）
            ->assertSee('戦国運動会')
            ->assertSee('案件中止')
            // 実施形態・集合／解散・会場住所（2026-10-13）。コピーの文にも2行目で入る。
            ->assertSee('リアルロング')
            ->assertSee('集合 7:00・解散 18:30')
            ->assertSee('代々木公園 東京都渋谷区')
            ->assertSee("　FC（巡回ファシリ）\n　リアルロング／集合 7:00・解散 18:30／代々木公園 東京都渋谷区", false)
            ->assertDontSee('data-id="'.$s2->id.'"', false)   // キャンセルだけの人は一覧の行に出ない（手当の入力欄の選択肢には出る）
            ->assertDontSee('社員三郎');    // 社員は請求書を出さない

        // 📨 を付ける → 誰が付けたかが残る。外せば消える。
        $this->postJson('/staff-invoice-check/mark', ['staff_id' => $s1->id, 'ym' => '2026-10', 'field' => 'received', 'on' => true])
            ->assertOk()->assertJson(['ok' => true, 'by' => '担当花子']);
        $row = StaffInvoiceCheck::where('staff_id', $s1->id)->where('ym', '2026-10')->first();
        $this->assertNotNull($row->received_at);
        $this->assertNull($row->checked_at);

        $this->postJson('/staff-invoice-check/mark', ['staff_id' => $s1->id, 'ym' => '2026-10', 'field' => 'checked', 'on' => true])->assertOk();
        $this->postJson('/staff-invoice-check/mark', ['staff_id' => $s1->id, 'ym' => '2026-10', 'field' => 'received', 'on' => false])->assertOk();
        $row->refresh();
        $this->assertNull($row->received_at);
        $this->assertNotNull($row->checked_at);
        $this->assertSame('担当花子', $row->checked_by);

        // 別の月の印とは混ざらない。
        $this->get('/staff-invoice-check?ym=2026-11&tab=check')->assertOk()->assertSee('この月にアサインのあるスタッフはいません');
    }

    /** 請求書PDFの置き場所のURLを入れて、画面から開ける（2026-10-13）。おかしな文字は受け付けない。 */
    public function test_folder_url_can_be_saved(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $this->actingAsPerson($me)->get('/staff-invoice-check?tab=check')->assertOk()->assertSee('まだ入っていません');

        $url = 'https://drive.google.com/drive/folders/abc123';
        $this->post('/staff-invoice-check/folder', ['url' => $url])->assertRedirect();
        $this->get('/staff-invoice-check?tab=check')->assertOk()->assertSee($url);

        $this->post('/staff-invoice-check/folder', ['url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
        $this->get('/staff-invoice-check?tab=check')->assertSee($url);   // 前の値のまま

        $this->post('/staff-invoice-check/folder', ['url' => ''])->assertRedirect();
        $this->get('/staff-invoice-check?tab=check')->assertSee('まだ入っていません');
    }

    /** 人ごとの日給を保存すると請求書の目安に効く・空で保存すると標準に戻る（2026-12-09 小沼さん）。社員には入れられない。 */
    public function test_daily_rate_can_be_saved(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $s = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '日給太郎']);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12', 'format' => 'リアル', 'date_type' => '本番']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);

        $this->actingAsPerson($me)->post('/staff-invoice-check/rate', ['staff_id' => $s->id, 'daily_rate_real' => '10000', 'daily_rate_online' => ''])
            ->assertRedirect()->assertSessionHas('ok');
        $this->assertSame(10000, $s->fresh()->daily_rate_real);
        $this->assertNull($s->fresh()->daily_rate_online);
        $this->get('/staff-invoice-check?ym=2026-10&tab=check')->assertOk()
            ->assertSee('× 10,000円')->assertSee('value="10000"', false);

        $this->post('/staff-invoice-check/rate', ['staff_id' => $s->id, 'daily_rate_real' => '', 'daily_rate_online' => ''])->assertRedirect();
        $this->assertNull($s->fresh()->daily_rate_real);
        $this->get('/staff-invoice-check?ym=2026-10&tab=check')->assertSee('× 9,000円')->assertDontSee('× 10,000円');

        $this->post('/staff-invoice-check/rate', ['staff_id' => $me->id, 'daily_rate_real' => '10000'])->assertNotFound();
        $this->post('/staff-invoice-check/rate', ['staff_id' => $s->id, 'daily_rate_real' => '-5'])->assertSessionHasErrors('daily_rate_real');
    }

    /** スタッフ日当一覧のタブ（2026-12-09 小沼さん）＝在籍スタッフが全員並び、その場で日給を直せる。「いつから」は出さない（同日やめた）。 */
    public function test_rates_tab_lists_staff_and_saves(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $s = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '日当花子', 'active' => true]);
        PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '標準次郎', 'active' => true]);

        $this->actingAsPerson($me)->get('/staff-invoice-check?tab=rates')->assertOk()
            ->assertSee('スタッフ日当一覧')->assertSee('日当花子')->assertSee('標準次郎')->assertDontSee('いつから');

        $this->post('/staff-invoice-check/rate', ['staff_id' => $s->id, 'daily_rate_real' => '11000', 'daily_rate_online' => ''])->assertRedirect();
        $this->assertSame(11000, $s->fresh()->daily_rate_real);
        $this->get('/staff-invoice-check?tab=rates')->assertSee('value="11000"', false)->assertSee('個別');
    }

    /** 案件の規模が「大型」の本番は大型手当が自動で目安に入る（2026-12-09 小沼さん）。 */
    public function test_large_scale_project_adds_large_allowance(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $s = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京']);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12', 'format' => 'リアル', 'date_type' => '本番', 'guest_count' => 30, 'scale' => '大型']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);

        $this->actingAsPerson($me)->get('/staff-invoice-check?ym=2026-10&tab=check')->assertOk()->assertSee('大型手当：10/12');
    }

    /** 大型は案件の「規模」だけで決める（12/9 小沼さん）：小型＋600名は付かない／規模が空＋600名も付かない／大型＋30名は付く。 */
    public function test_project_scale_wins_over_guest_count(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $s = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京']);
        $small = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12', 'format' => 'リアル', 'date_type' => '本番', 'guest_count' => 600, 'scale' => '小型']);
        $large = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-13', 'format' => 'リアル', 'date_type' => '本番', 'guest_count' => 30, 'scale' => '大型']);
        Assignment::create(['project_id' => $small->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);
        Assignment::create(['project_id' => $large->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-13']);
        $blank = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-14', 'format' => 'リアル', 'date_type' => '本番', 'guest_count' => 600, 'scale' => null]);
        Assignment::create(['project_id' => $blank->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-14']);

        $this->actingAsPerson($me)->get('/staff-invoice-check?ym=2026-10&tab=check')->assertOk()
            ->assertSee('大型手当：10/13')->assertDontSee('大型手当：10/12')->assertDontSee('10/13、14');
    }

    /** NEW＝この月がはじめての確定の稼働（2026-12-09 小沼さん）。前の月に確定があれば付けない・前の月が仮や中止だけなら付ける。 */
    public function test_new_badge_for_first_month(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $old = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => '前から太郎']);
        $new = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => 'はじめて花子']);
        $sep = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-09-10']);
        $stopped = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-09-11', 'is_cancelled' => true]);
        $oct = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12']);
        Assignment::create(['project_id' => $sep->id, 'staff_id' => $old->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-09-10']);
        Assignment::create(['project_id' => $sep->id, 'staff_id' => $new->id, 'role' => 'FC', 'status' => '仮', 'date' => '2026-09-10']);
        Assignment::create(['project_id' => $stopped->id, 'staff_id' => $new->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-09-11']);
        foreach ([$old, $new] as $s) {
            Assignment::create(['project_id' => $oct->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);
        }

        $list = collect($this->actingAsPerson($me)->get('/staff-invoice-check?ym=2026-10&tab=check')->assertOk()
            ->assertSee('この月がはじめての稼働（請求書にNEWを付ける）')->viewData('list'))->keyBy('id');
        $this->assertTrue($list[$new->id]['isNew']);
        $this->assertFalse($list[$old->id]['isNew']);

        // 9月を開くと、前から太郎は9月がはじめて＝NEW。
        $sepList = collect($this->get('/staff-invoice-check?ym=2026-09&tab=check')->viewData('list'))->keyBy('id');
        $this->assertTrue($sepList[$old->id]['isNew']);
    }

    public function test_staff_cannot_open(): void
    {
        $staff = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff']);
        $res = $this->actingAsPerson($staff)->get('/staff-invoice-check');
        $this->assertNotSame(200, $res->status());
    }

    /** チェック待ち（📨あり・✅まだ）が上、📨も✅も付いた人は下、そのほかはまん中（2026-12-09 小沼さん）。 */
    public function test_waiting_for_check_comes_first(): void
    {
        $me = PersonFactory::new()->create(['role' => 'employee', 'office' => '東京']);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-10-12']);
        $a = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => 'い太郎', 'name_kana' => 'イ']);
        $done = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => 'あ済み', 'name_kana' => 'アア']);
        $wait = PersonFactory::new()->create(['role' => 'staff', 'office' => '東京', 'name' => 'ん待ち', 'name_kana' => 'ン']);
        foreach ([$a, $done, $wait] as $s) {
            Assignment::create(['project_id' => $p->id, 'staff_id' => $s->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-10-12']);
        }
        StaffInvoiceCheck::create(['staff_id' => $wait->id, 'ym' => '2026-10', 'received_at' => now(), 'received_by' => 'x']);
        StaffInvoiceCheck::create(['staff_id' => $done->id, 'ym' => '2026-10', 'received_at' => now(), 'received_by' => 'x', 'checked_at' => now(), 'checked_by' => 'x']);

        $ids = collect($this->actingAsPerson($me)->get('/staff-invoice-check?ym=2026-10&tab=check')->assertOk()->viewData('list'))->pluck('id')->all();
        $this->assertSame([$wait->id, $a->id, $done->id], $ids);
    }
}
