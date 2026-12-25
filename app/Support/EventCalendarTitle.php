<?php

namespace App\Support;

use App\Models\Project;

/**
 * 拠点のイベントカレンダーに入れる予定の「題名」の正本（2026-12-01 小沼さん・FB No.33）。
 *
 * 【社内ルール】【{確度}{拠点字}】{略称}_{企業名}様{人数}名_{時間}_{営業担当}
 *   例）【確定東】捜査_OFS様100名_13-17_八重
 *       【A東】NEW運_OFS様100名_1230-17_八重
 *   ARENA案件は形が別（2026-12-03 小沼さん）：【{確度}ARENA】{用途＝案件名}_{企業名}様_{人数}名_{16:00～21:00}_{営業担当}
 *   例）【確定ARENA】TP_TP様_300名_16:00～21:00_小谷野
 *       【確定ARENA】講演・登壇_株式会社カリテス様_200名_10:00～13:00_鈴木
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
        '東北' => '北',   // 今までの手書きの予定も【確定北】（2026-12-25）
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
        $arena = self::isArena($project);
        $head = (self::YOMI[trim((string) $project->yomi)] ?? '')
            .($arena ? self::ARENA : self::officeChar(self::office($project)).self::takeover($project));

        $client = trim((string) ($project->client ?? ''));
        if ($client !== '' && ! preg_match('/(様|御中)$/u', $client)) {
            $client .= '様';   // ECSは「様」を外して保存している。付いていれば重ねない。
        }
        $guest = (int) ($project->guest_count ?? 0);

        if ($arena) {
            // ARENAは別の形（2026-12-03 小沼さん）：【確定ARENA】TP_TP様_300名_16:00～21:00_小谷野
            //   頭＝用途（案件名から・「場所貸し」は出さない）／企業名と人数は「_」で分ける／時間は「16:00～21:00」
            $parts = [
                self::arenaUse($project),
                $client,
                $guest > 0 ? $guest.'名' : '',
                self::arenaTime($project),
                self::owner($project),
            ];

            return '【'.$head.'】'.implode('_', array_values(array_filter($parts, fn ($p) => $p !== '')));
        }

        $parts = [
            self::contents($project),
            $client.($guest > 0 ? $guest.'名' : ''),
            self::time($project),
            self::owner($project),
        ];

        // 空のところは「_」ごと省く（「__」が並ばないように）。
        return '【'.$head.'】'.implode('_', array_values(array_filter($parts, fn ($p) => $p !== '')));
    }

    /** 拠点名 → 頭の字（載っていない拠点は拠点名そのまま）。 */
    /**
     * 予定名の最後に付ける営業担当（1人目）。
     * 大阪のアサイン表から取り込んだ案件は「【社】穂﨑 彩香」のように社員の印が付いていることがあるので外す
     * （2026-12-22 小沼さん「大阪のカレンダー登録のやつ　【社】　これいらない」）。
     */
    public static function owner(Project $project): string
    {
        $name = (string) ((is_array($project->sales_owners) ? $project->sales_owners : [])[0] ?? '');

        return trim(str_replace('【社】', '', $name));
    }

    /**
     * 巻き取った拠点の印「→阪」（東京が受けて大阪が巻き取り＝【確定東→阪】・2026-12-23 小沼さん）。巻き取りが無ければ空。
     * 「ヘルプ」（人を出すだけ）は付けない。
     */
    private static function takeover(Project $project): string
    {
        $own = self::office($project);
        $chars = $project->shares->where('kind', '巻き取り')->sortBy('id')->pluck('office')
            ->map(fn ($o) => trim((string) $o))->filter(fn ($o) => $o !== '' && $o !== $own)->unique()
            ->map(fn ($o) => self::officeChar($o))->implode('・');

        return $chars !== '' ? '→'.$chars : '';
    }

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

    /**
     * ARENAの用途（2026-12-03 小沼さん「ARENA場所貸しはいらない」）＝案件名。
     * 昔の案件名「ARENA場所貸し(TP)」「ARENA貸し出し」は頭の「ARENA〇〇」を外し、かっこの中だけ残す。
     * 案件名で分からなければ、ARENA以外のコンテンツの略称（例「オール社員感謝祭」）。それも無ければ出さない。
     */
    public static function arenaUse(Project $project): string
    {
        $name = trim((string) $project->project_name);
        $name = trim((string) preg_replace('/^ARENA\s*(場所貸し|貸し出し|貸出し|貸出)?\s*/u', '', $name));
        if (preg_match('/^[(（](.*)[)）]$/u', $name, $m)) {
            $name = trim($m[1]);
        }
        if ($name !== '' && $name !== '用途記入') {
            return $name;
        }
        $others = array_values(array_filter(ProjectContentName::names($project), fn ($n) => ! preg_match('/^\s*ARENA/iu', $n)));
        if (! $others) {
            return '';
        }
        $map = ContentShortName::map($others);

        return implode(self::JOIN, array_map(fn ($n) => $map[$n] ?? $n, $others));
    }

    /** ARENAの時間＝「16:00～21:00」（終わりが無ければ「16:00～」・開始が分からなければ「未定」）。 */
    private static function arenaTime(Project $project): string
    {
        if ($project->event_time_tbd) {
            return self::TBD;
        }
        $hm = function (?string $time): string {
            $t = str_replace('：', ':', mb_convert_kana((string) $time, 'n'));

            return preg_match('/(\d{1,2})\s*:\s*(\d{2})/', $t, $m) ? (int) $m[1].':'.$m[2] : '';
        };
        $a = $hm($project->event_start_time);
        if ($a === '') {
            return self::TBD;
        }

        return $a.'～'.$hm($project->event_end_time);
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
