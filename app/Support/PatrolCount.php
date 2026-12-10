<?php

namespace App\Support;

/**
 * 「巡回 合計」に足す数の正本（2026-12-10 小沼さん「巡回 合計があってない」）。
 *
 * 巡回の欄（patrol）に数があればそれ。空で、担当の欄（note）が数字だけ（「4」「巡4」「巡回4」「4回」）なら、
 * それを巡回の数として数える（担当の欄に巡回の数を書いてしまう人がいるため。1/20 本能寺のFC 3人＝「4」）。
 * 担当が「関丸」などの文字なら 0。⚠ JS（assign_sheet.blade の ecsPatrolOf）も同じ決めにしている。
 */
class PatrolCount
{
    public static function of($patrol, $note): int
    {
        if ($patrol !== null && $patrol !== '') {
            return max(0, (int) $patrol);
        }
        $n = trim(mb_convert_kana((string) $note, 'ns'));
        if (preg_match('/^(巡回?)?\s*(\d+)\s*回?$/u', $n, $m)) {
            return (int) $m[2];
        }

        return 0;
    }
}
