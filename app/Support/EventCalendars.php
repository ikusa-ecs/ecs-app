<?php

namespace App\Support;

use App\Models\Setting;

/**
 * 案件の登録先＝拠点の「イベントカレンダー」のIDの正本（2026-12-01 小沼さん・FB No.33）。
 *
 * 【なぜ設定画面か】
 * ⚠ カレンダーIDは鍵（秘密）ではない。カレンダーを作り直す・拠点が増えるたびに
 *   開発を頼まなくてよいように、設定画面で拠点ごとに変えられるようにする（コードに直書きしない）。
 *   初期値（東京・名古屋・ARENA）は migration 2026_12_01_000001 で1回だけ入れてある。
 *
 * 【持ち方】settings テーブル。拠点ぶんは OfficeSettings と同じ「項目名:拠点名」のキー。
 *   ARENA用は拠点とは別に1つだけ（どの拠点のARENA案件もここに入る）。
 *
 * ⚠ 空＝その拠点はまだ未設定（ボタンを押せない）。勝手に東京のカレンダーへ入れたりしない。
 *   例外は東北だけ：東京の一部（OfficeScope::INCLUDES）なので、空なら東京のカレンダーに入れる（2026-12-25 小沼さん・🐞#25）。
 */
final class EventCalendars
{
    /** 拠点ぶんのキーの頭（OfficeSettings::key で「event_calendar:東京」になる）。 */
    public const OFFICE = 'event_calendar';

    /** ARENA用（【新】ARENAイベント）のキー。 */
    public const ARENA_KEY = 'event_calendar_arena';

    /** その拠点の案件を入れるカレンダーのID（未設定は空文字）。拠点が空なら東京あつかい。東北が空なら東京のもの。 */
    public static function forOffice(?string $office): string
    {
        return self::saved($office) ?: self::saved(OfficeScope::groupOf($office));
    }

    /** 設定画面に入っているIDそのもの（設定画面の欄はこちら。forOffice を出すと、保存したとき東北に東京のIDが書き込まれる）。 */
    public static function saved(?string $office): string
    {
        return OfficeSettings::get(self::OFFICE, $office);
    }

    /** ARENAイベントのカレンダーのID（未設定は空文字）。 */
    public static function arena(): string
    {
        return trim((string) Setting::get(self::ARENA_KEY, ''));
    }

    /** 拠点ぶんを保存する（空＝未設定に戻す）。 */
    public static function saveOffice(string $office, string $calendarId): void
    {
        OfficeSettings::put(self::OFFICE, $office, self::clean($calendarId));
    }

    /** ARENA用を保存する。 */
    public static function saveArena(string $calendarId): void
    {
        Setting::put(self::ARENA_KEY, self::clean($calendarId));
    }

    /**
     * カレンダーIDが入っている拠点の名前（＝ボタンが使える拠点）。
     * 「カレンダー未登録の案件」の一覧も、この拠点だけを見る（はじめは東京・名古屋）。
     *
     * @return list<string>
     */
    public static function offices(): array
    {
        return array_values(array_filter(OfficeScope::options(), fn ($o) => self::forOffice($o) !== ''));
    }

    /** 前後の空白を落とす。カレンダーの設定画面からURLごと貼られたときは ?cid= の中身だけ取り出す。 */
    private static function clean(string $id): string
    {
        $id = trim($id);
        if (preg_match('/[?&](?:cid|src)=([^&]+)/', $id, $m)) {
            $id = urldecode($m[1]);
        }

        return mb_substr(trim($id), 0, 255);
    }
}
