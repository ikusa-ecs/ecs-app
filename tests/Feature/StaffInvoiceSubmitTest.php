<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Setting;
use App\Models\StaffBillingProfile;
use App\Models\StaffBillingProfileLog;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceCheck;
use App\Models\StaffInvoiceItem;
use App\Support\GoogleCalendarSync;
use App\Support\ReadOnlyAccounts;
use App\Support\StaffInvoiceDrive;
use App\Support\StaffInvoiceFlow;
use App\Support\StaffInvoicePdf;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * スタッフの請求書・第2歩（2026-12-09 小沼さん）。流れ＝作成 → 提出 → チェック → OK → 格納（ドライブ）。
 * 確かめたいこと：
 *   ・請求元・振込先は暗号化してDBに入る／見てよい人だけ見られる（本人・管理者以上。社員・見るだけ共有アカウントはだめ）／記録が残る
 *   ・PDFの中身（取引先・請求書番号・10%内税と非課税の分け方）
 *   ・提出 → 📨自動 → 差し戻し → 再提出 → OK → ドライブ（フォルダの探し方・作り方・ファイル名）
 *   ・チャットワーク（金額を入れない・部屋が空なら送らない）
 *   ・立替の種類（税区分・昼食費の上限）／自分で足す品目（数量×単価・切り捨て）
 */
class StaffInvoiceSubmitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staff(string $name = '山田 太郎'): Person
    {
        return PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'name' => $name]);
    }

    private function employee(string $perm = 'employee', string $name = '社員さん'): Person
    {
        return PersonFactory::new()->create(['role' => 'employee', 'permission' => $perm, 'office' => '東京', 'name' => $name, 'must_onboard' => false]);
    }

    private function profileInput(array $over = []): array
    {
        return $over + [
            'name' => '山田 太郎', 'postal' => '1000001', 'address' => '東京都千代田区千代田1-1', 'building' => 'テストビル101',
            'tel' => '090-1234-5678', 'email' => 'taro@example.com', 'reg_no' => 'T1234567890123',
            'bank_name' => 'みずほ銀行', 'bank_branch' => '渋谷支店', 'bank_type' => '普通', 'bank_number' => '7654321', 'bank_holder' => 'やまだ たろう',
        ];
    }

    /** 11月に確定アサインが1日ある人（＋請求元を登録ずみ）。 */
    private function readyStaff(): Person
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-03', 'project_name' => '戦国運動会', 'format' => 'リアル']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-03']);
        $this->actingAsPerson($me)->post('/staff/invoice/profile', $this->profileInput())->assertRedirect('/staff/invoice/profile');

        return $me;
    }

    public function test_profile_is_encrypted_at_rest_and_edit_is_logged(): void
    {
        $me = $this->staff();
        // 登録番号の形が違えば入らない
        $this->actingAsPerson($me)->post('/staff/invoice/profile', $this->profileInput(['reg_no' => 'T123']))->assertSessionHasErrors('reg_no');
        $this->assertSame(0, StaffBillingProfile::count());

        $this->actingAsPerson($me)->post('/staff/invoice/profile', $this->profileInput())->assertSessionHasNoErrors();
        $raw = DB::table('staff_billing_profiles')->where('staff_id', $me->id)->first();
        foreach (['address' => '東京都千代田区千代田1-1', 'bank_number' => '7654321', 'reg_no' => 'T1234567890123', 'tel' => '090-1234-5678'] as $col => $plain) {
            $this->assertNotSame($plain, $raw->{$col});
            $this->assertStringNotContainsString($plain, (string) $raw->{$col});
        }
        $p = StaffBillingProfile::findOrFail($me->id);
        $this->assertSame('7654321', $p->bank_number);
        $this->assertSame('100-0001', $p->postal);           // 7けた → ハイフン付き
        $this->assertSame('ヤマダ タロウ', $p->bank_holder);  // ひらがな → カタカナ
        $this->assertTrue($p->has_reg_no);
        $this->assertSame('***4321', $p->maskedNumber());

        // 直した記録：項目の名前だけ（値は入らない）
        $log = StaffBillingProfileLog::where('staff_id', $me->id)->where('action', 'edit')->firstOrFail();
        $this->assertStringContainsString('bank_number', $log->fields);
        $this->assertStringNotContainsString('7654321', (string) $log->fields);

        // 本人の入力欄には全部出る
        $this->actingAsPerson($me)->get('/staff/invoice/profile')->assertOk()->assertSee('7654321');
        // 請求書の画面には値を出さない（登録ずみか、だけ）
        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()->assertSee('登録ずみ')->assertDontSee('7654321')->assertDontSee('千代田1-1')
            // 提出の横にも「PDFを見る」（12/9 小沼さん）＝上と下の2か所。
            ->assertSeeInOrder(['📄 PDFを見る', '<h2>提出する</h2>', '📄 PDFを見る'], false);
    }

    public function test_only_owner_and_manager_can_see_billing_details(): void
    {
        $me = $this->readyStaff();
        $other = $this->staff('ほかの人');
        $emp = $this->employee('employee');
        $mgr = $this->employee('manager', '管理さん');
        $ro = Person::create(['id' => 'RO-1', 'role' => 'employee', 'permission' => 'manager', 'name' => '見るだけ',
            'email' => ReadOnlyAccounts::EMAILS[0], 'password' => 'x-pass', 'active' => true, 'must_onboard' => false]);

        // ほかのスタッフは社員の画面に入れない（自分のスタッフ画面へ）。自分の登録画面には自分の分しか出ない。
        $this->actingAsPerson($other)->get('/staff-invoice-check/profile/'.$me->id)->assertRedirect('/staff-portal');
        $this->actingAsPerson($other)->get('/staff/invoice/profile')->assertOk()->assertDontSee('7654321')->assertDontSee('千代田1-1');
        // 社員は見られない（名前と番号の有無だけ）
        $this->actingAsPerson($emp)->get('/staff-invoice-check/profile/'.$me->id)->assertStatus(403);
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()->assertSee('番号有')
            ->assertDontSee('千代田1-1')->assertDontSee('7654321')->assertDontSee('🔒 請求元・振込先');
        // 見るだけ共有アカウントは管理者でも見られない
        $this->actingAsPerson($ro)->get('/staff-invoice-check/profile/'.$me->id)->assertStatus(403);
        $this->assertSame(0, StaffBillingProfileLog::where('action', 'view')->count());

        // 管理者は見られる（口座番号は下4けた）＋記録
        $this->actingAsPerson($mgr)->get('/staff-invoice-check/profile/'.$me->id)->assertOk()
            ->assertSee('千代田1-1')->assertSee('***4321')->assertDontSee('7654321');
        $this->assertSame(1, StaffBillingProfileLog::where('action', 'view')->where('actor_id', $mgr->id)->count());

        // PDF：出されたもの。社員は伏せた版（開ける）・見るだけ共有アカウントは開けない・管理者が開くと記録
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $inv = StaffInvoice::firstOrFail();
        $this->actingAsPerson($emp)->get('/staff-invoice-check/invoice/'.$inv->id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAsPerson($ro)->get('/staff-invoice-check/invoice/'.$inv->id.'/pdf')->assertStatus(403);
        $this->actingAsPerson($other)->get('/staff-invoice-check/invoice/'.$inv->id.'/pdf')->assertRedirect('/staff-portal');
        $this->actingAsPerson($mgr)->get('/staff-invoice-check/invoice/'.$inv->id.'/pdf')->assertOk();
        $this->assertSame(1, StaffBillingProfileLog::where('action', 'pdf')->where('actor_id', $mgr->id)->count());
        $this->assertSame(0, StaffBillingProfileLog::where('action', 'pdf')->where('actor_id', $emp->id)->count());
    }

    public function test_pdf_contents_and_tax_split(): void
    {
        $me = $this->readyStaff();   // 11/3 リアル 9,000円
        $inv = StaffInvoice::create(['staff_id' => $me->id, 'ym' => '2026-11', 'status' => 'draft']);
        $inv->travels()->create(['date' => '2026-11-03', 'amount' => 1000, 'memo' => '新宿〜幕張本郷']);
        $inv->expenses()->create(['date' => '2026-11-03', 'amount' => 800, 'kind' => 'lunch', 'photo_path' => 'x.jpg']);
        $inv->expenses()->create(['date' => '2026-11-03', 'amount' => 500, 'kind' => 'travel', 'photo_path' => 'y.jpg']);
        $inv->items()->create(['label' => '常勤勤務 11/5', 'qty' => 7.5, 'unit' => '時間', 'unit_price' => 1375, 'tax_type' => '10']);
        $inv->items()->create(['label' => '遅刻の減額', 'qty' => 1, 'unit' => '式', 'unit_price' => 1, 'tax_type' => '10']);

        $lines = StaffInvoiceFlow::lines($inv->fresh());
        // 9,000 ＋ 昼食 770（レシート800円・上限770円まで＝12/9 小沼さん）＋ 常勤 10,312（7.5×1,375＝10,312.5 → 切り捨て）＋ 1 ＝ 20,083（10%）／交通費 1,000 ＋ 立替の交通費 500 ＝ 1,500（非課税）
        $this->assertSame(20083, $lines['taxable']);
        $this->assertSame(intdiv(20083 * 10, 110), $lines['tax']);
        $this->assertSame(1825, $lines['tax']);
        $this->assertSame(1500, $lines['free']);
        $this->assertSame(21583, $lines['total']);
        $this->assertContains('立替（昼食費）：11/3（レシート800円・上限770円まで請求）', array_column($lines['rows'], 'label'));
        // 区間もPDFの行に書く（12/9 小沼さん）。
        $this->assertContains('交通費：11/3（新宿〜幕張本郷）', array_column($lines['rows'], 'label'));
        // マイナス（遅刻の減額）は10%対象から引く
        $t = StaffInvoicePdf::totals([['amount' => 9000, 'tax' => '10'], ['amount' => -3600, 'tax' => '10'], ['amount' => 1000, 'tax' => 'free']]);
        $this->assertSame([5400, 490, 1000, 6400], [$t['taxable'], $t['tax'], $t['free'], $t['total']]);

        $data = StaffInvoicePdf::data($me, StaffBillingProfile::find($me->id), '2026-11', $lines, false);
        $html = StaffInvoicePdf::html($data);
        foreach (['株式会社IKUSA 御中', '2611請求書_山田太郎', '山田太郎_11月勤務分', '2026年11月30日', '2026年12月31日',
            '20,083円（うち消費税 1,825円）', '1,500円', '21,583', '上限770円まで請求', '常勤勤務 11/5', '7.5時間', '登録番号 T1234567890123', 'みずほ銀行', '7654321'] as $txt) {
            $this->assertStringContainsString($txt, $html, $txt.' が無い');
        }
        // 社員向け（伏せた版）には住所・口座が無い
        $masked = StaffInvoicePdf::html(StaffInvoicePdf::data($me, StaffBillingProfile::find($me->id), '2026-11', $lines, true));
        $this->assertStringNotContainsString('千代田1-1', $masked);
        $this->assertStringNotContainsString('7654321', $masked);
        $this->assertStringContainsString('伏せています', $masked);

        // 本物のPDFができる（本人）
        $res = $this->actingAsPerson($me)->get('/staff/invoice/pdf?ym=2026-11')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    public function test_submit_return_resubmit_approve_and_store_to_drive(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-03', 'project_name' => '戦国運動会', 'format' => 'リアル']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-03']);

        // 請求元が無いと出せない
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasErrors('submit');
        $this->actingAsPerson($me)->post('/staff/invoice/profile', $this->profileInput());

        // 提出 → 📨 が自動で付く・直せなくなる
        Carbon::setTestNow('2026-12-07 09:00:00');   // 締切（12/5）を過ぎている＝遅れ
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $inv = StaffInvoice::firstOrFail();
        $this->assertSame('submitted', $inv->status);
        $this->assertTrue($inv->isLate());
        $this->assertSame(9000, $inv->snapshot['total']);
        $chk = StaffInvoiceCheck::where('staff_id', $me->id)->where('ym', '2026-11')->firstOrFail();
        $this->assertNotNull($chk->received_at);
        $this->assertSame(StaffInvoiceFlow::RECEIVED_BY, $chk->received_by);
        $this->actingAsPerson($me)->post('/staff/invoice/item', ['ym' => '2026-11', 'label' => '常勤', 'qty' => '1', 'unit' => '日', 'unit_price' => '100', 'tax_type' => '10'])
            ->assertSessionHasErrors('locked');
        $this->assertSame(0, StaffInvoiceItem::count());

        // 差し戻し → 本人の画面にコメント・直せる
        $emp = $this->employee('employee', '確認係');
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()->assertSee('📨 チェック待ち')->assertSee('遅れ');
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/return', ['comment' => '交通費の区間を書いてください'])->assertSessionHasNoErrors();
        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()->assertSee('差し戻し')->assertSee('交通費の区間を書いてください');
        $this->actingAsPerson($me)->post('/staff/invoice/item', ['ym' => '2026-11', 'label' => '常勤勤務 11/5', 'qty' => '7.5', 'unit' => '時間', 'unit_price' => '1375', 'tax_type' => '10'])
            ->assertSessionHasNoErrors();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertSame('submitted', $inv->status);
        $this->assertTrue($inv->was_returned);
        $this->assertSame(19312, $inv->snapshot['total']);   // 9,000 ＋ 10,312
        // 本人が足した品目は、社員のチェック画面で目立つ
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()->assertSee('本人が足した品目')->assertSee('常勤勤務 11/5')
            // 再提出の印と、前に何で差し戻したか（12/9 小沼さん）
            ->assertSee('再提出')->assertSee('前に差し戻した理由')->assertSee('交通費の区間を書いてください')->assertDontSee('出し直し');

        // OK → ドライブ。親の中に「202612【済】」がある＝頭が合うのでそこを使う／「戦」「東京」は無いので作る
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        GoogleCalendarLink::create(['person_id' => $emp->id, 'refresh_token' => 'RT',
            'scopes' => 'openid '.GoogleCalendarSync::SCOPE.' '.GoogleCalendarSync::SCOPE_DRIVE.' '.GoogleCalendarSync::SCOPE_SHEETS]);
        $calls = [];
        Http::fake(function (HttpRequest $r) use (&$calls) {
            $url = rawurldecode($r->url());
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (str_contains($url, '/upload/drive/v3/files')) {
                $calls[] = ['upload', $r->body()];

                return Http::response(['id' => 'FILE1', 'webViewLink' => 'https://drive.google.com/file/d/FILE1/view']);
            }
            if ($r->method() === 'GET' && str_contains($url, '/drive/v3/files')) {
                $calls[] = ['list', $url];
                if (str_contains($url, "'".StaffInvoiceDrive::parentId()."' in parents")) {
                    return Http::response(['files' => [['id' => 'OLD', 'name' => '202611【済】'], ['id' => 'M1', 'name' => '202612【済】']]]);
                }

                return Http::response(['files' => []]);
            }
            if ($r->method() === 'POST' && str_contains($url, '/drive/v3/files')) {
                $calls[] = ['mkdir', $r['name'], $r['parents'][0]];

                return Http::response(['id' => 'NEW-'.$r['name']]);
            }

            return Http::response([], 500);
        });
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/approve')->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertSame('stored', $inv->status);
        $this->assertSame('FILE1', $inv->drive_file_id);
        // 【修正】（差し戻しあり）【NEW】（はじめての月）【番号有】（T番号あり）
        $this->assertSame('【修正】【NEW】【番号有】2611請求書_山田太郎.pdf', $inv->drive_file_name);
        $mk = array_values(array_filter($calls, fn ($c) => $c[0] === 'mkdir'));
        $this->assertSame([['mkdir', '戦', 'M1'], ['mkdir', '東京', 'NEW-戦']], $mk);
        $up = collect($calls)->firstWhere(0, 'upload');
        $this->assertStringContainsString('"parents":["NEW-東京"]', $up[1]);
        $this->assertStringContainsString('【修正】【NEW】【番号有】2611請求書_山田太郎.pdf', $up[1]);
        $this->assertNotNull(StaffInvoiceCheck::where('staff_id', $me->id)->value('checked_at'));
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()->assertSee('格納済み');
        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()->assertSee('OK・格納済み');
        $this->assertSame(1, StaffBillingProfileLog::where('action', 'store')->count());
    }

    public function test_approve_without_drive_link_keeps_approved_and_can_retry(): void
    {
        $me = $this->readyStaff();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11']);
        $inv = StaffInvoice::firstOrFail();
        $emp = $this->employee();
        Http::fake();
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/approve')->assertSessionHasErrors('store');
        $inv->refresh();
        $this->assertSame('approved', $inv->status);
        $this->assertStringContainsString('連携', $inv->store_error);
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()->assertSee('格納する（やり直し）');
        Http::assertNothingSent();
    }

    public function test_chatwork_notice_has_no_amounts_and_is_skipped_when_room_empty(): void
    {
        config(['services.chatwork.token' => 'TOKEN']);
        Http::fake(['api.chatwork.com/*' => Http::response(['message_id' => '1'])]);
        $me = $this->readyStaff();

        // 部屋が空＝送らない
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        Http::assertNothingSent();

        // 部屋を入れる（管理者以上だけ）
        $this->actingAsPerson($this->employee('employee'))->post('/staff-invoice-check/room', ['room' => '12345'])->assertStatus(403);
        $this->actingAsPerson($this->employee('manager', '管理さん'))->post('/staff-invoice-check/room', ['room' => '12345'])->assertSessionHasNoErrors();
        $this->assertSame('12345', Setting::get(StaffInvoiceFlow::ROOM_KEY));

        $inv = StaffInvoice::firstOrFail();
        $inv->forceFill(['status' => 'returned', 'was_returned' => true])->save();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) {
            $body = (string) $r['body'];

            return str_contains($r->url(), '/rooms/12345/messages')
                && str_contains($body, '山田太郎さん') && str_contains($body, '2026年11月勤務分') && str_contains($body, '/staff-invoice-check?ym=2026-11')
                && ! preg_match('/円|9,000|9000|7654321|千代田/u', $body);
        });
    }

    public function test_expense_kind_and_lunch_cap_and_own_items(): void
    {
        $me = $this->readyStaff();
        // 昼食費は上限（税込770円）を超えたら注意（保存はする・請求は770円まで）
        $this->actingAsPerson($me)->post('/staff/invoice/expense', ['ym' => '2026-11', 'date' => '2026-11-03', 'amount' => '900', 'kind' => 'lunch',
            'photo' => UploadedFile::fake()->image('r.jpg')])->assertSessionHas('warn');
        $this->actingAsPerson($me)->post('/staff/invoice/expense', ['ym' => '2026-11', 'date' => '2026-11-03', 'amount' => '700', 'kind' => 'travel',
            'photo' => UploadedFile::fake()->image('r.jpg')])->assertSessionMissing('warn');
        // 自分で足す品目：数量×単価（切り捨て）・非課税も選べる・直す・消す
        $this->actingAsPerson($me)->post('/staff/invoice/item', ['ym' => '2026-11', 'label' => '常勤勤務 11/5・12', 'qty' => '7.5', 'unit' => '時間', 'unit_price' => '1375', 'tax_type' => '10'])
            ->assertSessionHasNoErrors();
        $this->actingAsPerson($me)->post('/staff/invoice/item', ['ym' => '2026-11', 'label' => '資料の郵送代', 'qty' => '1', 'unit' => '式', 'unit_price' => '300', 'tax_type' => 'free']);
        $item = StaffInvoiceItem::where('label', '資料の郵送代')->firstOrFail();
        $this->assertSame(10312, StaffInvoiceItem::where('label', '常勤勤務 11/5・12')->firstOrFail()->amount());

        $lines = StaffInvoiceFlow::lines(StaffInvoice::firstOrFail());
        // 10%＝9,000＋昼食770（レシート900円・上限まで）＋常勤10,312／非課税＝立替の交通費700＋郵送代300
        $this->assertSame(20082, $lines['taxable']);
        $this->assertSame(1000, $lines['free']);
        $this->assertCount(2, array_filter($lines['rows'], fn ($r) => ! empty($r['own'])));

        // ほかの人は直せない・消せない
        $other = $this->staff('ほかの人');
        $this->actingAsPerson($other)->post('/staff/invoice/item/'.$item->id.'/delete')->assertNotFound();
        $this->actingAsPerson($me)->post('/staff/invoice/item/'.$item->id.'/delete')->assertRedirect();
        $this->assertSame(1, StaffInvoiceItem::count());
    }

    /** スタッフ画面の上の請求書の案内（12/9 小沼さん「ボタンがわかりづらい」）：差し戻し中なら出る・なければ出ない。 */
    public function test_portal_shows_invoice_notice_when_returned(): void
    {
        $me = $this->staff();
        $me->forceFill(['must_onboard' => false])->save();
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->actingAsPerson($me)->get('/staff-portal')->assertOk()->assertSee('請求書をつくる')->assertDontSee('差し戻されました');
        StaffInvoice::create(['staff_id' => $me->id, 'ym' => '2026-11', 'status' => 'returned']);
        $this->actingAsPerson($me)->get('/staff-portal')->assertOk()->assertSee('11月ぶんの請求書が差し戻されました')->assertSee('/staff/invoice?ym=2026-11', false);
        Carbon::setTestNow();
    }

    /** 交通費が7日以上なら、区間ごとに1行にまとめる（12/9 小沼さん：区間もPDFに）。 */
    public function test_pdf_travel_rows_grouped_by_route(): void
    {
        $me = $this->readyStaff();
        $inv = StaffInvoice::create(['staff_id' => $me->id, 'ym' => '2026-11', 'status' => 'draft']);
        foreach ([3, 5, 7, 9, 11] as $d) {
            $inv->travels()->create(['date' => sprintf('2026-11-%02d', $d), 'amount' => 1000, 'memo' => '新宿〜幕張本郷']);
        }
        foreach ([13, 15] as $d) {
            $inv->travels()->create(['date' => sprintf('2026-11-%02d', $d), 'amount' => 2400, 'memo' => '新宿〜横浜']);
        }
        $labels = array_column(StaffInvoiceFlow::lines($inv->fresh())['rows'], 'label');
        $this->assertContains('交通費：11/3、5、7、9、11（新宿〜幕張本郷）', $labels);
        $this->assertContains('交通費：11/13、15（新宿〜横浜）', $labels);
    }

    /** ECSの明細と、提出した請求書の差（12/9 小沼さん）：出した直後は一致・提出のあとでアサインが増えたら差あり。 */
    public function test_check_shows_diff_between_ecs_and_submitted(): void
    {
        $me = $this->readyStaff();   // 11/3 リアル 9,000円
        $emp = $this->employee();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()->assertSee('＝ ECSと一致')->assertDontSee('⚠ ECSと差あり');

        // 提出のあとで社員がアサインを足した → ECSの計算だけ変わる
        $p2 = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-10', 'format' => 'リアル']);
        Assignment::create(['project_id' => $p2->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-10']);
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()
            ->assertSee('⚠ ECSと差あり')->assertSee('ECSの明細と差があります')->assertSee('ECSにだけある')->assertSee('18,000円');
    }

    /** 差分に交通費は入れない（12/9 小沼さん：ECSには交通費の金額が無い）。 */
    public function test_diff_ignores_travel(): void
    {
        $me = $this->readyStaff();
        $emp = $this->employee();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        // 提出の写しにだけ交通費の行がある形にする（差し戻し中に交通費を直した、など）
        $inv = StaffInvoice::where('staff_id', $me->id)->first();
        $snap = $inv->snapshot;
        $snap['rows'][] = ['label' => '交通費：11/3（新宿〜幕張本郷）', 'qty' => '1回', 'price' => 1200, 'amount' => 1200, 'tax' => 'free'];
        $inv->forceFill(['snapshot' => $snap])->save();

        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()->assertSee('＝ ECSと一致')->assertDontSee('⚠ ECSと差あり');
    }

    /** 欠席した（12/9 小沼さん）：付けた仕事は報酬・交通費から外れ、社員側に「欠席の申告」・ECSとの差に出る。取り消せる。 */
    public function test_staff_can_mark_absence(): void
    {
        $me = $this->readyStaff();   // 11/3 リアル
        $emp = $this->employee();
        $p2 = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-10', 'project_name' => '謎解きゲーム', 'format' => 'リアル']);
        Assignment::create(['project_id' => $p2->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-10']);
        $this->actingAsPerson($me)->post('/staff/invoice/travel', ['ym' => '2026-11', 'travel' => [
            ['date' => '2026-11-03', 'amount' => 1000], ['date' => '2026-11-10', 'amount' => 1200]]])->assertSessionHasNoErrors();
        \App\Models\StaffAllowance::create(['staff_id' => $me->id, 'date' => '2026-11-10', 'kind' => '運転手当', 'count' => 1]);   // 案件の決まっていない手当も外れる
        $key = '2026-11-10|'.$p2->id;

        // ほかの人の仕事・でたらめな印は受け付けない
        $this->post('/staff/invoice/absence', ['ym' => '2026-11', 'key' => '2026-11-11|P-XXXX'])->assertStatus(422);

        $this->post('/staff/invoice/absence', ['ym' => '2026-11', 'key' => $key, 'reason' => '体調不良'])->assertRedirect();
        $this->get('/staff/invoice?ym=2026-11')->assertOk()->assertSee('欠席にした仕事')->assertSee('（体調不良）');
        $inv = StaffInvoice::where('staff_id', $me->id)->first();
        $this->assertSame(['2026-11-03'], $inv->travels()->pluck('date')->map(fn ($d) => $d->format('Y-m-d'))->all());   // 11/10の交通費は消える
        $own = \App\Support\StaffInvoiceMonth::own($me, \Illuminate\Support\Carbon::parse('2026-11-01'));
        $this->assertSame(9000, $own['draft']['total'] ?? array_sum(array_column($own['draft']['items'], 'amount')));

        $this->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()
            ->assertSee('🤒 欠席の申告あり')->assertSee('11/10 謎解きゲーム（体調不良）')->assertSee('⚠ ECSと差あり');

        // 出したあとは付けられない／差し戻されたら取り消せる
        $this->actingAsPerson($me)->post('/staff/invoice/absence', ['ym' => '2026-11', 'key' => $key, 'undo' => 1])->assertSessionHasErrors('locked');
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/return', ['comment' => '確認します'])->assertSessionHasNoErrors();
        $this->actingAsPerson($me)->post('/staff/invoice/absence', ['ym' => '2026-11', 'key' => $key, 'undo' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], $inv->fresh()->absences);
    }

    /**
     * 遅刻した（12/9 小沼さん・Notion「報酬・手当・キャンセル料（26年5月～）」の減額ルール）：
     * 日当÷予定労働時間（集合〜解散）×遅刻時間（30分切り上げ）を引く／10分以内で前もって連絡は対象外／時刻なしは担当が計算。
     */
    public function test_staff_can_mark_late_and_deduction_is_calculated(): void
    {
        $me = $this->readyStaff();   // 11/3 リアル 9,000円
        $emp = $this->employee();
        $p5 = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-10', 'project_name' => '5時間の案件', 'format' => 'リアル',
            'staff_meet_time' => '10:00', 'staff_leave_time' => '15:00']);
        Assignment::create(['project_id' => $p5->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-10']);
        $key = '2026-11-10|'.$p5->id;
        $m = \Illuminate\Support\Carbon::parse('2026-11-01');
        $lateRow = fn () => collect(\App\Support\StaffInvoiceMonth::own($me, $m)['draft']['items'])->first(fn ($i) => str_starts_with($i['label'], '遅刻の減額'));

        // 1時間40分 → 2時間ぶん（30分切り上げ）× 9,000÷5＝1,800 → −3,600（Notionの例と同じ）
        $this->actingAsPerson($me)->post('/staff/invoice/late', ['ym' => '2026-11', 'key' => $key, 'minutes' => 100])->assertSessionHasNoErrors();
        $this->assertSame(-3600, $lateRow()['amount']);
        $this->get('/staff/invoice?ym=2026-11')->assertOk()->assertSee('⏰ 遅刻した仕事')->assertSee('−3,600円');

        // 10分以内で、集合の10分より前に連絡していれば減額なし
        $this->post('/staff/invoice/late', ['ym' => '2026-11', 'key' => $key, 'minutes' => 8, 'notified' => 1])->assertSessionHasNoErrors();
        $this->assertNull($lateRow());
        // 連絡していなければ8分でも30分ぶん → 9,000÷5×0.5＝900
        $this->post('/staff/invoice/late', ['ym' => '2026-11', 'key' => $key, 'minutes' => 8])->assertSessionHasNoErrors();
        $this->assertSame(-900, $lateRow()['amount']);

        $this->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()
            ->assertSee('⏰ 遅刻の申告あり')->assertSee('11/10 5時間の案件 8分遅刻（−900円）');
        // 出したあとは直せない
        $this->actingAsPerson($me)->post('/staff/invoice/late', ['ym' => '2026-11', 'key' => $key, 'undo' => 1])->assertSessionHasErrors('locked');
    }

    /** 本人が足した品目はECSに無い＝差あり（12/9 小沼さん：運転手当を足したのに「一致」と出ていた）。立替は見比べない。 */
    public function test_diff_shows_own_items_but_ignores_expenses(): void
    {
        $me = $this->readyStaff();
        $emp = $this->employee();
        $this->actingAsPerson($me)->post('/staff/invoice/item', ['ym' => '2026-11', 'label' => '運転手当：11/3', 'qty' => '1', 'unit' => '回', 'unit_price' => '2000', 'tax_type' => '10'])
            ->assertSessionHasNoErrors();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $inv = StaffInvoice::where('staff_id', $me->id)->first();
        $snap = $inv->snapshot;
        $snap['rows'][] = ['label' => '立替（昼食）：11/3', 'qty' => '1件', 'price' => 800, 'amount' => 800, 'tax' => '10'];
        $inv->forceFill(['snapshot' => $snap])->save();

        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()
            ->assertSee('⚠ ECSと差あり')->assertDontSee('＝ ECSと一致')
            ->assertSee('請求書にだけある：運転手当：11/3 2,000円')->assertDontSee('立替（昼食）：11/3 800円');
    }

    /** 「手当を選ぶ」（12/9 小沼さん）：一覧が出る・社員が記録ずみの種類には印・本人が足すと社員側に「二重かも」。 */
    public function test_staff_can_pick_allowance_and_check_warns_duplicate(): void
    {
        $me = $this->readyStaff();   // 11/3
        $emp = $this->employee();
        \App\Models\StaffAllowance::create(['staff_id' => $me->id, 'date' => '2026-11-03', 'kind' => '運転手当', 'count' => 1]);

        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()
            ->assertSee('手当を選ぶ')->assertSee('value="運転手当"', false)->assertSee('data-recorded="1"', false);

        $this->actingAsPerson($me)->post('/staff/invoice/item', ['ym' => '2026-11', 'label' => '運転手当：11/3', 'qty' => '1', 'unit' => '回', 'unit_price' => '2000', 'tax_type' => '10'])
            ->assertSessionHasNoErrors();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()
            ->assertSee('⚠ 手当が二重かも')->assertSee('本人が足した 運転手当 は、手当の記録にも入っています');
    }

    /** 本人へのメール（12/9 小沼さん）：提出＝受け付けました／差し戻し＝理由つき／OK＝受理しました。住所・口座・金額は書かない。 */
    public function test_staff_gets_mail_on_submit_return_and_approve(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        Http::fake();
        $me = $this->readyStaff();
        $emp = $this->employee();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $inv = StaffInvoice::where('staff_id', $me->id)->first();
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/return', ['comment' => '交通費の区間を書いてください'])->assertSessionHasNoErrors();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/approve');

        $sent = [];
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\StaffInvoiceStatusMail::class, function ($m) use ($me, &$sent) {
            $this->assertTrue($m->hasTo($me->email));
            $body = $m->bodyText;
            $this->assertStringNotContainsString('7654321', $body);     // 口座番号
            $this->assertStringNotContainsString('千代田', $body);       // 住所
            $this->assertStringNotContainsString('9,000', $body);       // 金額
            $sent[] = $m->subjectLine;

            return true;
        });
        $this->assertSame(['【ECS】11月ぶんの請求書を受け付けました', '【ECS】11月ぶんの請求書に差し戻しがあります',
            '【ECS】11月ぶんの請求書を受け付けました', '【ECS】11月ぶんの請求書を受理しました'], $sent);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\StaffInvoiceStatusMail::class, fn ($m) => str_contains($m->bodyText, '交通費の区間を書いてください'));
    }

    /**
     * 格納のとき、レシートの写真もPDFと同じフォルダに入れ、入ったのを確かめてからサーバーの写真を消す（2026-12-15 小沼さん）。
     * PDFで失敗したら写真は消さない／やり直しで写真を二重に置かない。
     */
    public function test_store_puts_receipts_to_drive_then_forgets_them_on_server(): void
    {
        $me = $this->readyStaff();
        foreach (['2026-11-05' => '700', '2026-11-03' => '500'] as $d => $amt) {
            $this->actingAsPerson($me)->post('/staff/invoice/expense', ['ym' => '2026-11', 'date' => $d, 'amount' => $amt, 'kind' => 'travel',
                'photo' => UploadedFile::fake()->image('r.jpg')])->assertSessionHasNoErrors();
        }
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();
        $inv = StaffInvoice::firstOrFail();
        $paths = $inv->expenses()->orderBy('date')->pluck('photo_path')->all();
        foreach ($paths as $path) {
            Storage::disk('local')->assertExists($path);
        }

        $emp = $this->employee();
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        GoogleCalendarLink::create(['person_id' => $emp->id, 'refresh_token' => 'RT',
            'scopes' => 'openid '.GoogleCalendarSync::SCOPE.' '.GoogleCalendarSync::SCOPE_DRIVE.' '.GoogleCalendarSync::SCOPE_SHEETS]);
        $uploads = [];
        $pdfFails = true;   // 1回目はPDFだけ失敗させる
        Http::fake(function (HttpRequest $r) use (&$uploads, &$pdfFails) {
            $url = rawurldecode($r->url());
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (str_contains($url, '/upload/drive/v3/files')) {
                preg_match('/"name":"([^"]+)"/', $r->body(), $m);
                $name = json_decode('"'.$m[1].'"');
                if (str_ends_with($name, '.pdf') && $pdfFails) {
                    return Http::response([], 500);
                }
                $uploads[] = $name;

                return Http::response(['id' => 'F'.count($uploads), 'webViewLink' => 'https://drive.google.com/file/d/F'.count($uploads).'/view']);
            }
            if ($r->method() === 'GET') {
                return Http::response(['files' => [['id' => 'M1', 'name' => '202612']]]);
            }

            return Http::response(['id' => 'NEW']);
        });

        // 1回目：写真2枚は置けた・PDFで失敗 → 格納されない・サーバーの写真は消さない
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/approve')->assertSessionHasErrors('store');
        $this->assertSame('approved', $inv->refresh()->status);
        $this->assertSame(['【レシート】2611_山田太郎_1.jpg', '【レシート】2611_山田太郎_2.jpg'], $uploads, '日付順に番号');
        foreach ($paths as $path) {
            Storage::disk('local')->assertExists($path);
        }

        // 2回目（やり直し）：写真は二重に置かない・PDFが入る → 格納・サーバーの写真は消える
        $pdfFails = false;
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/store')->assertSessionHasNoErrors();
        $this->assertSame('stored', $inv->refresh()->status);
        $this->assertCount(3, $uploads, '写真を二重に置いていない');
        $this->assertStringEndsWith('.pdf', $uploads[2]);
        foreach ($paths as $path) {
            Storage::disk('local')->assertMissing($path);
        }
        $first = $inv->expenses()->orderBy('date')->first();
        $this->assertSame('', $first->photo_path);
        $this->assertSame('https://drive.google.com/file/d/F1/view', $first->drive_file_url);

        // 社員の📷＝ドライブの写真へ／スタッフ本人は「格納ずみ」の印だけ（開こうとしても 404）
        $this->actingAsPerson($emp)->get('/staff-invoice-check?ym=2026-11')->assertOk()->assertSee('https://drive.google.com/file/d/F1/view', false);
        $this->actingAsPerson($emp)->get('/staff/invoice/photo/'.$first->id)->assertRedirect('https://drive.google.com/file/d/F1/view');
        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()->assertSee('📁 格納ずみ');
        $this->actingAsPerson($me)->get('/staff/invoice/photo/'.$first->id)->assertNotFound();
    }
}
