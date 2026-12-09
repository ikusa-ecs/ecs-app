<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceExpense;
use App\Support\StaffInvoiceDraft;
use App\Support\StaffInvoiceMonth;
use App\Support\StaffInvoiceView;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * スタッフ本人の「🧾 請求書」（/staff/invoice・第1歩・2026-12-09 小沼さん）。
 *
 * 【なぜ作ったか】スタッフは毎月、外のサービス（INVOY）で請求書を手で書いている。
 *   会社でOKが出たので、ECSで請求書を作れるようにする。第1歩は：
 *   ・ECSのアサインから明細と金額（日給・1日2案件×1.5 など・手当）を自動で出す（正本＝StaffInvoiceDraft）
 *   ・交通費を日ごとに入れる（前回の金額をあらかじめ入れておく・往復3,000円を超えたら注意を出すだけ）
 *   ・立替を写真つきで入れる（写真は storage/app/private＝URLを知っていても直接は開けない）
 *   ・下書きとして保存（1人×1か月で1つ）
 * ⚠ まだ作らない（決まっていない）：住所・口座・インボイス番号・PDF・提出ボタン。
 * ⚠ 見る・直すのは**いつもログインしている本人の分だけ**（URLに人のIDを持たせない）。
 *   写真だけは社員以上も開ける（請求書チェックで確かめるため）。
 */
class StaffInvoiceController extends Controller
{
    public function index(Request $request)
    {
        /** @var Person $me */
        $me = Auth::user();
        $month = StaffInvoiceView::resolveMonth($request->query('ym'));
        $ym = $month->format('Y-m');

        // 集め方の正本＝StaffInvoiceMonth（社員側の請求書チェックと同じ）。
        $mb = StaffInvoiceMonth::build([$me->id], $month);
        $all = $mb['byStaff']->get($me->id, []);
        $allow = $mb['allowByStaff']->get($me->id, collect())->values()->all();
        $person = $mb['people']->get($me->id) ?? $me;

        // スタッフに見せるのは「確定」のアサインだけ（スタッフ画面と同じ・仮＝まだ調整中は見せない）。
        // 中止になった案件も出さない（キャンセル料があれば社員が手当の記録に入れる＝下の品目に出る）。
        $mine = array_values(array_filter($all, fn ($c) => $c['status'] === '確定' && empty($c['cancelled'])));
        $tentative = count(array_unique(array_map(fn ($c) => $c['ymd'],
            array_filter($all, fn ($c) => $c['status'] !== '確定' && empty($c['cancelled'])))));
        $draft = StaffInvoiceMonth::draft($person, $mine, $allow);

        // 1日1かたまり（日付・案件・役割・実施形態）。
        $days = [];
        foreach ($mine as $c) {
            $days[$c['ymd']]['date'] = $c['date'];
            $days[$c['ymd']]['cases'][] = $c;
        }
        ksort($days);

        // スタッフ向けのお知らせ（社員向けの「要確認」はそのまま見せない）。
        $notes = [];
        if ($tentative) {
            $notes[] = 'まだ確定していないアサインが'.$tentative.'日あります。確定すると、ここに入ります（分からないときは担当にお知らせください）。';
        }
        $spare = array_filter($mine, fn ($c) => $c['dayType'] === '予備日');
        if ($spare) {
            $notes[] = '予備日のアサインは金額に入っていません。実際に出た日があれば担当にお知らせください。';
        }

        $invoice = StaffInvoice::with(['travels', 'expenses'])->where('staff_id', $me->id)->where('ym', $ym)->first();
        $saved = $invoice ? $invoice->travels->keyBy(fn ($t) => $t->date->format('Y-m-d')) : collect();
        $last = StaffInvoiceView::lastTravel($me->id);

        // 交通費の行＝働いた日（確定のアサイン＋手当の記録の日）＋前に保存した日。
        $travelDates = collect(array_keys($days))
            ->merge(array_map(fn ($a) => $a['date'], $allow))
            ->merge($saved->keys())
            ->unique()->sort()->values();
        $travels = $travelDates->map(function ($ymd) use ($saved, $last) {
            $s = $saved->get($ymd);
            $d = Carbon::parse($ymd);

            return [
                'ymd' => $ymd,
                'label' => $d->format('n/j').'('.['日', '月', '火', '水', '木', '金', '土'][$d->dayOfWeek].')',
                // 保存した行があればその値（空も「空」のまま）。無ければ前回の金額をあらかじめ入れる。
                'amount' => $s ? $s->amount : ($last['amount'] ?? null),
                'memo' => $s ? (string) ($s->memo ?? '') : ($last['memo'] ?? ''),
                'prefilled' => ! $s && $last !== null,
            ];
        })->all();
        $expenses = $invoice ? $invoice->expenses : collect();

        return view('staff_invoice', [
            'me' => $me,
            'month' => $month,
            'ym' => $ym,
            'monthOptions' => StaffInvoiceView::monthOptions(),
            'days' => $days,
            'draft' => $draft,
            'notes' => $notes,
            'travels' => $travels,
            'expenses' => $expenses,
            'travelCap' => StaffInvoiceDraft::TRAVEL_CAP,
            'travelTotal' => (int) collect($travels)->sum(fn ($t) => (int) ($t['amount'] ?? 0)),
            'expenseTotal' => (int) $expenses->sum('amount'),
            'hasUnsaved' => collect($travels)->contains('prefilled', true),
            'savedAt' => $invoice?->updated_at?->format('n/j H:i'),
            'deadline' => $month->copy()->addMonth()->day(5)->format('n/j'),
        ]);
    }

