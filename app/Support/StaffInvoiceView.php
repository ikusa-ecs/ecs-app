<?php

namespace App\Support;

use App\Models\StaffInvoice;
use App\Models\StaffInvoiceTravel;
use Illuminate\Support\Carbon;

/**
 * スタッフが自分で作る請求書（/staff/invoice・2026-12-09 小沼さん）の小さな決まりごと。
 *   ・はじめに開く月／選べる月の幅
 *   ・交通費の「前回の金額」（新しい日にあらかじめ入れておく値）
 *   ・社員側（請求書チェック）に出す「本人が入れた交通費・立替」の形
 */
final class StaffInvoiceView
{
    /** さかのぼって選べる月数（終わった案件の約13か月ぶんと同じ考え方）。 */
    public const BACK_MONTHS = 13;

    /** 写真の大きさの上限（KB）。スマホの写真がそのまま入る大きさ。 */
    public const PHOTO_MAX_KB = 10240;

    /**
     * はじめに開く月。締切は翌月5日＝5日までは前の月、6日からは今月（2026-12-09 小沼さん）。
     */
    public static function defaultMonth(?Carbon $today = null): Carbon
    {
        $today = ($today ?? Carbon::today())->copy();

        return $today->day <= 5 ? $today->startOfMonth()->subMonth() : $today->startOfMonth();
    }

    /** 選べる月（新しい順・今月〜13か月前）。 */
    public static function monthOptions(?Carbon $today = null): array
    {
        $m = ($today ?? Carbon::today())->copy()->startOfMonth();
        $out = [];
        for ($i = 0; $i <= self::BACK_MONTHS; $i++) {
            $out[] = $m->copy()->subMonths($i)->format('Y-m');
        }

        return $out;
    }

    /** ?ym= を、選べる月の中に収める（外れていたら、はじめに開く月）。 */
    public static function resolveMonth(?string $ym, ?Carbon $today = null): Carbon
    {
        if (is_string($ym) && in_array($ym, self::monthOptions($today), true)) {
            return Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
        }

        return self::defaultMonth($today);
    }

    /** 本人が最後に入れた交通費（金額・区間）。新しい日にあらかじめ入れておく。無ければ null。 */
    public static function lastTravel(string $staffId): ?array
    {
        $t = StaffInvoiceTravel::query()
            ->whereIn('staff_invoice_id', StaffInvoice::where('staff_id', $staffId)->select('id'))
            ->whereNotNull('amount')
            ->orderByDesc('date')->orderByDesc('id')->first();

        return $t ? ['amount' => (int) $t->amount, 'memo' => (string) ($t->memo ?? '')] : null;
    }

    /**
     * 社員側（請求書チェック）に出す、スタッフ本人が入れた交通費・立替（見るだけ）。
     *
     * @param  list<string>  $staffIds
     * @return array<string, array{travelTotal:int, travelDays:int, overCap:list<string>, expenses:list<array<string, mixed>>, expenseTotal:int, updatedAt:string}>
     */
    public static function forEmployee(array $staffIds, string $ym): array
    {
        if (! $staffIds) {
            return [];
        }
        $out = [];
        $invoices = StaffInvoice::with(['travels', 'expenses', 'items'])->where('ym', $ym)->whereIn('staff_id', $staffIds)->get();
        foreach ($invoices as $inv) {
            $travels = $inv->travels->whereNotNull('amount');
            if ($travels->isEmpty() && $inv->expenses->isEmpty() && $inv->items->isEmpty()) {
                continue;
            }
            $out[$inv->staff_id] = [
                'travelTotal' => (int) $travels->sum('amount'),
                'travelDays' => $travels->where('amount', '>', 0)->count(),
                'overCap' => $travels->where('amount', '>', StaffInvoiceDraft::TRAVEL_CAP)
                    ->map(fn ($t) => $t->date->format('n/j').' '.number_format($t->amount).'円')->values()->all(),
                'expenses' => $inv->expenses->map(fn ($e) => [
                    'md' => $e->date->format('n/j'),
                    'kind' => StaffInvoicePdf::EXPENSE_KINDS[StaffInvoicePdf::expenseKind($e->kind)][0],
                    'amount' => StaffInvoicePdf::expenseClaim($e),
                    'capNote' => StaffInvoicePdf::expenseCapNote($e),
                    'memo' => (string) ($e->memo ?? ''),
                    // 格納ずみ＝ドライブの写真（サーバーからは消してある・2026-12-15）。まだなら ECS の中の写真。
                    'photoUrl' => $e->drive_file_url ?: ((string) $e->photo_path !== '' ? '/staff/invoice/photo/'.$e->id : null),
                ])->values()->all(),
                'expenseTotal' => (int) $inv->expenses->sum(fn ($e) => StaffInvoicePdf::expenseClaim($e)),
                // 本人が自分で足した品目（常勤のぶんなど・2026-12-09 小沼さん）。チェック画面で目立たせる。
                'items' => $inv->items->map(fn ($i) => ['label' => (string) $i->label, 'qty' => $i->qtyText().$i->unit,
                    'amount' => $i->amount(), 'tax' => $i->tax_type === 'free' ? '非課税' : '10%内税'])->values()->all(),
                'updatedAt' => $inv->updated_at?->format('n/j H:i') ?? '',
            ];
        }

        return $out;
    }
}
