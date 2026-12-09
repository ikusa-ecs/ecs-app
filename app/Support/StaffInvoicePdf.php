<?php

namespace App\Support;

use App\Models\Person;
use App\Models\StaffBillingProfile;
use App\Models\StaffInvoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;

/**
 * スタッフの請求書PDF（正本・2026-12-09 小沼さん）。書き方は INVOY のマニュアル（26年5月～）に合わせる。
 *   取引先＝株式会社IKUSA 御中／請求書番号＝「yymm請求書_氏名」（yymm＝勤務月）／発行日＝勤務月の月末／お支払期限＝翌月末
 *   件名＝「氏名_m月勤務分」
 *
 * 【税（スタッフがよく間違えるところ）】
 *   報酬・手当＝10%内税（税込みの金額のまま書く）／交通費＝非課税
 *   立替＝種類しだい（EXPENSE_KINDS・2026-12-09 小沼さん）：交通費（新幹線など）＝非課税／昼食費・その他（物品など）＝10%内税
 *   「10%対象 X円（うち消費税 Y円）」の Y＝floor(X×10/110)（端数切捨て）。遅刻の減額（マイナスの品目）は10%対象から引く。
 *
 * 【品目】報酬・手当＝StaffInvoiceDraft の品目そのまま（計算し直さない）。本人が足した品目（常勤のぶんなど）＝税区分どおり。交通費＝日数が少なければ1日1行、多ければ1行にまとめる。
 * 【PDFのつくり】dompdf（composer）＋フォント BIZ UDPゴシック（resources/fonts・SIL OFL＝同梱してよい）。
 * ⚠ 社員（permission=employee）に見せるときは masked＝住所・振込先を伏せる。全部見せるのは本人・管理者以上・ドライブへの格納だけ。
 */
final class StaffInvoicePdf
{
    public const CLIENT = '株式会社IKUSA';

    /** 交通費を1日1行で書く日数の上限（これより多ければ1行にまとめる）。 */
    public const TRAVEL_ROWS_MAX = 6;

    /** 立替の種類 => [画面の名前, 税（'10'＝10%内税／'free'＝非課税）, 上限（税込・注意だけ）]。正本。 */
    public const EXPENSE_KINDS = [
        'travel' => ['交通費（新幹線など）', 'free', null],
        'lunch' => ['昼食費', '10', 770],
        'other' => ['その他（物品など）', '10', null],
    ];

    /**
     * 立替で請求できる金額（2026-12-09 小沼さん）。上限のある種類（昼食費＝税込770円）は、超えたら上限まで。
     * レシートの金額（amount）はそのまま残し、請求書には上限の金額を載せて注釈を付ける。
     */
    public static function expenseClaim($e): int
    {
        $cap = self::EXPENSE_KINDS[self::expenseKind($e->kind)][2] ?? null;

        return $cap !== null ? min((int) $e->amount, (int) $cap) : (int) $e->amount;
    }

    /** 上限を超えたときの注釈（超えていなければ空）。 */
    public static function expenseCapNote($e): string
    {
        $cap = self::EXPENSE_KINDS[self::expenseKind($e->kind)][2] ?? null;

        return $cap !== null && (int) $e->amount > $cap
            ? '（レシート'.number_format((int) $e->amount).'円・上限'.number_format($cap).'円まで請求）'
            : '';
    }

    public static function expenseKind(?string $kind): string
    {
        return isset(self::EXPENSE_KINDS[(string) $kind]) ? (string) $kind : 'other';
    }

    /**
     * 品目と税の合計（個人情報は入れない＝提出のときにそのまま snapshot に残す）。
     *
     * @return array{rows: list<array{label:string, qty:string, price:?int, amount:int, tax:string}>, taxable:int, tax:int, free:int, total:int}
     */
    public static function lines(array $draft, ?StaffInvoice $inv): array
    {
        $rows = [];
        foreach ($draft['items'] ?? [] as $it) {
            $rows[] = ['label' => (string) $it['label'], 'qty' => (string) $it['qty'], 'price' => (int) $it['price'], 'amount' => (int) $it['amount'], 'tax' => '10'];
        }
        // 本人が自分で足した品目（常勤のぶんなど）。own＝社員のチェック画面で目立たせる印。
        foreach ($inv ? $inv->items : [] as $it) {
            $rows[] = ['label' => (string) $it->label.($it->memo ? '（'.$it->memo.'）' : ''), 'qty' => $it->qtyText().$it->unit,
                'price' => (int) $it->unit_price, 'amount' => $it->amount(), 'tax' => $it->tax_type === 'free' ? 'free' : '10', 'own' => true];
        }
        $md = fn ($d) => Carbon::parse($d)->format('n/j');

        $travels = $inv ? $inv->travels->filter(fn ($t) => (int) $t->amount > 0)->sortBy('date')->values() : collect();
        // 区間（本人が入れたメモ）もPDFに書く（2026-12-09 小沼さん：区間を入れてもらっているのでPDFにも）。
        $route = fn ($t) => trim((string) $t->memo);
        if ($travels->count() > 0 && $travels->count() <= self::TRAVEL_ROWS_MAX) {
            foreach ($travels as $t) {
                $r = $route($t);
                $rows[] = ['label' => '交通費：'.$md($t->date).($r !== '' ? '（'.$r.'）' : ''), 'qty' => '1回', 'price' => (int) $t->amount, 'amount' => (int) $t->amount, 'tax' => 'free'];
            }
        } elseif ($travels->count() > self::TRAVEL_ROWS_MAX) {
            // 「交通費：11/3、6、10（新宿〜幕張本郷）」の書き方（同じ月は日だけ）。区間ごとに1行。金額が全部同じなら単価も書く。
            foreach ($travels->groupBy($route) as $r => $group) {
                $label = [];
                $lastMonth = null;
                foreach ($group as $t) {
                    $d = $t->date;
                    $label[] = $lastMonth === $d->month ? (string) $d->day : $d->format('n/j');
                    $lastMonth = $d->month;
                }
                $amounts = $group->pluck('amount')->map(fn ($a) => (int) $a)->unique();
                $rows[] = ['label' => '交通費：'.implode('、', $label).($r !== '' ? '（'.$r.'）' : ''), 'qty' => $group->count().'回',
                    'price' => $amounts->count() === 1 ? $amounts->first() : null, 'amount' => (int) $group->sum('amount'), 'tax' => 'free'];
            }
        }

        foreach ($inv ? $inv->expenses : [] as $e) {
            [$name, $tax] = self::EXPENSE_KINDS[self::expenseKind($e->kind)];
            $short = preg_replace('/（.*$/u', '', $name);
            $claim = self::expenseClaim($e);
            $rows[] = ['label' => '立替（'.$short.'）：'.$md($e->date).($e->memo ? ' '.$e->memo : '').self::expenseCapNote($e), 'qty' => '1件',
                'price' => $claim, 'amount' => $claim, 'tax' => $tax];
        }

        return self::totals($rows);
    }

