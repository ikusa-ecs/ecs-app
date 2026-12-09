<?php

namespace App\Support;

use App\Models\SheetSync;
use Carbon\Carbon;
use Throwable;

/**
 * アサイン表に書いてある「D」の名前を、案件IDごとに返す（2026-12-09 小沼さん）。
 *
 * 【なぜ要るか】
 *   ARENA場所貸しなどは、Dがスタッフさん・AJさん（名簿に無い人）のことが多い。
 *   取込は名簿に無い名前を入れない（PastProjectImportController::assignmentsFromPeople）ので、
 *   ECSでは「D未定」になる。→ リマインドの文面では、表に書いてある名前を出す。
 *
 * 【読み方】ECSに毎朝届くアサイン表の受信箱（sheet_syncs）の中身を、取込と同じ読み方（MonthlySheetReader）で読む。
 *   どの列がどの案件かは、受信箱が覚えている project_ids（列→案件ID）でつなぐ。
 *   ⚠ 読むだけ。ECSのデータは変えない。読めなくてもリマインドは止めない（空を返す）。
 */
final class SheetDirectorNames
{
    /**
     * @param  int  $monthsBack  何か月前のタブから読むか（収支は終わった案件なので前の月も要る）
     * @return array<string, string> [案件ID => 'D の名前（複数なら「・」でつなぐ）']
     */
    public static function byProject(int $monthsBack = 2): array
    {
        $out = [];
        try {
            $from = Carbon::today()->subMonths($monthsBack)->format('Y-m');
            foreach (SheetSync::where('period', '>=', $from)->get() as $sync) {
                $ids = (array) ($sync->project_ids ?? []);
                if ($ids === [] || ! is_array($sync->rows)) {
                    continue;
                }
                foreach (MonthlySheetReader::read($sync->rows)['cases'] as $case) {
                    $pid = (string) ($ids[(string) $case['col']] ?? '');
                    if ($pid === '') {
                        continue;
                    }
                    $names = [];
                    foreach ($case['people'] as $p) {
                        $raw = trim((string) ($p['role'] ?? ''));
                        $role = $raw === '' ? null : (AssignmentRole::fromLabel($raw) ?? AssignmentRole::guessFromLabel($raw));
                        if ($role === 'D') {
                            $names[] = trim((string) $p['name']);
                        }
                    }
                    $names = array_values(array_unique(array_filter($names)));
                    if ($names !== []) {
                        $out[$pid] = implode('・', $names);
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $out;
    }
}
