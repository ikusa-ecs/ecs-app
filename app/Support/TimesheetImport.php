<?php

namespace App\Support;

/**
 * 出勤簿（スプレッドシート）から、常勤勤務の日ごとの労働時間を読み取る（2026-12-15 小沼さん）。
 * スタッフの請求書「⑤ 自分で足す品目」に、月でまとめて1行（常勤勤務 11/2・4・9… ／ 合計時間 × 時給）で入れるため。
 *
 * 受け取るもの＝スプレッドシートからコピーして貼った文字（タブ区切り）か、CSVファイルの中身（カンマ区切り）。
 * 出勤簿の形は人によって少し違う（実物3種で確認）：
 *   - 日が1列目の人／2列目の人がいる → 見出しの行で「日」の列を探す
 *   - 「労働時間」と「合計労働時間」の両方がある人／「労働時間」だけの人 → 「労働時間」を優先
 *   - 時間の書き方が「7:00」「8:00:00」「7.5」→ どれも読む。0 や空の日は飛ばす
 *   - 「０」の行・翌月1日の行・存在しない日（11/31）・合計の行がある → 日付が戻ったら読むのをやめる・0日と月に無い日は飛ばす
 * ⚠ イベントや手当（D手当・ロング手当など）は読まない＝ECSの「② 報酬・手当」がアサインから自動で出すので、読むと二重になる。
 */
class TimesheetImport
{
    /**
     * @return array{ok: bool, message?: string, days?: list<array{day: int, minutes: int, note: string}>, totalMinutes?: int}
     */
    public static function parse(string $text, int $year, int $month): array
    {
        $rows = self::rows($text);

        // 見出しの行＝「日」と「労働時間」（なければ「合計労働時間」）がある行。
        $dayCol = $hourCol = null;
        $start = 0;
        foreach ($rows as $i => $r) {
            $cells = array_map(fn ($c) => self::norm($c), $r);
            $d = array_search('日', $cells, true);
            $h = array_search('労働時間', $cells, true);
            if ($h === false) {
                $h = array_search('合計労働時間', $cells, true);
            }
            if ($d !== false && $h !== false) {
                $dayCol = $d;
                $hourCol = $h;
                $start = $i + 1;
                break;
            }
        }
        if ($dayCol === null) {
            return ['ok' => false, 'message' => '見出し（「日」と「労働時間」）の行が見つかりませんでした。見出しの行も一緒にコピーしてください。'];
        }

        $last = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $days = [];
        $prev = 0;
        for ($i = $start; $i < count($rows); $i++) {
            $r = $rows[$i];
            $dRaw = self::norm($r[$dayCol] ?? '');
            if ($dRaw === '') {
                continue;                       // 日の欄が空の行（2行目の備考など）
            }
            if (! preg_match('/^\d{1,2}$/', $dRaw)) {
                if (str_contains($dRaw, '合計')) {
                    break;                      // 合計の行から下は読まない
                }
                continue;
            }
            $day = (int) $dRaw;
            if ($day === 0) {
                continue;                       // 「０」の行（前月の最終日のぶん）
            }
            if ($day < $prev) {
                break;                          // 日付が戻った＝翌月の1日の行
            }
            $prev = $day;
            if ($day > $last) {
                continue;                       // 月に無い日（11/31 など）
            }
            $min = self::minutes($r[$hourCol] ?? '');
            if ($min === null) {
                return ['ok' => false, 'message' => "{$month}/{$day} の労働時間「".trim((string) ($r[$hourCol] ?? ''))."」が読めませんでした（例 7:30・8:00:00・7.5）。"];
            }
            if ($min > 0) {
                // その日の場所の手がかり（在宅・Arena など）。日と時間の欄のほかの字を残す（2026-12-15・通勤交通費）。
                $rest = [];
                foreach ($r as $ci => $c) {
                    if ($ci !== $dayCol && $ci !== $hourCol) {
                        $rest[] = (string) $c;
                    }
                }
                $days[] = ['day' => $day, 'minutes' => $min, 'note' => trim(implode(' ', $rest))];   // 場所の見当は CommuteFare::guess（拠点で出社先がちがう）
            }
        }

        if ($days === []) {
            return ['ok' => false, 'message' => '労働時間が入っている日がありませんでした。'];
        }

        return ['ok' => true, 'days' => $days, 'totalMinutes' => array_sum(array_column($days, 'minutes'))];
    }

    /** 請求書の品目名。例「常勤勤務 11/2・4・9」（手書きの例「常勤勤務 11/5・12」と同じ形）。150文字に収める。 */
    public static function label(int $month, array $days): string
    {
        $label = '常勤勤務 '.$month.'/'.implode('・', array_column($days, 'day'));

        return mb_strlen($label) > 150 ? mb_substr($label, 0, 149).'…' : $label;
    }

    /** 合計の時間（数量）。小数第2位まで（請求書の数量の決まり）。 */
    public static function hours(int $minutes): string
    {
        return rtrim(rtrim(number_format($minutes / 60, 2, '.', ''), '0'), '.');
    }

    /** 区切り（タブ＝貼り付け／カンマ＝CSV）を見分けて表にする。セルの中の改行（"リアルイベント\n（D手当）"）も崩さない。 */
    private static function rows(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);          // 先頭のBOM
        $delim = str_contains($text, "\t") ? "\t" : ',';
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, $text);
        rewind($fp);
        $rows = [];
        while (($r = fgetcsv($fp, 0, $delim, '"', '')) !== false) {
            $rows[] = $r;
        }
        fclose($fp);

        return $rows;
    }

    /** 全角→半角・前後の空白を取る。 */
    private static function norm($v): string
    {
        return trim(mb_convert_kana((string) $v, 'as'));
    }

    /** 「7:30」「8:00:00」「7.5」→ 分。空・0 → 0。読めない → null。 */
    private static function minutes($v): ?int
    {
        $s = self::norm($v);
        if ($s === '' || $s === '-' || $s === '－') {
            return 0;
        }
        if (preg_match('/^(\d{1,3}):(\d{2})(?::(\d{2}))?$/', $s, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        if (preg_match('/^\d+(\.\d+)?$/', $s)) {
            return (int) round((float) $s * 60);
        }

        return null;
    }
}
