<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * リマインドを送る日（＝会社が開いている日）の数え方（2026-12-09 小沼さん「土日祝日はお休み」）。
 * 休み＝土日と祝日（祝日の正本＝JapaneseHolidays）。
 */
final class WorkDays
{
    public static function isOff(Carbon $day): bool
    {
        return $day->isWeekend() || JapaneseHolidays::nameFor($day) !== null;
    }

    /** $from の次の開いている日（$from は数えない）。 */
    public static function next(Carbon $from): Carbon
    {
        $d = $from->copy()->startOfDay()->addDay();
        while (self::isOff($d)) {
            $d->addDay();
        }

        return $d;
    }

    /** 開いている日を $n 日進めた日。 */
    public static function add(Carbon $from, int $n): Carbon
    {
        $d = $from->copy()->startOfDay();
        for ($i = 0; $i < $n; $i++) {
            $d = self::next($d);
        }

        return $d;
    }
}