    /** 交通費（日ごと）を保存。送られた日のぶんで丸ごと入れ替える（本人の分だけ）。 */
    public function saveTravel(Request $request)
    {
        $me = Auth::user();
        $data = $request->validate([
            'ym' => ['required', 'date_format:Y-m'],
            'travel' => ['nullable', 'array', 'max:62'],
            'travel.*.date' => ['required', 'date_format:Y-m-d'],
            'travel.*.amount' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'travel.*.memo' => ['nullable', 'string', 'max:200'],
        ]);
        $month = $this->ownMonth($data['ym']);
        $rows = [];
        foreach ($data['travel'] ?? [] as $t) {
            // その月の日付だけ（ほかの月の行を混ぜない）。
            if (! str_starts_with($t['date'], $month->format('Y-m').'-')) {
                abort(422);
            }
            $rows[$t['date']] = ['amount' => ($t['amount'] ?? '') === '' ? null : (int) $t['amount'], 'memo' => trim((string) ($t['memo'] ?? ''))];
        }

        DB::transaction(function () use ($me, $month, $rows) {
            $inv = $this->invoiceFor($me->id, $month->format('Y-m'));
            $inv->travels()->delete();
            foreach ($rows as $date => $r) {
                $inv->travels()->create(['date' => $date, 'amount' => $r['amount'], 'memo' => $r['memo'] !== '' ? $r['memo'] : null]);
            }
            $inv->touch();
        });

        $over = array_filter($rows, fn ($r) => ($r['amount'] ?? 0) > StaffInvoiceDraft::TRAVEL_CAP);
        $back = redirect('/staff/invoice?ym='.$month->format('Y-m'))->with('ok', '交通費を下書きに保存しました。');

        return $over
            ? $back->with('warn', '往復'.number_format(StaffInvoiceDraft::TRAVEL_CAP).'円を超えている日があります：'
                .implode('、', array_map(fn ($d) => Carbon::parse($d)->format('n/j'), array_keys($over))).'（保存はしました。理由を区間メモに書いておいてください）')
            : $back;
    }

    /** 立替を1件足す（写真は必ず・private に置く）。 */
    public function addExpense(Request $request)
    {
        $me = Auth::user();
        $data = $request->validate([
            'ym' => ['required', 'date_format:Y-m'],
            'date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000'],
            'memo' => ['nullable', 'string', 'max:200'],
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp,heic,heif', 'max:'.StaffInvoiceView::PHOTO_MAX_KB],
        ], [
            'photo.required' => 'レシート・領収書の写真を付けてください。',
            'photo.mimes' => '写真（jpg・png・heic など）を選んでください。',
            'photo.max' => '写真が大きすぎます（10MBまで）。',
        ]);
        $month = $this->ownMonth($data['ym']);
        if (! str_starts_with($data['date'], $month->format('Y-m').'-')) {
            return back()->withErrors(['date' => $month->format('n').'月の日付を入れてください。'])->withInput();
        }

        // ⚠ 'local' ディスク＝storage/app/private（公開フォルダの外）。開くときは photo() を通す。
        $path = $request->file('photo')->store('staff_invoices/'.$me->id.'/'.$month->format('Y-m'), 'local');
        DB::transaction(function () use ($me, $month, $data, $path) {
            $inv = $this->invoiceFor($me->id, $month->format('Y-m'));
            $inv->expenses()->create(['date' => $data['date'], 'amount' => (int) $data['amount'],
                'memo' => trim((string) ($data['memo'] ?? '')) ?: null, 'photo_path' => $path]);
            $inv->touch();
        });

        return redirect('/staff/invoice?ym='.$month->format('Y-m').'#expenses')->with('ok', '立替を下書きに足しました。');
    }

    /** 立替を1件消す（本人の分だけ・写真も消す）。 */
    public function deleteExpense(int $id)
    {
        $me = Auth::user();
        $e = StaffInvoiceExpense::with('invoice')->find($id);
        abort_if(! $e || ! $e->invoice || $e->invoice->staff_id !== $me->id, 404);
        $ym = $e->invoice->ym;
        Storage::disk('local')->delete($e->photo_path);
        $e->delete();
        $e->invoice->touch();

        return redirect('/staff/invoice?ym='.$ym.'#expenses')->with('ok', '立替を1件消しました。');
    }

    /** 立替の写真を見せる。本人か社員以上だけ（ほかのスタッフは 404＝あることも知らせない）。 */
    public function photo(int $id)
    {
        $me = Auth::user();
        $e = StaffInvoiceExpense::with('invoice')->find($id);
        $isEmployee = in_array($me->permission ?? '', ['employee', 'manager', 'admin'], true);
        abort_if(! $e || ! $e->invoice || ($e->invoice->staff_id !== $me->id && ! $isEmployee), 404);
        abort_unless(Storage::disk('local')->exists($e->photo_path), 404);

        return Storage::disk('local')->response($e->photo_path, null, ['Cache-Control' => 'private, max-age=0, no-store']);
    }

    /** 本人が直せる月か（今月〜13か月前）。外れていたら 422。 */
    private function ownMonth(string $ym): Carbon
    {
        abort_unless(in_array($ym, StaffInvoiceView::monthOptions(), true), 422);

        return Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
    }

    private function invoiceFor(string $staffId, string $ym): StaffInvoice
    {
        return StaffInvoice::firstOrCreate(['staff_id' => $staffId, 'ym' => $ym], ['status' => 'draft']);
    }
}
