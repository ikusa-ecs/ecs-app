<?php

namespace App\Support;

use App\Models\CountDeadlineReminderLog;
use App\Models\Setting;
use Carbon\Carbon;

/**
 * 人数確定リマインド・収支未入力リマインドを「平日10時に自動で送るか」のスイッチ（2026-12-09 小沼さん）。
 *
 * 【なぜスイッチにしたか】
 *   2026-09-15 に、たまっていた41件が翌朝いっぺんに飛びそうになり、自動をやめた（baba「一旦やめたい」）。
 *   12/9 に ECS 連絡用の部屋ができ、小沼さんが「10時に自動で」と決めた。
 *   ただし営業さん・D を部屋に招待し終わるまでは送りたくない＝**デプロイと始める日を切り離す**ため、
 *   設定画面のスイッチにした。**既定＝切（送らない）**。
 *
 * 【スイッチを入れた瞬間にすること】
 *   人数確定リマインドの「2週間前をもう過ぎたのに送っていない案件」を、送ったことにする（小沼さん決定）。
 *   ＝最初の朝に何十件もまとめて飛ばない。ちょうど14日前の案件は残す（その朝に送る）。
 *   ⚠ 収支未入力リマインドは、たまっている分も最初の朝にまとめて送る（小沼さん決定）。
 */
final class AutoReminders
{
    public const KEY = 'chatwork_auto_reminders';

    /** 送る時刻（平日・日本時間）。 */
    public const AT = '10:00';

    public static function on(): bool
    {
        return (string) Setting::get(self::KEY, '0') === '1';
    }

    /** 今日、自動で送るか＝スイッチが入っていて、土日祝ではない（2026-12-09 小沼さん「土日祝日はお休み」）。 */
    public static function shouldRunToday(): bool
    {
        return self::on() && ! WorkDays::isOff(Carbon::today());
    }

    /**
     * スイッチを保存する。切→入のときだけ、たまっている人数確定の案件を送ったことにする。
     *
     * @return int 送ったことにした件数
     */
    public static function set(bool $on): int
    {
        $was = self::on();
        Setting::put(self::KEY, $on ? '1' : '0');

        return ($on && ! $was) ? self::markCountBacklog() : 0;
    }

    /** 2週間前を過ぎてまだ送っていない人数確定の案件を「送ったことに」する。 */
    public static function markCountBacklog(): int
    {
        $now = Carbon::now();
        $n = 0;
        foreach ((new CountDeadlineReminderService)->collectCases() as $c) {
            if ($c['alreadySent'] || $c['daysLeft'] >= CountDeadlineReminderService::DAYS_BEFORE) {
                continue;
            }
            CountDeadlineReminderLog::firstOrCreate(
                ['dedup_key' => $c['key']],
                [
                    'project_id' => $c['id'],
                    'event_date' => $c['eventDate'],
                    'room_id' => 'backlog',   // 送っていない（自動を始めたときに送ったことにした）
                    'sent_at' => $now,
                ]
            );
            $n++;
        }

        return $n;
    }
}
