<?php

namespace Tests\Feature;

use App\Mail\StaffInvoiceStatusMail;
use App\Models\Application;
use App\Models\Assignment;
use App\Models\Person;
use App\Models\Setting;
use App\Models\ShiftPreference;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceCheck;
use App\Support\StaffInvoiceFlow;
use App\Support\TrialStaff;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 🧪お試しスタッフ（S-TRIAL）は、ECSの中では一連の流れを最後まで試せるが、外（チャットワーク・メール・ドライブ・カレンダー）には何も送らない。
 * D・SDにはならない。社員は「お試しの記録をぜんぶ消す」でまとめて消せる（本物のスタッフの記録は残る）。2026-12-17 小沼さん
 */
class TrialStaffSafetyTest extends TestCase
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

    private function trial(): Person
    {
        // メールアドレスもわざと入れておく＝「アドレスが無いから送らなかった」ではないことを確かめる。
        return PersonFactory::new()->create(['id' => TrialStaff::ID, 'name' => TrialStaff::NAME, 'role' => 'staff', 'permission' => 'staff',
            'office' => '東京', 'is_trial' => true, 'email' => 'trial@example.com', 'must_onboard' => false]);
    }

    private function employee(string $perm = 'employee'): Person
    {
        return PersonFactory::new()->create(['role' => 'employee', 'permission' => $perm, 'office' => '東京', 'must_onboard' => false]);
    }

    /** 11月に確定アサイン1日＋請求元を登録して、提出までした請求書。 */
    private function submittedInvoice(Person $me): StaffInvoice
    {
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-11-03', 'project_name' => '戦国運動会', 'format' => 'リアル']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-11-03']);
        $this->actingAsPerson($me)->post('/staff/invoice/profile', [
            'name' => 'お試し', 'postal' => '1000001', 'address' => '東京都千代田区千代田1-1', 'building' => '',
            'tel' => '090-1234-5678', 'email' => 'trial@example.com', 'reg_no' => '',
            'bank_name' => 'みずほ銀行', 'bank_branch' => '渋谷支店', 'bank_type' => '普通', 'bank_number' => '7654321', 'bank_holder' => 'おためし',
        ])->assertSessionHasNoErrors();
        $this->actingAsPerson($me)->post('/staff/invoice/submit', ['ym' => '2026-11'])->assertSessionHasNoErrors();

        return StaffInvoice::where('staff_id', $me->id)->firstOrFail();
    }

    public function test_trial_invoice_submit_and_approve_send_nothing_outside_but_end_stored(): void
    {
        config(['services.chatwork.token' => 'TOKEN']);
        Setting::put(StaffInvoiceFlow::ROOM_KEY, '12345');
        Mail::fake();
        Http::fake();
        $me = $this->trial();

        $inv = $this->submittedInvoice($me);
        $this->assertSame('submitted', $inv->status);
        $this->assertNotNull(StaffInvoiceCheck::where('staff_id', $me->id)->value('received_at'));   // 📨 は付く（流れは試せる）

        // OK → 格納：ドライブには行かないが「格納ずみ」になる。
        $emp = $this->employee();
        $this->actingAsPerson($emp)->post('/staff-invoice-check/invoice/'.$inv->id.'/approve')->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertSame('stored', $inv->status);
        $this->assertNull($inv->drive_file_url);
        $this->assertNull($inv->store_error);
        $this->assertSame((string) $emp->name, $inv->stored_by);

        Http::assertNothingSent();   // チャットワークもドライブも呼んでいない
        Mail::assertNothingSent();
        Mail::assertNotSent(StaffInvoiceStatusMail::class);
    }

    public function test_real_staff_submit_still_notifies(): void
    {
        config(['services.chatwork.token' => 'TOKEN']);
        Setting::put(StaffInvoiceFlow::ROOM_KEY, '12345');
        Mail::fake();
        Http::fake(['api.chatwork.com/*' => Http::response(['message_id' => '1'])]);
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'must_onboard' => false]);

        $this->submittedInvoice($me);
        Http::assertSentCount(1);
        Mail::assertSent(StaffInvoiceStatusMail::class);
    }

    public function test_trial_cannot_become_director_or_sd(): void
    {
        $this->trial();
        $manager = PersonFactory::new()->manager()->create();
        $project = ProjectFactory::new()->create(['start_date' => '2026-12-20']);

        // D決め画面
        $this->actingAsPerson($manager)->post('/assign-director/save', [
            'dir' => [$project->id => TrialStaff::ID],
            'sd' => [$project->id => [TrialStaff::ID]],
            'status' => '仮',
        ])->assertRedirect('/assign-director');
        $this->assertSame(0, Assignment::where('staff_id', TrialStaff::ID)->count());

        // 案件一覧のセル
        $this->actingAsPerson($manager)->postJson('/projects/cells', ['id' => $project->id, 'director_id' => TrialStaff::ID])->assertOk();
        $this->assertSame(0, Assignment::where('staff_id', TrialStaff::ID)->whereIn('role', ['D', 'SD'])->count());

        // 日別ボード・エントリー一覧から「D」で入れても、FCに倒れる
        $this->actingAsPerson($manager)->postJson('/entries/assign', [
            'project_id' => $project->id, 'staff_id' => TrialStaff::ID, 'action' => 'assign', 'role' => 'D',
        ])->assertOk();
        $this->assertSame(0, Assignment::where('staff_id', TrialStaff::ID)->whereIn('role', ['D', 'SD'])->count());
        $this->assertSame('FC', Assignment::where('staff_id', TrialStaff::ID)->value('role'));   // 入ることは入る（試せる）
    }

    public function test_reset_deletes_only_trial_rows(): void
    {
        $trial = $this->trial();
        $real = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'must_onboard' => false]);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2026-12-20']);

        foreach ([$trial, $real] as $who) {
            Application::create(['project_id' => $p->id, 'staff_id' => $who->id, 'intent' => '希望']);
            Assignment::create(['project_id' => $p->id, 'staff_id' => $who->id, 'role' => 'FC', 'status' => '確定', 'date' => '2026-12-20']);
            ShiftPreference::create(['staff_id' => $who->id, 'period' => '2026-12', 'date' => '2026-12-21', 'availability' => '稼働可']);
            $inv = StaffInvoice::create(['staff_id' => $who->id, 'ym' => '2026-11']);
            Storage::disk('local')->put('staff_invoices/'.$who->id.'/2026-11/r.jpg', 'x');
            DB::table('staff_invoice_expenses')->insert(['staff_invoice_id' => $inv->id, 'date' => '2026-11-03', 'amount' => 500,
                'photo_path' => 'staff_invoices/'.$who->id.'/2026-11/r.jpg', 'created_at' => now(), 'updated_at' => now()]);
            StaffInvoiceCheck::create(['staff_id' => $who->id, 'ym' => '2026-11']);
        }

        // スタッフは押せない（社員以上だけ）
        $this->actingAsPerson($real)->post('/staff-trial/reset');
        $this->assertSame(1, Assignment::where('staff_id', TrialStaff::ID)->count());

        $this->actingAsPerson($this->employee())->post('/staff-trial/reset')
            ->assertRedirect('/staff-portal')->assertSessionHas('trial_status');

        $this->assertSame(0, Application::where('staff_id', TrialStaff::ID)->count());
        $this->assertSame(0, Assignment::where('staff_id', TrialStaff::ID)->count());
        $this->assertSame(0, ShiftPreference::where('staff_id', TrialStaff::ID)->count());
        $this->assertSame(0, StaffInvoice::where('staff_id', TrialStaff::ID)->count());
        $this->assertSame(0, StaffInvoiceCheck::where('staff_id', TrialStaff::ID)->count());
        $this->assertSame(1, DB::table('staff_invoice_expenses')->count());   // 本物の人の分だけ残る
        Storage::disk('local')->assertMissing('staff_invoices/'.TrialStaff::ID.'/2026-11/r.jpg');
        $this->assertNotNull(Person::find(TrialStaff::ID));   // お試しの子そのものは残す

        // 本物のスタッフの記録はそのまま
        $this->assertSame(1, Application::where('staff_id', $real->id)->count());
        $this->assertSame(1, Assignment::where('staff_id', $real->id)->count());
        $this->assertSame(1, ShiftPreference::where('staff_id', $real->id)->count());
        $this->assertSame(1, StaffInvoice::where('staff_id', $real->id)->count());
        Storage::disk('local')->assertExists('staff_invoices/'.$real->id.'/2026-11/r.jpg');
    }
}
