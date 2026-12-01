<?php

namespace App\Support;

use App\Models\Project;

/**
 * 拠点のイベントカレンダーに入れる予定の「題名」の正本（2026-12-01 小沼さん・FB No.33）。
 *
 * 【社内ルール】【{確度}{拠点字}】{略称}_{企業名}様{人数}名_{時間}_{営業担当}
 *   例）【確定東】捜査_OFS様100名_13-17_八重
 *       【A東】NEW運_OFS様100名_1230-17_八重
 *       【確定ARENA】場所貸し_BTS様_12-21_八重   ← ARENA案件は拠点字の代わりに「ARENA」
 *
 * 【CalendarTitle（設定画面のテンプレート）と別にした理由】
 * ⚠ あちらは自分の予定（アサイン）向けの差し込み式で、時間の書き方（1540-1740）・営業担当（姓だけ）・
 *   つなぎ方（・）が拠点のイベントカレンダーのルールと違う。ここを変えると今の予定名まで変わるので、
 *   イベントカレンダー用はここ1か所にまとめた。題名を変えるときはここだけ直す。
 */
final class EventCalendarTitle
{
    /**
     * 拠点名 → 題名の頭に付ける字（2026-12-01 小沼さん。札幌は「札」）。
     * ⚠ 載っていない拠点は拠点名そのまま（勝手に1文字に縮めない＝東京と東北が両方「東」になるのを防ぐ）。
     *   拠点が増えたらここに1行足す。
     */
    public const OFFICE_CHAR = [
        '東京' => '東',
        '名古屋' => '名',
        '大阪' => '阪',
        '福岡' => '福',
        '札幌' => '札',
    ];

    /** 確度 → 題名に出す字。載っていないもの（空など）は出さない。 */
    public const YOMI = [
        '確定' => '確定',
        'Aヨミ' => 'A',
        'Bヨミ' => 'B',
        'Cヨミ' => 'C',
    ];

    /** ARENA案件の頭に付ける字。 */
    public const ARENA = 'ARENA';

    /** 複数のコンテンツをつなぐ文字（社内ルール。案件名の「・」とは別）。 */
    public const JOIN = '＋';

    /** 時間が分からないときに出す字。 */
    public const TBD = '未定';

    /** その案件の題名。 */
    public static function for(Project $project): string
    {
        $head = (self::YOMI[trim((string) $project->yomi)] ?? '')
            .(self::isArena($project) ? self::ARENA : self::officeChar(self::office($project)));

        $client = trim((string) ($project->client ?? ''));
        if ($client !== '' && ! preg_match('/(様|御中)$/u', $client)) {
            $client .= '様';   // ECSは「様」を外して保存している。付いていれば重ねない。
        }
        $guest = (int) ($project->guest_count ?? 0);

        $parts = [
            self::contents($project),
            $client.($guest > 0 ? $guest.'名' : ''),
            self::time($project),
            trim((string) ((is_array($project->sales_owners) ? $project->sales_owners : [])[0] ?? '')),
        ];

        // 空のところは「_」ごと省く（「__」が並ばないように）。
        return '【'.$head.'】'.implode('_', array_values(array_filter($parts, fn ($p) => $p !== '')));
    }

    /** 拠点名 → 頭の字（載っていない拠点は拠点名そのまま）。 */
    public static function officeChar(string $office): string
    {
        return self::OFFICE_CHAR[$office] ?? $office;
    }

    /** 案件の登録拠点（受けた拠点）。空なら東京あつかい（OfficeScope::DEFAULT_OFFICE と同じ）。 */
    public static function office(Project $project): string
    {
        return trim((string) ($project->office ?? '')) ?: OfficeScope::DEFAULT_OFFICE;
    }

    /**
     * ARENAの案件か＝コンテンツ名のどれかが「ARENA」で始まる（例「ARENA場所貸し(用途記入)」）。
     * ⚠ コンテンツ名の取り方の正本は ProjectContentName（複数コンテンツも全部見る）。
     */
    public static function isArena(Project $project): bool
    {
        foreach (ProjectContentName::names($project) as $name) {
            if (preg_match('/^\s*ARENA/iu', $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 「13:00」→「13」／「12:30」→「1230」（分が0なら時だけ・半角）。時刻の形でなければ空。
     */
    public static function clock(?string $time): string
    {
        $t = mb_convert_kana((string) $time, 'n');   // 全角数字が入っていても読めるように
        $t = str_replace('：', ':', $t);
        if (! preg_match('/(\d{1,2})\s*:\s*(\d{2})/', $t, $m)) {
            return '';
        }

        return (string) (int) $m[1].($m[2] === '00' ? '' : $m[2]);
    }

    /** 題名の時間＝イベントの開始-終了。開始が分からなければ「未定」。 */
    private static function time(Project $project): string
    {
        if ($project->event_time_tbd) {
            return self::TBD;
        }
        $a = self::clock($project->event_start_time);
        $b = self::clock($project->event_end_time);
        if ($a === '') {
            return self::TBD;
        }

        return $b === '' ? $a.'-' : $a.'-'.$b;
    }

    /** 略称（コンテンツ台帳の short_name・空ならコンテンツ名）を「＋」でつなぐ。 */
    private static function contents(Project $project): string
    {
        $names = ProjectContentName::names($project);
        if ($names === []) {
            return trim((string) $project->project_name);
        }
        // ⚠ 略称の正本はコンテンツ台帳。引き当ては ContentShortName に任せる（ここに変換表を持たない）。
        $map = ContentShortName::map($names);

        return implode(self::JOIN, array_map(fn ($n) => $map[$n] ?? $n, $names));
    }
}
