<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\Setting;
use App\Models\StaffBillingProfile;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceCheck;
use App\Support\Lodging;
use App\Support\OfficeScope;
use App\Support\ReadOnlyAccounts;
use App\Support\StaffAllowances;
use App\Support\StaffBillingAccess;
use App\Support\StaffInvoiceDraft;
use App\Support\StaffInvoiceFlow;
use App\Support\StaffInvoiceMonth;
use App\Support\StaffInvoiceView;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * 請求書チェック・手当管理表（/staff-invoice-check）。2026-10-13 baba要望（最初の名前は「スタッフ別アサイン（請求書チェック）」）。
 * 1人ぶんの明細の正本＝App\Support\PersonMonthCases（社員別アサイン一覧と同じ）。
 *
 * 【なぜ作ったか】スタッフから請求書をもらったら、アサイン表の人数の隣に四角を書いて
 *   「請求書を出したよ」「チェックしたよ」を手で埋めていた。アサイン表は案件ごとの並びなので、
 *   1人ぶんを請求書と突き合わせるのが大変（名前が見つからない人もいる）。
 *   → 月を選ぶと、スタッフごとに「その月のアサイン（日付・案件・役割・状態）」が並び、
 *     📨請求書・✅チェック済の印を押せる画面にした。印は押した瞬間に保存（押し忘れ事故を防ぐ）。
 *
 * 【出すもの】その月にアサイン（キャンセル以外）がある**スタッフ**（社員は請求書を出さないので出さない）。
 *   ⚠ 名簿と名前が合わずに取込で飛ばされた人は、アサインが無いのでここにも出ない
 *     （アサイン表の取込の画面の「名簿に無い名前」を見る）。
 * 【見る・押す】社員以上（ルートのグループが tier:employee）。拠点で絞る＝OfficeScope。
 */
class StaffInvoiceCheckController extends Controller
{
    public function index(Request $request)
    {
        $office = OfficeScope::filter($request);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('ym'))
            ? Carbon::createFromFormat('Y-m-d', $request->query('ym').'-01')->startOfDay()
            : Carbon::today()->startOfMonth();
        $ym = $month->format('Y-m');

        $staffQuery = OfficeScope::applyToPeople(Person::staff(), $office);
        $staffIds = $staffQuery->pluck('id')->all();

        // その月のアサイン明細＋手当の記録（集め方の正本＝StaffInvoiceMonth＝スタッフ本人の請求書画面と同じ・2026-12-09）。
        $mb = StaffInvoiceMonth::build($staffIds, $month);
        $byStaff = $mb['byStaff'];
        $people = $mb['people'];
        $checks = StaffInvoiceCheck::where('ym', $ym)->get()->keyBy('staff_id');

        // NEW＝この月より前に「確定」の稼働が1つも無い人（2026-12-09 小沼さん「請求書にNEWを付ける」）。
        //   見るのは PersonMonthCases と同じ assignments（状態＝確定）。中止になった案件のぶんは数えない。
        $workedBefore = StaffInvoiceMonth::workedBefore($people->keys()->all(), $month);

        $allowRows = $mb['allowRows'];
        $allowByStaff = $mb['allowByStaff'];
        // スタッフが自分で入れた交通費・立替（下書き・2026-12-09 小沼さん）。見るだけ。
        $ownInvoices = StaffInvoiceView::forEmployee($people->keys()->all(), $ym);
        // ECSで出した請求書の状態（提出・差し戻し・OK・格納・第2歩）と、請求元が登録ずみか・登録番号の有無だけ（値は渡さない）。
        $submitted = StaffInvoice::where('ym', $ym)->whereIn('staff_id', $people->keys()->all())->where('status', '!=', 'draft')->get()->keyBy('staff_id');
        $profiles = StaffBillingProfile::whereIn('staff_id', $people->keys()->all())->get(['staff_id', 'has_reg_no'])->keyBy('staff_id');

