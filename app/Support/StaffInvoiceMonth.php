<?php

namespace App\Support;

use App\Models\Person;
use App\Models\StaffAllowance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 「その月の、スタッフごとのアサイン明細＋手当の記録」を集める（正本・2026-12-09 小沼さん）。
 * 使う画面＝請求書チェック（社員・/staff-invoice-check）／スタッフの請求書（本人・/staff/invoice）。
 * ⚠ 社員側とスタッフ側で集め方を別々に書かない（片方だけ直して金額が食い違う事故を防ぐ）。
 *   明細の正本＝PersonMonthCases、金額の正本＝StaffInvoiceDraft。ここはその2つに渡す材料をそろえるだけ。
 */
final class StaffInvoiceMonth
{
    /**
     * @param  list<string>  $staffIds
     * @return array{byStaff: Collection, allowByStaff: Collection, allowRows: list<array<string, mixed>>, allowanceProjectIds: list<string>,
     *               people: Collection, projects: Collection, contentNames: Collection}
     */
    public static function build(array $staffIds, Carbon $month): array
    {
        $from = $month->copy()->startOfMonth()->startOfDay();
        $to = $month->copy()->endOfMonth()->startOfDay();

        // 前日設営・リハの手当を、アサインから手当の記録へ自動で入れておく（何度開いても同じ・消した行は入れ直さない）。
        StaffAllowances::syncAuto($from, $to, $staffIds);

        // 手当の記録（運転・スライド・事前レクチャー・前日設営・リハ・その他・2026-10-13）。この月の日付のもの。消した行は出さない。
        $allowances = StaffAllowance::whereIn('staff_id', $staffIds)->whereNull('dismissed_at')
            ->whereDate('date', '>=', $from->format('Y-m-d'))
            ->whereDate('date', '<=', $to->format('Y-m-d'))
            ->orderBy('date')->orderBy('id')->get();

        // 1人ぶんの明細の正本＝PersonMonthCases（社員別アサイン一覧と同じもの）。
        $built = PersonMonthCases::build($staffIds, $from, $allowances->pluck('project_id')->filter()->all());
        $byStaff = collect($built['byPerson']);
        $projects = $built['projects'];
        $contentNames = $built['contentNames'];
        $people = Person::whereIn('id', $byStaff->keys()->merge($allowances->pluck('staff_id'))->unique())
            ->get(['id', 'name', 'name_kana', 'office', 'nearest_station', 'daily_rate_real', 'daily_rate_online'])->keyBy('id');

        $projectNames = $projects->map(fn ($p) => ProjectContentName::of($p, $contentNames, (string) $p->project_name))->all();
        $staffNames = $people->map(fn ($p) => (string) $p->name)->all();
        $projectClients = $projects->map(fn ($p) => trim((string) ($p->client ?? '')))->all();
        $allowRows = $allowances->map(fn ($a) => StaffAllowances::row($a, $projectNames, $staffNames, $projectClients))->values()->all();

        return [
            'byStaff' => $byStaff,
            'allowByStaff' => collect($allowRows)->groupBy('staffId'),
            'allowRows' => $allowRows,
            'people' => $people,
            'projects' => $projects,
            'contentNames' => $contentNames,
        ];
    }

    /** 人ごとの日給（空＝標準）。StaffInvoiceDraft::build の $rates に渡す形。 */
    public static function rates(Person $p): array
    {
        return ['リアル' => $p->daily_rate_real, 'オンライン' => $p->daily_rate_online];
    }

    /** 請求書の品目・合計（正本＝StaffInvoiceDraft）。社員側もスタッフ側もここを通す。 */
    public static function draft(Person $p, array $cases, array $allowances): array
    {
        return StaffInvoiceDraft::build($cases, (string) ($p->nearest_station ?? ''), $allowances, self::rates($p));
    }
}
