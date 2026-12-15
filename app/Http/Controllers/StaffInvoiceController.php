<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\StaffBillingProfile;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceExpense;
use App\Models\StaffInvoiceItem;
use App\Support\ReadOnlyAccounts;
use App\Support\StaffBillingAccess;
use App\Support\StaffInvoiceCsv;
use App\Support\StaffInvoiceDraft;
use App\Support\StaffInvoiceFlow;
use App\Support\StaffInvoiceMonth;
use App\Support\StaffInvoicePdf;
use App\Support\StaffInvoiceView;
use App\Support\CommuteFare;
use App\Support\TimesheetImport;
use App\Support\TravelByVenue;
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
 * 第2歩（2026-12-09 小沼さん）：請求元・振込先の登録（StaffBillingProfile・暗号化）／PDF（StaffInvoicePdf）／提出（StaffInvoiceFlow）。
 *   提出したあとは直せない（差し戻されたら直せる＝locked）。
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

        // 集め方の正本＝StaffInvoiceMonth（社員側の請求書チェック・PDFと同じ）。スタッフに見せるのは「確定」だけ・中止は出さない。
        $own = StaffInvoiceMonth::own($me, $month);
        $all = $own['all'];
        $allow = $own['allow'];
        $mine = $own['cases'];
        $draft = $own['draft'];
        $tentative = count(array_unique(array_map(fn ($c) => $c['ymd'],
            array_filter($all, fn ($c) => $c['status'] !== '確定' && empty($c['cancelled'])))));

        ['days' => $days, 'travels' => $travels, 'invoice' => $invoice] = self::monthRows($me, $ym, $mine, $allow);

        // スタッフ向けのお知らせ（社員向けの「要確認」はそのまま見せない）。
        $notes = [];
        if ($tentative) {
            $notes[] = 'まだ確定していないアサインが'.$tentative.'日あります。確定すると、ここに入ります（分からないときは担当にお知らせください）。';
        }
        $spare = array_filter($mine, fn ($c) => $c['dayType'] === '予備日');
        if ($spare) {
            $notes[] = '予備日のアサインは金額に入っていません。実際に出た日があれば担当にお知らせください。';
        }

        $expenses = $invoice ? $invoice->expenses : collect();

        // 提出・差し戻し・OK・格納（第2歩・2026-12-09 小沼さん）。税の分け方（10%対象・非課税）は PDF と同じ計算＝StaffInvoicePdf。
        $profile = StaffBillingProfile::find($me->id);
        $lines = $invoice ? StaffInvoiceFlow::lines($invoice, $own['person']) : StaffInvoicePdf::lines($draft, null);
        $status = $invoice?->status ?: 'draft';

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
            'expenseTotal' => (int) $expenses->sum(fn ($e) => StaffInvoicePdf::expenseClaim($e)),
            'hasUnsaved' => collect($travels)->contains('prefilled', true),
            'savedAt' => $invoice?->updated_at?->format('n/j H:i'),
            'deadline' => $month->copy()->addMonth()->day(5)->format('n/j'),
            'invoice' => $invoice,
            'status' => $status,
            'statusLabel' => StaffInvoice::LABELS[$status] ?? $status,
            'editable' => ! $invoice || $invoice->isEditable(),
            // 本人が「欠席した」を付けた仕事（2026-12-09 小沼さん）。
            'absent' => $own['absent'],
            'late' => $own['late'],
            'absenceReasons' => self::ABSENCE_REASONS,
            'lines' => $lines,
            // 請求元・振込先は「登録ずみか」だけ渡す（値は登録の画面でだけ出す）。
            'profileDone' => (bool) $profile?->isComplete(),
            'cannotSubmit' => StaffInvoiceFlow::cannotSubmit($invoice ?? new StaffInvoice(['status' => 'draft', 'ym' => $ym]), $profile, $lines),
            'expenseKinds' => StaffInvoicePdf::EXPENSE_KINDS,
            'items' => $invoice ? $invoice->items : collect(),
            'itemUnits' => StaffInvoiceItem::UNITS,
            'itemTotal' => $invoice ? (int) $invoice->items->sum(fn ($i) => $i->amount()) : 0,
            'taxTypes' => StaffInvoiceItem::TAX_TYPES,
            // 「手当を選ぶ」（2026-12-09 小沼さん：社員が手当を全部入れているとは限らない＝本人が足せるように）。
            'allowanceOptions' => self::allowanceOptions($month, $own['allow']),
            // 「📋 出勤簿から入れる」（2026-12-15）。時給は、前に入れた常勤勤務の単価を使う（無ければ空＝本人が入れる）。
            'lastHourly' => self::lastHourly((string) $me->id),
            // 出勤簿の欄は、スタッフ名簿で「常勤」にチェックがある人だけに出す（2026-12-15 小沼さん）。
            'isFulltime' => (bool) ($me->is_fulltime ?? false),
        ]);
    }

    /**
     * 働いた日のかたまりと、交通費の行（画面の③と、CSVのひな形で同じものを使う・2026-12-15）。
     *
     * @return array{days: array, travels: list<array>, invoice: ?StaffInvoice}
     */
    private static function monthRows(Person $me, string $ym, array $mine, array $allow): array
    {
        // 1日1かたまり（日付・案件・役割・実施形態）。
        $days = [];
        foreach ($mine as $c) {
            $days[$c['ymd']]['date'] = $c['date'];
            $days[$c['ymd']]['cases'][] = $c;
        }
        ksort($days);


        $invoice = StaffInvoice::with(['travels', 'expenses', 'items'])->where('staff_id', $me->id)->where('ym', $ym)->first();
        $saved = $invoice ? $invoice->travels->keyBy(fn ($t) => $t->date->format('Y-m-d')) : collect();
        // 交通費は会場ごとに覚える（2026-12-15 小沼さん・正本 TravelByVenue）。初めての会場の日は空のまま。
        $byVenue = TravelByVenue::memory((string) $me->id);

        // 交通費の行＝働いた日（確定のアサイン＋手当の記録の日）＋前に保存した日。
        $travelDates = collect(array_keys($days))
            ->merge(array_map(fn ($a) => $a['date'], $allow))
            ->merge($saved->keys())
            ->unique()->sort()->values();
        $travels = $travelDates->map(function ($ymd) use ($saved, $byVenue, $days) {
            $s = $saved->get($ymd);
            $d = Carbon::parse($ymd);
            $cases = $days[$ymd]['cases'] ?? [];
            $k = TravelByVenue::dayKey($cases);
            $known = (! $s && $k !== null) ? ($byVenue[$k] ?? null) : null;
            // 会場名と集合場所（集合形式）。どちらもいつでも出す（2026-12-15 小沼さん「集合場所はどこ」）。空なら「未定」。
            $places = array_values(array_unique(array_map(function ($c) {
                $p = trim((string) ($c['place'] ?? ''));
                $a = trim((string) ($c['assembly'] ?? ''));

                return ['place' => $p !== '' ? $p : '会場未定', 'assembly' => $a !== '' ? $a : '未定'];
            }, $cases), SORT_REGULAR));

            return [
                'ymd' => $ymd,
                'label' => $d->format('n/j').'('.['日', '月', '火', '水', '木', '金', '土'][$d->dayOfWeek].')',
                // その日の会場（何の日か分かるように小さく出す）。
                'place' => implode('／', array_map(fn ($x) => $x['place'], $places)),
                'assembly' => implode('／', array_map(fn ($x) => $x['assembly'], $places)),
                // 保存した行があればその値（空も「空」のまま）。無ければ、前に同じ会場で入れた金額。初めての会場は空。
                'amount' => $s ? $s->amount : ($known['amount'] ?? null),
                'memo' => $s ? (string) ($s->memo ?? '') : ($known['memo'] ?? ''),
                'prefilled' => $known !== null,
            ];
        })->all();

        return ['days' => $days, 'travels' => $travels, 'invoice' => $invoice];
    }

    /** CSV のひな形（その月の働いた日・交通費は今の値）。正本＝StaffInvoiceCsv（2026-12-15 小沼さん）。 */
    public function csvTemplate(Request $request)
    {
        $me = Auth::user();
        $month = $this->ownMonth((string) $request->query('ym'));
        $ym = $month->format('Y-m');
        $own = StaffInvoiceMonth::own($me, $month);
        ['days' => $days, 'travels' => $travels] = self::monthRows($me, $ym, $own['cases'], $own['allow']);
        $name = '請求書_'.$ym.'_交通費と手当.csv';

        return response(StaffInvoiceCsv::template($travels, $days), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"invoice_{$ym}.csv\"; filename*=UTF-8''".rawurlencode($name),
        ]);
    }

    /**
     * CSV を読み込んで ③ 交通費 と ⑤ 手当 に入れる（2026-12-15 小沼さん）。
     * ⚠ 1行でもおかしければ何も入れない（理由を全部返す）。交通費は書いた日だけ上書き（空の日は消さない）。
     */
    public function csvImport(Request $request)
    {
        $me = Auth::user();
        $request->validate([
            'ym' => ['required', 'date_format:Y-m'],
            'csv' => ['required', 'file', 'max:2048'],
        ], ['csv.required' => 'CSVファイルを選んでください。', 'csv.max' => 'CSVファイルが大きすぎます（2MBまで）。']);
        $month = $this->ownMonth((string) $request->input('ym'));
        if ($locked = $this->locked($me->id, $month)) {
            return $locked;
        }
        $ym = $month->format('Y-m');
        $own = StaffInvoiceMonth::own($me, $month);
        ['travels' => $travels] = self::monthRows($me, $ym, $own['cases'], $own['allow']);
        $kinds = [];
        foreach (self::allowanceOptions($month, $own['allow']) as $o) {
            $kinds[$o['kind']] = $o['amount'];
        }
        $recorded = [];
        foreach ($own['allow'] as $a) {
            $recorded[$a['kind'].'|'.$a['date']] = true;
        }
        $r = StaffInvoiceCsv::parse((string) file_get_contents($request->file('csv')->getRealPath()), $month,
            array_column($travels, 'ymd'), $kinds, $recorded);
        $back = redirect('/staff/invoice?ym='.$ym.'#csv');
        if (! $r['ok']) {
            return $back->withErrors(array_slice($r['errors'], 0, 30));
        }

        DB::transaction(function () use ($me, $ym, $month, $r) {
            $inv = $this->invoiceFor($me->id, $ym);
            foreach ($r['travel'] as $date => $t) {
                $row = $inv->travels()->whereDate('date', $date)->first();
                $memo = $t['memo'] !== '' ? $t['memo'] : ($row->memo ?? null);
                if ($row) {
                    $row->update(['amount' => $t['amount'], 'memo' => $memo]);
                } else {
                    $inv->travels()->create(['date' => $date, 'amount' => $t['amount'], 'memo' => $memo]);
                }
            }
            $sort = (int) $inv->items()->max('sort');
            foreach ($r['allowances'] as $a) {
                $inv->items()->create(['label' => StaffInvoiceCsv::allowanceLabel((int) $month->month, $a['kind'], $a['days']), 'qty' => $a['qty'], 'unit' => '回',
                    'unit_price' => $a['price'], 'tax_type' => '10', 'memo' => $a['memo'] !== '' ? $a['memo'] : null, 'sort' => ++$sort]);
            }
            $inv->touch();
        });

        $msg = 'CSVから入れました：交通費 '.count($r['travel']).'日・手当 '.count($r['allowances']).'行。';
        if ($r['skipped']) {
            $msg .= ' 入れなかったもの：'.implode('、', $r['skipped']).'。';
        }

        return $back->with('ok', $msg);
    }

    /** 前に入れた「常勤勤務」（単位＝時間）の単価。いちばん新しいもの。 */
    private static function lastHourly(string $staffId): ?int
    {
        $v = StaffInvoiceItem::query()
            ->whereIn('staff_invoice_id', StaffInvoice::where('staff_id', $staffId)->select('id'))
            ->where('unit', '時間')->where('label', 'like', '常勤%')
            ->orderByDesc('updated_at')->orderByDesc('id')->value('unit_price');

        return $v ? (int) $v : null;
    }

    /**
     * 出勤簿（貼り付け・CSV）を読み取る（2026-12-15 小沼さん）。保存はしない＝読んだ結果を返すだけ。
     * 画面が「⑤ 自分で足す品目」の入力欄に入れ、本人が確かめて「＋ 品目を足す」を押す（保存は saveItem の1か所）。
     * 読み方の正本＝TimesheetImport。
     */
    public function timesheet(Request $request)
    {
        $data = $request->validate([
            'ym' => ['required', 'date_format:Y-m'],
            'text' => ['required', 'string', 'max:300000'],
        ], ['text.required' => '出勤簿を貼り付けるか、CSVファイルを選んでください。']);
        $month = Carbon::createFromFormat('Y-m-d', $data['ym'].'-01');
        $r = TimesheetImport::parse($data['text'], (int) $month->year, (int) $month->month);
        if (! $r['ok']) {
            return response()->json($r, 422);
        }

        $places = CommuteFare::placesFor(Auth::user()->office ?? null);   // 拠点ごとの出社先（設定画面で変えられる）

        return response()->json([
            'ok' => true,
            'label' => TimesheetImport::label((int) $month->month, $r['days']),
            'qty' => TimesheetImport::hours($r['totalMinutes']),
            'dayCount' => count($r['days']),
            'totalText' => intdiv($r['totalMinutes'], 60).'時間'.($r['totalMinutes'] % 60 ? ($r['totalMinutes'] % 60).'分' : ''),
            // 通勤交通費（2026-12-15）：日ごとの場所の見当（無ければ null）と、場所ごとに前に入れた区間・往復運賃。
            'days' => array_map(fn ($d) => [
                'day' => $d['day'],
                'md' => $month->month.'/'.$d['day'].'('.['日', '月', '火', '水', '木', '金', '土'][(int) $month->copy()->day($d['day'])->dayOfWeek].')',
                'place' => CommuteFare::guess((string) $d['note'], $places),
            ], $r['days']),
            'places' => $places,   // 拠点ごと（東京＝Arena/One-Ikebukuro・ほか＝事務所）
            'commute' => (object) CommuteFare::memory((string) Auth::id(), Auth::user()->office ?? null),
        ]);
    }

    /**
     * 出勤簿から ⑤ に入れる（2026-12-15 小沼さん）：常勤勤務の時間の1行＋場所ごとの通勤交通費の行を、まとめて足す。
     * 品目名は ECS で作る（形をそろえる＝担当が見比べやすい）。在宅の日は交通費に入れない。正本＝CommuteFare。
     */
    public function saveTimesheet(Request $request)
    {
        $me = Auth::user();
        $in = $request->all();
        $places = CommuteFare::placesFor($me->office ?? null);   // 拠点ごとの出社先
        foreach (['unit_price'] as $k) {
            $in[$k] = str_replace([',', '，'], '', mb_convert_kana((string) ($in[$k] ?? ''), 'n'));
        }
        foreach (array_keys($places) as $p) {
            $in['fare'][$p] = str_replace([',', '，'], '', mb_convert_kana((string) ($in['fare'][$p] ?? ''), 'n'));
        }
        foreach ((array) ($in['other_fare'] ?? []) as $d => $v) {
            $in['other_fare'][$d] = str_replace([',', '，'], '', mb_convert_kana((string) $v, 'n'));
        }
        $data = validator($in, [
            'ym' => ['required', 'date_format:Y-m'],
            'with_hours' => ['nullable', 'boolean'],
            'label' => ['required_if:with_hours,1', 'nullable', 'string', 'max:150'],
            'qty' => ['required_if:with_hours,1', 'nullable', 'numeric', 'min:0.01', 'max:9999', 'decimal:0,2'],
            'unit_price' => ['required_if:with_hours,1', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'place' => ['nullable', 'array'],
            'place.*' => ['nullable', 'in:home,other,'.implode(',', array_keys($places))],
            'other_route' => ['nullable', 'array'],
            'other_route.*' => ['nullable', 'string', 'max:60'],
            'other_fare' => ['nullable', 'array'],
            'fare' => ['nullable', 'array'],
            'fare.*' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'route' => ['nullable', 'array'],
            'route.*' => ['nullable', 'string', 'max:60'],
        ], [
            'unit_price.required_if' => '時給（円）を入れてください。',
        ], ['unit_price' => '時給', 'fare.*' => '往復の運賃', 'route.*' => '区間'])->validate();
        $month = $this->ownMonth($data['ym']);
        if ($locked = $this->locked($me->id, $month)) {
            return $locked;
        }

        // 場所ごとに日を集める（月に無い日・在宅は入れない）。
        $last = (int) $month->copy()->endOfMonth()->day;
        $byPlace = [];
        $others = [];   // その他＝1日に両方回る日など。区間＋金額が同じ日はまとめて1行（覚えない）。
        foreach ((array) ($data['place'] ?? []) as $day => $p) {
            $day = (int) $day;
            if ($day < 1 || $day > $last) {
                continue;
            }
            if (isset($places[$p ?? ''])) {
                $byPlace[$p][] = $day;
            } elseif ($p === 'other') {
                $route = trim((string) ($data['other_route'][$day] ?? ''));
                $fare = (string) ($data['other_fare'][$day] ?? '');
                if ($route === '' || ! preg_match('/^\d{1,6}$/', $fare) || (int) $fare < 1) {
                    return back()->withErrors(['other_fare' => $month->month.'/'.$day.'（その他）の区間と金額を入れてください。'])->withInput();
                }
                $others[$route."\n".(int) $fare][] = $day;
            }
        }
        $lines = [];
        foreach ($byPlace as $p => $days) {
            $fare = (int) ($data['fare'][$p] ?? 0);
            if ($fare < 1) {
                return back()->withErrors(['fare' => $places[$p].' の往復の運賃を入れてください（'.count($days).'日あります）。'])->withInput();
            }
            $lines[] = ['label' => CommuteFare::label((int) $month->month, $places[$p], (string) ($data['route'][$p] ?? ''), $days),
                'qty' => count($days), 'unit' => '回', 'unit_price' => $fare, 'tax_type' => 'free', 'memo' => null];   // 交通費は非課税（③の交通費と同じ）
        }
        foreach ($others as $k => $days) {
            [$route, $fare] = explode("\n", $k);
            $lines[] = ['label' => CommuteFare::otherLabel((int) $month->month, $route, $days),
                'qty' => count($days), 'unit' => '回', 'unit_price' => (int) $fare, 'tax_type' => 'free', 'memo' => null];
        }
        $withHours = (bool) ($data['with_hours'] ?? false);
        if (! $withHours && $lines === []) {
            return back()->withErrors(['place' => '入れるものがありません（勤務時間にチェックを付けるか、出社した日の場所を選んでください）。'])->withInput();
        }

        DB::transaction(function () use ($me, $month, $data, $withHours, $lines) {
            $inv = $this->invoiceFor($me->id, $month->format('Y-m'));
            $sort = (int) $inv->items()->max('sort');
            if ($withHours) {
                $inv->items()->create(['label' => trim($data['label']), 'qty' => $data['qty'], 'unit' => '時間', 'unit_price' => (int) $data['unit_price'],
                    'tax_type' => '10', 'memo' => null, 'sort' => ++$sort]);
            }
            foreach ($lines as $l) {
                $inv->items()->create($l + ['sort' => ++$sort]);
            }
            $inv->touch();
        });

        $n = ($withHours ? 1 : 0) + count($lines);

        return redirect('/staff/invoice?ym='.$month->format('Y-m').'#items')->with('ok', '出勤簿から '.$n.' 行を足しました（勤務時間'.($withHours ? '' : 'なし').'・通勤交通費 '.count($lines).' 行）。');
    }

    /**
     * 「手当を選ぶ」の一覧（2026-12-09 小沼さん）。金額はその月の1日の金額（手当の種類と金額タブの正本＝StaffAllowances）。
     * recorded＝社員がこの月の手当の記録にもう入れている種類（選ぶと二重の注意を出す）。止めた手当は出さない。
     *
     * @param  list<array<string, mixed>>  $allow  本人のこの月の手当の記録
     * @return list<array{kind: string, amount: ?int, recorded: bool}>
     */
    public static function allowanceOptions(Carbon $month, array $allow): array
    {
        $recorded = array_flip(array_map(fn ($a) => (string) ($a['kind'] ?? ''), $allow));
        $out = [];
        foreach (\App\Support\StaffAllowances::kinds() as $kind => $_) {
            $out[] = ['kind' => (string) $kind, 'amount' => \App\Support\StaffAllowances::amountOn((string) $kind, $month->copy()), 'recorded' => isset($recorded[$kind])];
        }

        return $out;
    }

    /** 本人の請求書PDF（下書きでも見られる＝出す前に形を確かめる）。 */
    public function pdf(Request $request)
    {
        $me = Auth::user();
        abort_if(ReadOnlyAccounts::isReadOnly($me), 403);
        $month = $this->ownMonth((string) $request->query('ym'));
        $inv = StaffInvoice::firstOrNew(['staff_id' => $me->id, 'ym' => $month->format('Y-m')], ['status' => 'draft']);
        $bytes = StaffInvoiceFlow::pdf($inv, false);
        $name = StaffInvoicePdf::number($inv->ym, (string) (StaffBillingProfile::find($me->id)?->name ?: $me->name)).'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"invoice.pdf\"; filename*=UTF-8''".rawurlencode($name),
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    /** 提出（本人）。請求元・振込先がそろっていて、品目が1つ以上あるとき。締切を過ぎても止めない（印だけ）。 */
    public function submit(Request $request)
    {
        $me = Auth::user();
        $data = $request->validate(['ym' => ['required', 'date_format:Y-m']]);
        $month = $this->ownMonth($data['ym']);
        $back = redirect('/staff/invoice?ym='.$month->format('Y-m'));

        return DB::transaction(function () use ($me, $month, $back) {
            $inv = $this->invoiceFor($me->id, $month->format('Y-m'));
            $inv = StaffInvoice::with(['travels', 'expenses', 'items'])->lockForUpdate()->findOrFail($inv->id);
            $lines = StaffInvoiceFlow::lines($inv, $me);
            if ($why = StaffInvoiceFlow::cannotSubmit($inv, StaffBillingProfile::find($me->id), $lines)) {
                return $back->withErrors(['submit' => $why]);
            }
            StaffInvoiceFlow::submit($inv, $lines, $me);

            return $back->with('ok', '提出しました。会社でチェックします（差し戻しがあれば、この画面にコメントが出ます）。'
                .($inv->isLate() ? '※ 締切（翌月5日）を過ぎての提出です。' : ''));
        });
    }

    /** 請求元・振込先の登録（本人だけ・口座番号まで全部出すのはこの画面だけ）。 */
    public function profile()
    {
        $me = Auth::user();
        abort_if(ReadOnlyAccounts::isReadOnly($me), 403);
        $p = StaffBillingProfile::find($me->id);

        return view('staff_billing_profile', [
            'me' => $me,
            'p' => $p,
            'name' => (string) ($p?->name ?: $me->name),
            'fields' => StaffBillingProfile::FIELDS,
            'back' => '/staff/invoice'.(preg_match('/^\d{4}-\d{2}$/', (string) request('ym')) ? '?ym='.request('ym') : ''),
        ]);
    }

    public function saveProfile(Request $request)
    {
        $me = Auth::user();
        abort_if(ReadOnlyAccounts::isReadOnly($me), 403);
        // 全角の数字・ハイフンは半角に、空白は詰める（打ちまちがいで弾かないため）。
        $in = $request->all();
        foreach (['postal', 'tel', 'reg_no', 'bank_number'] as $k) {
            $in[$k] = preg_replace('/\s+/u', '', mb_convert_kana((string) ($in[$k] ?? ''), 'as'));
        }
        $in['reg_no'] = strtoupper((string) $in['reg_no']);
        $in['bank_holder'] = mb_convert_kana(trim((string) ($in['bank_holder'] ?? '')), 'KVC');   // ひらがな・半角カナ → 全角カナ
        $data = validator($in, [
            'name' => ['required', 'string', 'max:60'],
            'postal' => ['required', 'regex:/^\d{3}-?\d{4}$/'],
            'address' => ['required', 'string', 'max:200'],
            'building' => ['nullable', 'string', 'max:200'],
            'tel' => ['required', 'regex:/^[0-9-]{10,13}$/'],
            'email' => ['required', 'email', 'max:200'],
            'reg_no' => ['nullable', 'regex:/^T\d{13}$/'],
            'bank_name' => ['required', 'string', 'max:60'],
            'bank_branch' => ['required', 'string', 'max:60'],
            'bank_type' => ['required', 'in:普通,当座'],
            'bank_number' => ['required', 'regex:/^\d{4,8}$/'],
            'bank_holder' => ['required', 'string', 'max:60', 'regex:/^[ァ-ヶー・（）()．.\-\s　]+$/u'],
        ], [
            'postal.regex' => '郵便番号は「123-4567」の形で入れてください。',
            'tel.regex' => '電話番号は数字とハイフンで入れてください。',
            'reg_no.regex' => '登録番号は「T」と13けたの数字です（例 T1234567890123）。無ければ空のままで大丈夫です。',
            'bank_number.regex' => '口座番号は数字（4〜8けた）で入れてください。',
            'bank_holder.regex' => '口座名義はカタカナで入れてください。',
        ], array_map(fn ($v) => preg_replace('/（.*$/u', '', $v), StaffBillingProfile::FIELDS))->validate();
        if (preg_match('/^\d{7}$/', $data['postal'])) {
            $data['postal'] = substr($data['postal'], 0, 3).'-'.substr($data['postal'], 3);
        }

        $p = StaffBillingProfile::find($me->id) ?? new StaffBillingProfile(['staff_id' => $me->id]);
        $changed = [];
        foreach (array_keys(StaffBillingProfile::FIELDS) as $f) {
            $v = trim((string) ($data[$f] ?? ''));
            if ((string) ($p->{$f} ?? '') !== $v) {
                $changed[] = $f;
            }
            $p->{$f} = $v === '' ? null : $v;
        }
        $p->has_reg_no = trim((string) ($data['reg_no'] ?? '')) !== '';
        $p->save();
        // 直した記録（どの項目か、の名前だけ）。
        if ($changed) {
            StaffBillingAccess::log($me, (string) $me->id, 'edit', $changed);
        }

        return redirect('/staff/invoice/profile')->with('ok', '請求元・振込先を保存しました。毎月の請求書に使います。');
    }

    /** 交通費（日ごと）を保存。送られた日のぶんで丸ごと入れ替える（本人の分だけ）。 */
    /** 欠席の理由の選択肢（2026-12-09 小沼さん「体調不良とかで欠席した場合」）。 */
    public const ABSENCE_REASONS = ['体調不良', '本人の都合', 'その他'];

    /**
     * 「① 働いた日」で欠席を付ける・取り消す（2026-12-09 小沼さん）。
     * 付けた仕事は報酬・その仕事の手当から外れ、その日にほかの仕事が無ければ交通費の行も消す。
     * アサインそのものは消さない（請求書チェックに「欠席と申告」と出る＝社員が見て外す）。
     */
    public function absence(Request $request)
    {
        $me = Auth::user();
        abort_if(ReadOnlyAccounts::isReadOnly($me), 403);
        $data = $request->validate([
            'ym' => ['required', 'date_format:Y-m'],
            'key' => ['required', 'string', 'max:80', 'regex:/^\d{4}-\d{2}-\d{2}\|.+$/'],
            'reason' => ['nullable', 'in:'.implode(',', self::ABSENCE_REASONS)],
            'undo' => ['nullable', 'boolean'],
        ]);
        $month = $this->ownMonth($data['ym']);
        if ($locked = $this->locked($me->id, $month)) {
            return $locked;
        }
        // 自分の、この月の確定の仕事だけ（ほかの人・ほかの月の印は受け付けない）。
        $own = StaffInvoiceMonth::own($me, $month, false);
        $keys = array_map(fn ($c) => StaffInvoiceMonth::caseKey($c), $own['cases']);
        abort_unless(in_array($data['key'], $keys, true), 422);
        $date = substr($data['key'], 0, 10);
        $undo = (bool) ($data['undo'] ?? false);

        DB::transaction(function () use ($me, $month, $data, $undo, $date, $own) {
            $inv = $this->invoiceFor($me->id, $month->format('Y-m'));
            $rows = array_values(array_filter((array) ($inv->absences ?? []), fn ($r) => ($r['key'] ?? '') !== $data['key']));
            if (! $undo) {
                $rows[] = ['key' => $data['key'], 'reason' => (string) ($data['reason'] ?? '体調不良')];
                // その日にほかの仕事が残っていなければ、その日の交通費も消す。
                $absentKeys = array_flip(array_column($rows, 'key'));
                $left = array_filter($own['cases'], fn ($c) => $c['ymd'] === $date && ! isset($absentKeys[StaffInvoiceMonth::caseKey($c)]));
                if (! $left) {
                    $inv->travels()->whereDate('date', $date)->delete();
                }
            }
            $inv->absences = $rows;
            $inv->save();
        });

        return redirect('/staff/invoice?ym='.$month->format('Y-m'))
            ->with('ok', $undo ? Carbon::parse($date)->format('n/j').'の欠席を取り消しました。' : Carbon::parse($date)->format('n/j').'を欠席にしました。その日の報酬・手当・交通費は請求書に入りません。');
    }

    /**
     * 「① 働いた日」で遅刻を付ける・取り消す（2026-12-09 小沼さん）。減額は StaffInvoiceMonth::lateDeduction が自動で計算する。
     */
    public function late(Request $request)
    {
        $me = Auth::user();
        abort_if(ReadOnlyAccounts::isReadOnly($me), 403);
        $data = $request->validate([
            'ym' => ['required', 'date_format:Y-m'],
            'key' => ['required', 'string', 'max:80', 'regex:/^\d{4}-\d{2}-\d{2}\|.+$/'],
            'minutes' => ['required_without:undo', 'nullable', 'integer', 'min:1', 'max:720'],
            'notified' => ['nullable', 'boolean'],
            'undo' => ['nullable', 'boolean'],
        ]);
        $month = $this->ownMonth($data['ym']);
        if ($locked = $this->locked($me->id, $month)) {
            return $locked;
        }
        $own = StaffInvoiceMonth::own($me, $month, false);
        abort_unless(in_array($data['key'], array_map(fn ($c) => StaffInvoiceMonth::caseKey($c), $own['cases']), true), 422);
        $undo = (bool) ($data['undo'] ?? false);

        DB::transaction(function () use ($me, $month, $data, $undo) {
            $inv = $this->invoiceFor($me->id, $month->format('Y-m'));
            $rows = array_values(array_filter((array) ($inv->lates ?? []), fn ($r) => ($r['key'] ?? '') !== $data['key']));
            if (! $undo) {
                $rows[] = ['key' => $data['key'], 'minutes' => (int) $data['minutes'], 'notified' => (bool) ($data['notified'] ?? false)];
            }
            $inv->lates = $rows;
            $inv->save();
        });
        $md = Carbon::parse(substr($data['key'], 0, 10))->format('n/j');

        return redirect('/staff/invoice?ym='.$month->format('Y-m'))
            ->with('ok', $undo ? $md.'の遅刻を取り消しました。' : $md.'に遅刻（'.(int) $data['minutes'].'分）を入れました。減額は下の「② 報酬・手当」に入ります。');
    }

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
        if ($locked = $this->locked($me->id, $month)) {
            return $locked;
        }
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
            // 種類で税区分が変わる（交通費＝非課税／昼食費・その他＝10%内税・2026-12-09 小沼さん）。正本＝StaffInvoicePdf::EXPENSE_KINDS。
            'kind' => ['nullable', 'in:'.implode(',', array_keys(StaffInvoicePdf::EXPENSE_KINDS))],
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp,heic,heif', 'max:'.StaffInvoiceView::PHOTO_MAX_KB],
        ], [
            'photo.required' => 'レシート・領収書の写真を付けてください。',
            'photo.mimes' => '写真（jpg・png・heic など）を選んでください。',
            'photo.max' => '写真が大きすぎます（10MBまで）。',
        ]);
        $data['kind'] = StaffInvoicePdf::expenseKind($data['kind'] ?? null);   // 空＝その他
        $month = $this->ownMonth($data['ym']);
        if ($locked = $this->locked($me->id, $month)) {
            return $locked;
        }
        if (! str_starts_with($data['date'], $month->format('Y-m').'-')) {
            return back()->withErrors(['date' => $month->format('n').'月の日付を入れてください。'])->withInput();
        }

        // ⚠ 'local' ディスク＝storage/app/private（公開フォルダの外）。開くときは photo() を通す。
        $path = $request->file('photo')->store('staff_invoices/'.$me->id.'/'.$month->format('Y-m'), 'local');
        DB::transaction(function () use ($me, $month, $data, $path) {
            $inv = $this->invoiceFor($me->id, $month->format('Y-m'));
            $inv->expenses()->create(['date' => $data['date'], 'amount' => (int) $data['amount'], 'kind' => $data['kind'],
                'memo' => trim((string) ($data['memo'] ?? '')) ?: null, 'photo_path' => $path]);
            $inv->touch();
        });

        $back = redirect('/staff/invoice?ym='.$month->format('Y-m').'#expenses')->with('ok', '立替を下書きに足しました。');
        // 上限のある種類（昼食費＝税込770円）は、超えたら上限までを請求する（レシートの金額は残す・2026-12-09 小沼さん）。
        $cap = StaffInvoicePdf::EXPENSE_KINDS[$data['kind']][2];

        return $cap !== null && (int) $data['amount'] > $cap
            ? $back->with('warn', StaffInvoicePdf::EXPENSE_KINDS[$data['kind']][0].'の上限（税込'.number_format($cap).'円）を超えています。請求できるのは'.number_format($cap).'円までなので、請求書には'.number_format($cap).'円で載ります（レシートの金額は注釈で残ります）。')
            : $back;
    }

    /**
     * 自分で足す品目を1つ足す・直す（id があれば直す・2026-12-09 小沼さん）。常勤のぶんなど、ECSのアサインに無い仕事。
     * 金額＝数量×単価（円未満切り捨て）。提出前と差し戻し中だけ。
     */
    public function saveItem(Request $request)
    {
        $me = Auth::user();
        $in = $request->all();
        foreach (['qty', 'unit_price'] as $k) {
            $in[$k] = str_replace([',', '，'], '', mb_convert_kana((string) ($in[$k] ?? ''), 'n'));
        }
        $data = validator($in, [
            'ym' => ['required', 'date_format:Y-m'],
            'id' => ['nullable', 'integer'],
            'label' => ['required', 'string', 'max:150'],
            'qty' => ['required', 'numeric', 'min:0.01', 'max:9999', 'decimal:0,2'],
            'unit' => ['required', 'string', 'max:20'],
            'unit_price' => ['required', 'integer', 'min:1', 'max:1000000'],
            'tax_type' => ['required', 'in:'.implode(',', array_keys(StaffInvoiceItem::TAX_TYPES))],
            'memo' => ['nullable', 'string', 'max:200'],
        ], [
            'label.required' => '品目（例 常勤勤務 11/5・12）を入れてください。',
            'qty.decimal' => '数量は小数第2位まで入れられます（例 7.5）。',
        ], ['label' => '品目', 'qty' => '数量', 'unit' => '単位', 'unit_price' => '単価', 'tax_type' => '税区分'])->validate();
        $month = $this->ownMonth($data['ym']);
        if ($locked = $this->locked($me->id, $month)) {
            return $locked;
        }
        DB::transaction(function () use ($me, $month, $data) {
            $inv = $this->invoiceFor($me->id, $month->format('Y-m'));
            $row = ['label' => trim($data['label']), 'qty' => $data['qty'], 'unit' => trim($data['unit']), 'unit_price' => (int) $data['unit_price'],
                'tax_type' => $data['tax_type'], 'memo' => trim((string) ($data['memo'] ?? '')) ?: null];
            if (! empty($data['id'])) {
                // 本人のこの月の品目だけ直せる（ほかの人・ほかの月の番号は 404）。
                $item = $inv->items()->whereKey((int) $data['id'])->first();
                abort_if(! $item, 404);
                $item->update($row);
            } else {
                $inv->items()->create($row + ['sort' => (int) $inv->items()->max('sort') + 1]);
            }
            $inv->touch();
        });

        return redirect('/staff/invoice?ym='.$month->format('Y-m').'#items')->with('ok', empty($data['id']) ? '品目を足しました。' : '品目を直しました。');
    }

    /** 自分で足した品目を1つ消す（本人の分だけ・提出前と差し戻し中だけ）。 */
    public function deleteItem(int $id)
    {
        $me = Auth::user();
        $it = StaffInvoiceItem::with('invoice')->find($id);
        abort_if(! $it || ! $it->invoice || $it->invoice->staff_id !== $me->id, 404);
        $ym = $it->invoice->ym;
        if (! $it->invoice->isEditable()) {
            return redirect('/staff/invoice?ym='.$ym)->withErrors(['locked' => '提出したあとは直せません（差し戻されたら直せます）。']);
        }
        $it->delete();
        $it->invoice->touch();

        return redirect('/staff/invoice?ym='.$ym.'#items')->with('ok', '品目を1つ消しました。');
    }

    /** 立替を1件消す（本人の分だけ・写真も消す）。 */
    public function deleteExpense(int $id)
    {
        $me = Auth::user();
        $e = StaffInvoiceExpense::with('invoice')->find($id);
        abort_if(! $e || ! $e->invoice || $e->invoice->staff_id !== $me->id, 404);
        $ym = $e->invoice->ym;
        if (! $e->invoice->isEditable()) {
            return redirect('/staff/invoice?ym='.$ym)->withErrors(['locked' => '提出したあとは直せません（差し戻されたら直せます）。']);
        }
        // ⚠ 格納ずみ（photo_path が ''）のときは消さない＝空の名前で delete を呼ばない。
        if ((string) $e->photo_path !== '') {
            Storage::disk('local')->delete($e->photo_path);
        }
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
        // 格納ずみ＝サーバーからは消して、ドライブにある（2026-12-15）。社員ならドライブの写真へ。
        if ((string) $e->photo_path === '') {
            abort_unless($isEmployee && $e->drive_file_url, 404);

            return redirect()->away($e->drive_file_url);
        }
        abort_unless(Storage::disk('local')->exists($e->photo_path), 404);

        return Storage::disk('local')->response($e->photo_path, null, ['Cache-Control' => 'private, max-age=0, no-store']);
    }

    /** 本人が直せる月か（今月〜13か月前）。外れていたら 422。 */
    private function ownMonth(string $ym): Carbon
    {
        abort_unless(in_array($ym, StaffInvoiceView::monthOptions(), true), 422);

        return Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
    }

    /** 提出したあと（差し戻し以外）は直せない。直せないときは画面に戻すレスポンス、直せるなら null。 */
    private function locked(string $staffId, Carbon $month)
    {
        $inv = StaffInvoice::where('staff_id', $staffId)->where('ym', $month->format('Y-m'))->first();

        return $inv && ! $inv->isEditable()
            ? redirect('/staff/invoice?ym='.$month->format('Y-m'))->withErrors(['locked' => '提出したあとは直せません（差し戻されたら直せます）。'])
            : null;
    }

    private function invoiceFor(string $staffId, string $ym): StaffInvoice
    {
        return StaffInvoice::firstOrCreate(['staff_id' => $staffId, 'ym' => $ym], ['status' => 'draft']);
    }
}