        $list = [];
        // アサインがある人＋手当だけある人（例：レクチャーだけの月）。
        foreach ($byStaff->keys()->merge($allowByStaff->keys())->unique() as $sid) {
            $p = $people->get($sid);
            if (! $p) {
                continue;
            }
            $cases = $byStaff->get($sid, []);
            $myAllow = $allowByStaff->get($sid, collect())->values()->all();
            if (! $cases && ! $myAllow) {
                continue;
            }
            $c = $checks->get($sid);
            $confirmed = count(array_filter($cases, fn ($x) => $x['status'] === '確定' && empty($x['cancelled'])));
            $list[] = [
                'id' => $sid,
                'name' => (string) $p->name,   // 🧪お試しスタッフは「🧪お試しスタッフ」のまま出す（見分けるため）
                'kana' => (string) ($p->name_kana ?? ''),
                // 🧪お試しスタッフか（2026-12-17 小沼さん）。一覧には出す（請求書の流れを試すため）が、上の件数には数えない。
                'trial' => \App\Support\TrialStaff::isTrial($p),
                'office' => (string) ($p->office ?? ''),
                'cases' => $cases,
                // 中止になった案件は数えない（一覧には【案件中止】で出す・2026-10-21 baba）。
                'confirmed' => $confirmed,
                // この月がはじめての稼働（前の月までに確定が無く・この月に確定がある）＝名前の横に NEW（2026-12-09 小沼さん）。
                'isNew' => $confirmed > 0 && ! isset($workedBefore[$sid]),
                // 人ごとの日給（空＝標準）。入力欄に今の値を出す（2026-12-09 小沼さん）。
                'rates' => ['リアル' => $p->daily_rate_real, 'オンライン' => $p->daily_rate_online],
                'liveCount' => count(array_filter($cases, fn ($x) => empty($x['cancelled']))),
                'received' => $c?->received_at ? ['at' => $c->received_at->format('n/j H:i'), 'by' => (string) $c->received_by] : null,
                'checked' => $c?->checked_at ? ['at' => $c->checked_at->format('n/j H:i'), 'by' => (string) $c->checked_by] : null,
                'copyText' => self::copyText((string) $p->name, $month, $cases),
                // 請求書に出てくるはずの品目（マニュアルの書き方・標準単価の目安）。正本＝StaffInvoiceDraft。
                // 人ごとの日給が入っていれば、標準の代わりにそれで数える（2026-12-09 小沼さん）。
                'draft' => StaffInvoiceMonth::draft($p, $cases, $myAllow),
                // スタッフ本人がECSで入れた交通費・立替（下書き・無ければ null・2026-12-09 小沼さん）。
                'own' => $ownInvoices[$sid] ?? null,
                'ecs' => $ecs = self::ecsInvoice($submitted->get($sid)),
                // 本人が足した手当のうち、社員の手当の記録にも同じ種類があるもの（二重かも・2026-12-09 小沼さん）。
                'ownAllowDup' => self::ownAllowDup($ecs, $myAllow),
                // ECSの今の計算と、スタッフが出した請求書の差（2026-12-09 小沼さん）。出していない人は null。
                'diff' => self::ecsDiff($submitted->get($sid), $p, $ym),
                // 本人が「欠席した」を付けた仕事（2026-12-09 小沼さん）＝社員が見てアサインを外す。
                'absent' => self::absentList($submitted->get($sid), $cases),
                // 本人が「遅刻した」を付けた仕事と減額（2026-12-09 小沼さん）。
                'late' => self::lateList($submitted->get($sid), $cases, $p),
                'hasProfile' => $profiles->has($sid),
                'hasRegNo' => (bool) $profiles->get($sid)?->has_reg_no,
                'allowances' => $myAllow,
            ];
        }
        // 並びは読み（name_kana）順＝請求書の束をあいうえお順で見やすく。読みが無ければ名前。
        // ただし（2026-12-09 小沼さん）：① チェック待ち（📨あり・✅まだ・差し戻し中ではない）を上に、
        //   ② 📨も✅も付いた人（チェック済み）は下に。そのほか（まだ届いていない・差し戻し中）はまん中。
        $tier = fn ($r) => $r['received'] && $r['checked'] ? 2
            : (($r['received'] && (($r['ecs']['status'] ?? '') !== 'returned')) ? 0 : 1);
        usort($list, fn ($a, $b) => [$tier($a), $a['kana'] ?: $a['name']] <=> [$tier($b), $b['kana'] ?: $b['name']]);