    /** 10%対象・うち消費税・非課税・合計。 */
    public static function totals(array $rows): array
    {
        $taxable = 0;
        $free = 0;
        foreach ($rows as $r) {
            if ($r['tax'] === 'free') {
                $free += $r['amount'];
            } else {
                $taxable += $r['amount'];
            }
        }

        return ['rows' => $rows, 'taxable' => $taxable, 'tax' => intdiv(max(0, $taxable) * 10, 110), 'free' => $free, 'total' => $taxable + $free];
    }

    /** 請求書番号（例 2611請求書_山田太郎）。氏名の空白は詰める。 */
    public static function number(string $ym, string $name): string
    {
        return Carbon::createFromFormat('Y-m-d', $ym.'-01')->format('ym').'請求書_'.preg_replace('/[\s　]+/u', '', $name);
    }

    /**
     * ドライブに置くときのファイル名：{【修正】}{【NEW】}{【番号有】}yymm請求書_氏名.pdf
     * 【修正】＝一度差し戻された／【NEW】＝この月がはじめての稼働／【番号有】＝登録番号（T番号）がある。
     */
    public static function fileName(StaffInvoice $inv, string $name, bool $isNew, bool $hasRegNo): string
    {
        $name = preg_replace('/[\\\\\/:*?"<>|]/u', '', $name);

        return ($inv->was_returned ? '【修正】' : '').($isNew ? '【NEW】' : '').($hasRegNo ? '【番号有】' : '').self::number($inv->ym, $name).'.pdf';
    }

    /**
     * PDFに渡す中身。$lines は lines() の返り値（提出後は snapshot）。
     * $masked＝住所・振込先を伏せる（社員の確認用）。
     */
    public static function data(Person $staff, ?StaffBillingProfile $profile, string $ym, array $lines, bool $masked): array
    {
        $month = Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
        $name = trim((string) ($profile?->name ?: $staff->name));
        $p = fn (string $f) => trim((string) ($profile?->{$f} ?? ''));

        return [
            'number' => self::number($ym, $name),
            'issued' => $month->copy()->endOfMonth()->format('Y年n月j日'),
            'due' => $month->copy()->addMonthNoOverflow()->endOfMonth()->format('Y年n月j日'),
            'subject' => preg_replace('/[\s　]+/u', '', $name).'_'.$month->format('n').'月勤務分',
            'client' => self::CLIENT,
            'masked' => $masked,
            'from' => [
                'name' => $name,
                'postal' => $masked ? '' : $p('postal'),
                'address' => $masked ? '' : $p('address'),
                'building' => $masked ? '' : $p('building'),
                'tel' => $masked ? '' : $p('tel'),
                'email' => $masked ? '' : $p('email'),
                'reg_no' => $p('reg_no'),
            ],
            'bank' => $masked ? null : [
                'name' => $p('bank_name'), 'branch' => $p('bank_branch'), 'type' => $p('bank_type'),
                'number' => $p('bank_number'), 'holder' => $p('bank_holder'),
            ],
        ] + $lines;
    }

    public static function html(array $data): string
    {
        return view('pdf.staff_invoice_pdf', ['d' => $data, 'fontDir' => self::fontDir()])->render();
    }

    /** PDFの中身（バイト列）。 */
    public static function render(array $data): string
    {
        $cache = storage_path('fonts');
        if (! is_dir($cache)) {
            @mkdir($cache, 0775, true);
        }
        // 日本語フォントは文字が多いので、はじめて使うとき（フォントの寸法表を storage/fonts に作るとき）にメモリを多く使う。
        // 128MB だと足りずに止まった（2026-12-09）＝このときだけ 512MB まで広げる。
        $limit = (string) ini_get('memory_limit');
        if ($limit !== '-1' && self::bytes($limit) < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }
        $o = new Options;
        $o->setChroot([self::fontDir()]);
        $o->setFontDir($cache);
        $o->setFontCache($cache);
        $o->setIsRemoteEnabled(false);
        $o->setDefaultFont('bizud');
        $pdf = new Dompdf($o);
        $pdf->loadHtml(self::html($data), 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        return (string) $pdf->output();
    }

    /** "128M" → バイト数。 */
    private static function bytes(string $v): int
    {
        $n = (int) $v;

        return match (strtoupper(substr(trim($v), -1))) {
            'G' => $n * 1024 ** 3,
            'M' => $n * 1024 ** 2,
            'K' => $n * 1024,
            default => $n,
        };
    }

    private static function fontDir(): string
    {
        return resource_path('fonts');
    }
}
