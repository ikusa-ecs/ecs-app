<?php

namespace App\Support;

/**
 * チャットワークに送るリマインドの「見た目」の正本（2026-12-09 小沼さん「見にくい」「見やすさにこだわって」）。
 *
 * 【見やすくするためにしたこと】
 *   ・全体をチャットワークの枠（[info][title]）で囲む＝どこからどこまでが知らせか一目で分かる
 *   ・日付ごとに区切り線（[hr]）でまとめる＝同じ日付を何度も書かない
 *   ・メンションは頭にずらっと並べず、**その案件の行**に付ける＝自分の案件がすぐ見つかる
 *   ・「（CWID未取得）」のようなこちら向けの印は文面に出さない（ECSの画面にだけ出す）
 *
 * ⚠ 人数確定リマインド・収支未入力リマインドの両方がここを使う。見た目を変えるときはここだけ直す。
 */
final class ReminderMessage
{
    /** 宛名1人ぶん。チャットワークIDがあれば [To:] を付ける。名前が空なら $empty。 */
    public static function who(string $name, string $cwid, string $empty = '未定'): string
    {
        if ($name === '') {
            return $empty;
        }

        return ($cwid !== '' ? '[To:'.$cwid.']' : '').$name.'さん';
    }

    /** 見出しの頭に付ける拠点（拠点ごとに1通ずつ送るため・2026-12-09 小沼さん）。空なら付けない。 */
    public static function officeTag(string $office): string
    {
        return $office !== '' ? '【'.$office.'】' : '';
    }

    /** 案件の名前（コンテンツ（企業名））。 */
    public static function caseName(string $content, string $client): string
    {
        $client = ClientName::withSama($client);
        if ($content === '') {
            return $client !== '' ? $client : '(案件名なし)';
        }

        return $content.($client !== '' ? '（'.$client.'）' : '');
    }

    /**
     * 文面全体。
     *
     * @param  string  $head  枠の上に置く宛名（設定画面で選んだ「毎回メンションする人」）。空でよい。
     * @param  list<string>  $intro  枠の中の最初の説明
     * @param  array<string, list<string>>  $groups  [見出し（日付など） => 中身の行]
     * @param  list<string>  $footer  枠の下の一言
     */
    public static function build(bool $isTest, string $head, string $title, array $intro, array $groups, array $footer): string
    {
        $body = $isTest ? "🧪 これはテスト送信です\n" : '';
        $body .= $head;
        $body .= '[info][title]'.$title.'[/title]'.implode("\n", $intro);
        foreach ($groups as $label => $lines) {
            $body .= '[hr]'.$label."\n".implode("\n", $lines);
        }
        $body .= '[/info]';
        if ($footer !== []) {
            $body .= implode("\n", $footer);
        }

        return $body;
    }
}
