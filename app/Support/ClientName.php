<?php

namespace App\Support;

/**
 * クライアント名（企業名）の書き方をそろえる（2026-08-21 baba）。
 *
 * なぜ必要か：
 *   システムは「企業名の文字が完全に一致するか」でお客様を見分けている
 *   （リピート判定 /clients/lookup・案件一覧のリピートバッジ・過去のアサイン履歴）。
 *   そのため「〇〇株式会社」と「〇〇株式会社様」は別のお客様になってしまい、履歴が分かれる。
 *
 * ここでやること：
 *   ・前後の空白（半角・全角）を落とす
 *   ・末尾の敬称（様・御中・さま・サマ）を落とす
 *   ※ 画面では入力欄の右に「様」を固定表示しているので、敬称は保存しない。
 *
 * 入口は案件登録フォームとCSV取込の2か所。増やすときも必ずここを通す。
 */
class ClientName
{
    /** 末尾から落とす敬称。長いものから順に見る。 */
    private const HONORIFICS = ['御中', 'さま', 'サマ', '様'];

    /** 保存用に整える。空になったら null（未入力あつかい）。 */
    public static function normalize(?string $name): ?string
    {
        $s = self::trimSpaces((string) $name);

        // 末尾の敬称を落とす（「様」「 様」「　様」いずれも）。二重敬称も落とせるよう繰り返す。
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach (self::HONORIFICS as $h) {
                if ($s !== $h && str_ends_with($s, $h)) {
                    $s = self::trimSpaces(mb_substr($s, 0, mb_strlen($s) - mb_strlen($h)));
                    $changed = true;
                }
            }
        }

        return $s !== '' ? $s : null;
    }

    /**
     * 人に見せるときの会社名＝末尾に「様」（2026-12-10 小沼さん「会社名の後は絶対に様」）。
     *
     * ・保存は様なし（normalize）なので、**見せる場所では必ずこれを通す**。JSは layouts/app の window.ecsSama（同じ決め）。
     * ・すでに「様」「御中」が入っている名前（「A様（B様）」など古いデータ）はそのまま＝「様様」にしない。
     * ・「顧客名なし」「未定」など会社名ではないもの・空には付けない。
     * ⚠ LINEのグループ名・CSV出力・外部API・見比べ用のキーには使わない（小沼さん決定）。
     */
    public static function withSama(?string $name): string
    {
        $s = self::trimSpaces((string) $name);
        if ($s === '' || preg_match('/様|御中|さま\z|サマ\z/u', $s) || self::isUnknown($s)) {
            return $s;
        }

        return $s.'様';
    }

    /**
     * 検索に打たれた言葉から、会社名の敬称（様・御中・さま）を落とす（2026-12-10）。
     * 保存は様なしなので、「〇〇株式会社様」と打っても見つかるように。言葉ごと（空白区切り）に落とす。
     */
    public static function stripForSearch(?string $q): string
    {
        $s = self::trimSpaces((string) $q);

        return self::trimSpaces(preg_replace('/(様|御中|さま|サマ)(?=[\s\x{3000}]|\z)/u', '', $s) ?? $s);
    }

    /**
     * お客様の名前が「決まっていない」あつかいか（空・顧客名なし・未定・不明・なし・？だけ）。
     * リピート（前回）の判定で使う。これを同じお客様として数えると、関係ない案件どうしがつながる。
     */
    public static function isUnknown(?string $name): bool
    {
        $s = self::normalize($name) ?? '';

        return $s === '' || preg_match('/\A(顧客名なし|未定|不明|なし|[?？\s\x{3000}]+)\z/u', $s) === 1;
    }

    /**
     * 前後の空白（半角・全角）を落とす。
     * ⚠ PHPの trim($s, '　') は「文字」ではなく「バイト」で削るため、
     *   全角スペースを指定すると日本語の1文字目を壊すことがある
     *   （実際に「〇〇株式会社」が「?〇株式会社」になった）。必ずこの関数を使う。
     */
    private static function trimSpaces(string $s): string
    {
        return preg_replace('/\A[\s\x{3000}]+|[\s\x{3000}]+\z/u', '', $s) ?? $s;
    }
}