        // タブ（手当の記録／請求書チェック・2026-10-13）。前の月・次の月は拠点とタブを持ち回る。
        // はじめに出すのは「請求書チェック」（2026-10-14 baba「手当は請求書担当の人が見ているので、請求書チェックを前に戻す」）。
        // ⚠ 10/13〜10/14 は手当の記録が先だった。手当の記録は ?tab=allowances。
        // 「スタッフ日当一覧」（?tab=rates・2026-12-09 小沼さん）＝在籍スタッフ全員の日給を一覧で見る・直す。
        // 「⚙ 手当の種類と金額」（?tab=kinds・2026-12-09 小沼さん）＝見るのは社員以上・変えるのは管理者以上。
        $tab = in_array($request->query('tab'), ['allowances', 'rates', 'kinds'], true) ? (string) $request->query('tab') : 'check';
        $officeQ = $request->filled('office') ? '&office='.urlencode((string) $request->query('office')) : '';
        $tabQ = '&tab='.$tab;
        $base = '/staff-invoice-check?ym=';

        return view('staff_invoice_check', [
            'month' => $month,
            'tab' => $tab,
            'tabUrls' => ['allowances' => $base.$ym.$officeQ.'&tab=allowances', 'check' => $base.$ym.$officeQ.'&tab=check', 'rates' => $base.$ym.$officeQ.'&tab=rates',
                'kinds' => $base.$ym.$officeQ.'&tab=kinds'],
            'kindTable' => $tab === 'kinds' ? StaffAllowances::kindTable() : [],
            'canEditKinds' => in_array(Auth::user()->permission ?? '', ['manager', 'admin'], true),
            // スタッフ日当一覧（2026-12-09 小沼さん）。拠点の在籍スタッフ全員・よみがな順。空欄＝標準（StaffInvoiceDraft::BASE）。
            'rateList' => OfficeScope::applyToPeople(Person::staff()->notTrial(), $office)->inService()   // 🧪お試しは出さない（12/17）
                ->orderByRaw("case when coalesce(nullif(name_kana, ''), '') = '' then 1 else 0 end")->orderBy('name_kana')->orderBy('name')
                ->get(['id', 'name', 'name_kana', 'office', 'daily_rate_real', 'daily_rate_online']),
            'baseRates' => StaffInvoiceDraft::BASE,
            'prevUrl' => $base.$month->copy()->subMonth()->format('Y-m').$officeQ.$tabQ,
            'nextUrl' => $base.$month->copy()->addMonth()->format('Y-m').$officeQ.$tabQ,
            'ym' => $ym,
            'office' => $office,
            'list' => $list,
            'folderUrl' => (string) Setting::get(self::FOLDER_KEY, ''),
            // 請求書の提出を知らせるチャットワークの部屋（空＝送らない）と、管理者以上か（部屋を決める・請求元を全部見る）。
            'invoiceRoom' => (string) Setting::get(StaffInvoiceFlow::ROOM_KEY, ''),
            'isManager' => in_array(Auth::user()->permission ?? '', ['manager', 'admin'], true) && ! ReadOnlyAccounts::isReadOnly(Auth::user()),
            // 手当の記録（この月・全員ぶん）と、入力欄の選択肢（2026-10-13）。
            'allowances' => $allowRows,
            // よみがな（名前で探す欄で、ひらがなでも探せるように・2026-10-15 baba要望）
            'staffKana' => $people->map(fn ($p) => (string) ($p->name_kana ?? ''))->all(),
            'allowanceKinds' => StaffAllowances::kinds(),   // 止めた種類は出さない（2026-12-09）
            'allowanceHints' => StaffAllowances::hints(),
            'allowanceSwitchable' => StaffAllowances::SWITCHABLE,
            'allowanceNeedsAmount' => StaffAllowances::needsAmountKinds(),
            // 入力欄：案件を選ぶと、その案件にアサインされたスタッフがチェックで並ぶ（2026-10-13 baba
            // 「案件を選んだらアサインされていたスタッフで絞る・複数チェックして同じ内容を入れたい」）。
            // 名前を打って候補から足すとき用に、拠点の在籍スタッフ全員も渡す（案件登録のセールス欄と同じ仕組み）。
            'formStaff' => OfficeScope::applyToPeople(Person::staff(), $office)->where('active', true)
                ->orderByRaw("case when coalesce(nullif(name_kana, ''), '') = '' then 1 else 0 end")->orderBy('name_kana')->orderBy('name')
                ->get(['id', 'name'])->map(fn ($p) => ['id' => $p->id, 'name' => (string) $p->name])->values(),
            'formProjects' => self::formProjects($list),
            // 🧪お試しスタッフは件数に入れない（行は出す・2026-12-17 小沼さん）。
            'counts' => (function () use ($list) {
                $real = array_filter($list, fn ($r) => ! $r['trial']);

                return [
                    'all' => count($real),
                    'received' => count(array_filter($real, fn ($r) => $r['received'])),
                    'checked' => count(array_filter($real, fn ($r) => $r['checked'])),
                ];
            })(),
        ]);
    }

    /** 請求書PDFの置き場所（Googleフォームで集めたPDFのフォルダ）のURLを入れる鍵。 */
    public const FOLDER_KEY = 'staff_invoice_folder_url';

    /**
     * 請求書PDFの置き場所のURLを保存（2026-10-13 baba「Googleフォームで送ってもらっているPDFの格納先URLを置きたい」）。
     * 空で保存すると消える。http(s) のURLだけ受け付ける（変な文字をリンクにしないため）。
     */
    public function saveFolder(Request $request)
    {
        $data = $request->validate(['url' => ['nullable', 'url:http,https', 'max:500']]);
        Setting::put(self::FOLDER_KEY, trim((string) ($data['url'] ?? '')));

        return back()->with('ok', ($data['url'] ?? '') !== '' ? '請求書PDFの置き場所を保存しました。' : '請求書PDFの置き場所を消しました。');
    }

    /**
     * 人ごとの日給を保存（2026-12-09 小沼さん）。空で保存＝標準（リアル 9,000円・オンライン 6,000円）に戻す。
     * スタッフだけ（社員は請求書を出さない）。使うところ＝StaffInvoiceDraft（請求書の目安）。
     */
    public function saveRate(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'string', 'exists:people,id'],
            'daily_rate_real' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'daily_rate_online' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        $p = Person::staff()->whereKey($data['staff_id'])->first();
        abort_if(! $p, 404);
        // ⚠ 「いつから（上がった日）」は 12/9 に一度作って、同じ日に小沼さん判断でやめた（列も消した）。
        $p->daily_rate_real = isset($data['daily_rate_real']) ? (int) $data['daily_rate_real'] : null;
        $p->daily_rate_online = isset($data['daily_rate_online']) ? (int) $data['daily_rate_online'] : null;
        $p->save();

        return back()->with('ok', $p->name.'さんの日給を保存しました（空欄は標準の金額で数えます）。');
    }

    /** 📨／✅ の印を付ける・外す（押した瞬間に保存）。 */
    public function mark(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'string', 'exists:people,id'],
            'ym' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'field' => ['required', 'in:received,checked'],
            'on' => ['required', 'boolean'],
        ]);
        $me = Auth::user();
        $row = StaffInvoiceCheck::firstOrNew(['staff_id' => $data['staff_id'], 'ym' => $data['ym']]);
        $on = (bool) $data['on'];
        $row->{$data['field'].'_at'} = $on ? now() : null;
        $row->{$data['field'].'_by'} = $on ? (string) ($me->name ?? '') : null;
        $row->save();

        return response()->json([
            'ok' => true,
            'at' => $on ? $row->{$data['field'].'_at'}->format('n/j H:i') : '',
            'by' => $on ? (string) $row->{$data['field'].'_by'} : '',
        ]);
    }

    /**
     * 手当の入力欄の「案件」＝この月にスタッフがアサインされている案件（日付順）と、その案件のスタッフ。
     *
     * @return list<array{id:string, ymd:string, label:string, staff: list<array{id:string, name:string, role:string}>}>
     */
    private static function formProjects(array $list): array
    {
        $out = [];
        foreach ($list as $r) {
            foreach ($r['cases'] as $c) {
                $out[$c['projectId']] ??= ['id' => $c['projectId'], 'ymd' => $c['ymd'],
                    'label' => $c['date'].' '.$c['name'].($c['client'] !== '' ? '／'.\App\Support\ClientName::withSama($c['client']) : ''), 'staff' => []];
                $out[$c['projectId']]['staff'][$r['id']] = ['id' => $r['id'], 'name' => $r['name'],
                    'role' => preg_replace('/（.*?）/u', '', $c['role'])];
            }
        }
        usort($out, fn ($a, $b) => [$a['ymd'], $a['label']] <=> [$b['ymd'], $b['label']]);

        return array_map(fn ($p) => ['staff' => array_values($p['staff'])] + $p, $out);
    }

    /** 1人ぶんの明細をコピーする文（請求書と見比べる・チャットに貼る用）。表や罫線は使わない。 */
    private static function copyText(string $name, Carbon $month, array $cases): string
    {
        // 件数には中止になった案件を入れない（一覧には【案件中止】で出す・2026-10-21 baba）。
        $stopped = count(array_filter($cases, fn ($c) => ! empty($c['cancelled'])));
        $lines = [$name.'さん '.$month->format('n月').'のアサイン '.(count($cases) - $stopped).'件'
            .($stopped ? '（ほかに中止 '.$stopped.'件）' : '')];
        foreach ($cases as $c) {
            $lines[] = $c['date'].' '.$c['name'].($c['client'] !== '' ? '／'.\App\Support\ClientName::withSama($c['client']) : '')
                .($c['dayType'] !== '' && $c['dayType'] !== '本番' ? '［'.$c['dayType'].'］' : '')
                .'　'.$c['role'].($c['status'] !== '確定' ? '（'.$c['status'].'）' : '')
                .($c['cancelled'] ? '【案件中止】' : '')
                .self::detailLine($c);
        }

        return implode("\n", $lines);
    }

    /** 2行目＝「　リアルロング／前泊有／集合 7:00・解散 18:00／会場住所」（無い項目は書かない）。 */
    public static function detailLine(array $c): string
    {
        $time = trim(($c['meet'] !== '' ? '集合 '.$c['meet'] : '').($c['meet'] !== '' && $c['leave'] !== '' ? '・' : '').($c['leave'] !== '' ? '解散 '.$c['leave'] : ''));
        $bits = array_filter([$c['format'], Lodging::stayLabel($c['lodging'] ?? ''), $time, $c['place']], fn ($v) => $v !== '');

        return $bits ? "\n　".implode('／', $bits) : '';
    }

    /** 画面に出す「ECSで出した請求書」の状態（値は個人情報を含まない）。下書きは null。 */
    /**
     * いまの段階（名前の横の札・2026-12-09 小沼さん）。[文字, 見た目の種類]。
     * まだ届いていない／チェック待ち／再提出・チェック待ち／差し戻し中／チェック済み（ECSで出した人は OK・格納の状態）。
     */
    public static function phase(array $r): array
    {
        $st = $r['ecs']['status'] ?? '';
        if ($st === 'returned') {
            return ['↩ 差し戻し中', 'returned'];
        }
        if ($st === 'stored') {
            return ['📁 OK・格納済み', 'done'];
        }
        if ($st === 'approved') {
            return ['✅ OK（格納まだ）', 'done'];
        }
        if ($r['received'] && $r['checked']) {
            return ['✅ チェック済み', 'done'];
        }
        if ($r['received']) {
            return ! empty($r['ecs']['wasReturned']) ? ['🔁 再提出・チェック待ち', 'again'] : ['📨 チェック待ち', 'wait'];
        }

        return ['まだ届いていない', 'none'];
    }

    /**
     * ECSが今つくる明細と、スタッフが提出した請求書（提出したときの写し）の差（2026-12-09 小沼さん）。
     * 1行ずつ「品目名と金額」で見比べる。交通費・立替は見比べない（ECSに金額が無い）。
     * 本人が足した品目はECS側に入れない＝「請求書にだけある」として差に出る（12/9 小沼さん）。
     * ほかに差になるのは「提出のあとで社員がアサイン・手当を直した」ぶん。
     * 返り値＝null（ECSで出していない）／['same'=>bool, 'onlyEcs'=>[...], 'onlyStaff'=>[...], 'ecsTotal'=>int, 'staffTotal'=>int]。
     */
    public static function ecsDiff(?StaffInvoice $inv, \App\Models\Person $p, string $ym): ?array
    {
        if (! $inv || ! is_array($inv->snapshot) || ! isset($inv->snapshot['rows'])) {
            return null;
        }
        try {
            $inv->loadMissing(['travels', 'expenses', 'items']);
            $now = \App\Support\StaffInvoicePdf::lines(StaffInvoiceMonth::own($p, \App\Support\StaffInvoiceFlow::month($ym), false)['draft'], $inv);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
        // 交通費は見比べない（12/9 小沼さん：ECSにはいくらかかるかが入っていない＝スタッフが入れたものしかない）。
        // 立替も同じ（ECSは金額を知らない）。
        $noTravel = fn (array $rows) => array_values(array_filter($rows, fn ($r) => ! str_starts_with((string) $r['label'], '交通費')
            && ! str_starts_with((string) $r['label'], '立替')));
        // ECS側に「本人が足した品目」は入れない（12/9 小沼さん：足した品目があるのに「一致」と出ていた）
        // ＝本人が足した品目は「請求書にだけある」として出る。
        $nowRows = array_values(array_filter($noTravel($now['rows']), fn ($r) => empty($r['own'])));
        $subRows = $noTravel($inv->snapshot['rows']);
        $key = fn ($r) => (string) $r['label'].'｜'.(int) $r['amount'];
        $a = array_map($key, $nowRows);
        $b = array_map($key, $subRows);
        // 同じものを1つずつ消していく（同じ行が2つある場合も数が合うように）。
        $onlyEcs = [];
        foreach ($a as $k) {
            $i = array_search($k, $b, true);
            if ($i === false) {
                $onlyEcs[] = $k;
            } else {
                unset($b[$i]);
            }
        }
        $fmt = fn ($k) => preg_replace_callback('/｜(-?\d+)$/u', fn ($m) => ' '.number_format((int) $m[1]).'円', $k);

        return [
            'same' => ! $onlyEcs && ! $b,
            'onlyEcs' => array_map($fmt, $onlyEcs),
            'onlyStaff' => array_map($fmt, array_values($b)),
            // 合計も交通費をのぞいて比べる
            'ecsTotal' => (int) array_sum(array_column($nowRows, 'amount')),
            'staffTotal' => (int) array_sum(array_column($subRows, 'amount')),
        ];
    }

    /**
     * 本人が足した品目のうち「手当の名前：…」で始まり、社員の手当の記録にも同じ種類がある手当の名前（2026-12-09 小沼さん）。
     *
     * @param  list<array<string, mixed>>  $allow
     * @return list<string>
     */
    public static function ownAllowDup(?array $ecs, array $allow): array
    {
        if (! $ecs || empty($ecs['ownRows'])) {
            return [];
        }
        $recorded = array_unique(array_map(fn ($a) => (string) ($a['kind'] ?? ''), $allow));
        $out = [];
        foreach ($ecs['ownRows'] as $or) {
            foreach ($recorded as $kind) {
                if ($kind !== '' && str_starts_with((string) $or['label'], $kind.'：')) {
                    $out[$kind] = $kind;
                }
            }
        }

        return array_values($out);
    }

    /**
     * 本人が付けた欠席を「11/14 謎解きゲーム（体調不良）」の形で。出した請求書が無ければ空。
     *
     * @return list<string>
     */
    public static function absentList(?StaffInvoice $inv, array $cases): array
    {
        $out = [];
        foreach ((array) ($inv?->absences ?? []) as $r) {
            $key = (string) ($r['key'] ?? '');
            $c = collect($cases)->first(fn ($c) => StaffInvoiceMonth::caseKey($c) === $key);
            $md = \Illuminate\Support\Carbon::parse(substr($key, 0, 10))->format('n/j');
            $out[] = $md.' '.($c['name'] ?? 'アサインが外れた仕事').'（'.(string) ($r['reason'] ?? '').'）';
        }

        return $out;
    }

    /**
     * 本人が付けた遅刻を「11/7 戦国運動会 40分遅刻（−1,800円）」の形で。出した請求書が無ければ空。
     *
     * @return list<string>
     */
    public static function lateList(?StaffInvoice $inv, array $cases, \App\Models\Person $p): array
    {
        $out = [];
        foreach ((array) ($inv?->lates ?? []) as $r) {
            $key = (string) ($r['key'] ?? '');
            $c = collect($cases)->first(fn ($c) => StaffInvoiceMonth::caseKey($c) === $key);
            $md = \Illuminate\Support\Carbon::parse(substr($key, 0, 10))->format('n/j');
            $min = (int) ($r['minutes'] ?? 0);
            if (! $c) {
                $out[] = $md.' アサインが外れた仕事 '.$min.'分遅刻';

                continue;
            }
            $calc = StaffInvoiceMonth::lateDeduction($c, \App\Models\Project::find($c['projectId']), $p, $min, (bool) ($r['notified'] ?? false));
            $out[] = $md.' '.$c['name'].' '.$min.'分遅刻'.($calc['exempt'] ? '（10分以内・前もって連絡＝減額なし）'
                : (! $calc['hours'] ? '（集合・解散の時刻が無い＝減額は手当の記録に「遅刻の減額」で入れてください）' : '（−'.number_format($calc['amount']).'円）'));
        }

        return $out;
    }

    private static function ecsInvoice(?StaffInvoice $inv): ?array
    {
        if (! $inv) {
            return null;
        }

        return [
            'id' => $inv->id,
            'status' => (string) $inv->status,
            'label' => StaffInvoice::LABELS[$inv->status] ?? (string) $inv->status,
            'submittedAt' => $inv->submitted_at?->format('n/j H:i') ?? '',
            'late' => $inv->isLate(),
            'wasReturned' => (bool) $inv->was_returned,
            'returnComment' => (string) ($inv->return_comment ?? ''),
            'returnedBy' => (string) ($inv->returned_by ?? ''),
            'returnedAt' => $inv->returned_at ? $inv->returned_at->format('n/j H:i') : '',
            'approvedBy' => (string) ($inv->approved_by ?? ''),
            'storedAt' => $inv->stored_at?->format('n/j H:i') ?? '',
            'storedUrl' => (string) ($inv->drive_file_url ?? ''),
            'storedName' => (string) ($inv->drive_file_name ?? ''),
            'storeError' => (string) ($inv->store_error ?? ''),
            'total' => (int) (($inv->snapshot ?? [])['total'] ?? 0),
            // 本人が自分で足した品目（常勤のぶんなど）＝チェックしやすいように目立たせる（2026-12-09 小沼さん）。
            'ownRows' => array_values(array_filter(($inv->snapshot ?? [])['rows'] ?? [], fn ($r) => ! empty($r['own']))),
        ];
    }

    /** ECSで出された請求書を1つ取る（提出後のものだけ）。 */
    private static function submittedInvoice(int $id): StaffInvoice
    {
        $inv = StaffInvoice::find($id);
        abort_if(! $inv || $inv->status === 'draft', 404);

        return $inv;
    }

    /**
     * 請求書PDFを開く（社員以上）。管理者以上は全部入り（開いたら記録に残す）、社員は住所・振込先を伏せた確認用。
     * 見るだけ専用の共有アカウントは開けない。
     */
    public function invoicePdf(int $id)
    {
        $me = Auth::user();
        abort_if(ReadOnlyAccounts::isReadOnly($me), 403);
        $inv = self::submittedInvoice($id);
        $full = StaffBillingAccess::canViewFull($me, (string) $inv->staff_id);
        if ($full && (string) $me->id !== (string) $inv->staff_id) {
            StaffBillingAccess::log($me, (string) $inv->staff_id, 'pdf');
        }
        $bytes = StaffInvoiceFlow::pdf($inv, ! $full);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$inv->id.'.pdf"',
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    /** ✅ OK → そのままドライブに格納（置けなければ「OK・格納まだ」で、あとから「格納する」でやり直す）。 */
    public function approve(int $id)
    {
        $inv = self::submittedInvoice($id);
        if (! in_array($inv->status, ['submitted', 'approved'], true)) {
            return back()->withErrors(['invoice' => $inv->status === 'stored' ? 'もう格納ずみです。' : 'いまはOKにできない状態です（差し戻し中など）。']);
        }
        $me = Auth::user();
        StaffInvoiceFlow::approve($inv, $me);
        $res = StaffInvoiceFlow::store($inv->refresh(), $me);

        return $res['ok'] ? back()->with('ok', $res['message']) : back()->withErrors(['store' => 'OKにしました。ただし'.$res['message']]);
    }

    /** 格納のやり直し（OKのあと、ドライブに置けなかったとき）。 */
    public function store(int $id)
    {
        $inv = self::submittedInvoice($id);
        abort_unless($inv->status === 'approved', 422);
        $res = StaffInvoiceFlow::store($inv, Auth::user());

        return $res['ok'] ? back()->with('ok', $res['message']) : back()->withErrors(['store' => $res['message']]);
    }

    /** 差し戻し（コメント必須・本人の画面に出る）。 */
    public function returnBack(Request $request, int $id)
    {
        $data = $request->validate(['comment' => ['required', 'string', 'max:1000']], ['comment.required' => '差し戻す理由を書いてください（スタッフの画面に出ます）。']);
        $inv = self::submittedInvoice($id);
        if (! in_array($inv->status, ['submitted', 'approved'], true)) {
            return back()->withErrors(['invoice' => '格納ずみ・差し戻し中の請求書は差し戻せません。']);
        }
        StaffInvoiceFlow::returnBack($inv, Auth::user(), trim($data['comment']));

        return back()->with('ok', '差し戻しました（スタッフの請求書の画面にコメントが出ます）。');
    }

    /** 請求元・振込先を見る（管理者以上・口座番号は下4けた・見たら記録に残す）。 */
    public function profile(string $staffId)
    {
        $me = Auth::user();
        abort_unless(StaffBillingAccess::canViewFull($me, $staffId), 403);
        $staff = Person::staff()->whereKey($staffId)->first();
        abort_if(! $staff, 404);
        $p = StaffBillingProfile::find($staffId);
        if ($p) {
            StaffBillingAccess::log($me, $staffId, 'view');
        }

        return view('staff_billing_profile_view', ['staff' => $staff, 'p' => $p, 'fields' => StaffBillingProfile::FIELDS]);
    }

    /** 請求書の提出を知らせるチャットワークの部屋（管理者以上・空＝送らない）。 */
    public function saveRoom(Request $request)
    {
        $data = $request->validate(['room' => ['nullable', 'regex:/^\d{1,20}$/']], ['room.regex' => '部屋の番号（数字だけ）を入れてください。']);
        Setting::put(StaffInvoiceFlow::ROOM_KEY, trim((string) ($data['room'] ?? '')));

        return back()->with('ok', ($data['room'] ?? '') !== '' ? '請求書の知らせを送る部屋を保存しました。' : '請求書の知らせの部屋を空にしました（送りません）。');
    }
}
