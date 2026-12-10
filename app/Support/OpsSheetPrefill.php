<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * コピーした運営シートに、ECSで分かっていること（会社名・日程など）を書き込む（正本・2026-12-04 小沼さん）。
 * ProjectDriveFolder が運営シートをコピーした直後に呼ぶ。
 *
 * 流れ：①コピーのタブの一覧とセルの結合を読む
 *       ②書くタブを選ぶ＝「【新概要】」と「概要マスト確認」（あれば両方）。どちらも無いときだけ「概要」
 *       ③タブの中から見出し（「日程」「クライアント名」など＝LABELS）のセルを探し、その右のセルに書く
 *         （見出しのセルが横に結合されていれば、結合のすぐ右）
 * 決まり：・空のセルにだけ書く＝ひな形に入っている文字や式は上書きしない（式も読んで確かめる）。
 *         ・文字のまま書く（RAW）＝会社名などが「=」で始まっても式にならない。
 *         ・ECSで空の項目は書かない。見出しが無いひな形には何も書かない。
 *         ・失敗してもフォルダ作りは止めない（知らせに一文足すだけ）。
 * ⚠ 見出しの言葉は、ひな形27本（2026-12-04 調べ。【新概要】は日程=A4・クライアント名=A16 など、値はB列）に合わせてある。
 *   ひな形の見出しを変えたら LABELS も直す。
 */
final class OpsSheetPrefill
{
    private const SHEETS_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';

    /** 書くタブ（あれば全部）。どれも無いときだけ FALLBACK_TABS の最初の1つ。 */
    public const TABS = ['【新概要】', '概要マスト確認'];

    public const FALLBACK_TABS = ['概要'];

    /** 探す範囲（見出しは上のほうにしか無い）。 */
    private const SCAN = 'A1:Z80';

    /** 見出し => 何を書くか（values() のキー）。 */
    public const LABELS = [
        '日程' => 'date',
        '集合～解散時間' => 'staff_time',
        'イベント開催時間' => 'event_time',
        '参加人数' => 'guests',
        'チーム数' => 'teams',
        '場所（都道府県）' => 'prefecture',
        '施設名' => 'place',
        'クライアント名' => 'client',
    ];

    private const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    /**
     * 書き込む。
     *
     * @return array{written:int, labels:list<string>, error:?string}
     */
    public static function fill(string $token, string $sheetId, Project $holder): array
    {
        $out = ['written' => 0, 'labels' => [], 'error' => null];
        $vals = self::values($holder);
        if ($vals === []) {
            return $out;
        }

        // ① タブの名前と結合
        $meta = Http::withToken($token)->get(self::SHEETS_URL.rawurlencode($sheetId), ['fields' => 'sheets(properties(title),merges)']);
        if (! $meta->successful()) {
            return ['error' => 'シートを読めませんでした（Googleの返事 '.$meta->status().'）'] + $out;
        }
        $merges = [];
        foreach ((array) $meta->json('sheets', []) as $s) {
            $merges[(string) ($s['properties']['title'] ?? '')] = (array) ($s['merges'] ?? []);
        }
        $tabs = array_values(array_filter(self::TABS, fn ($t) => array_key_exists($t, $merges)));
        if ($tabs === []) {
            $tabs = array_slice(array_values(array_filter(self::FALLBACK_TABS, fn ($t) => array_key_exists($t, $merges))), 0, 1);
        }
        if ($tabs === []) {
            return $out;   // 見出しのタブが無いひな形＝何もしない
        }

        // ② 中身を読む（式のまま＝式が入っているセルも「空ではない」と分かる）
        $q = implode('&', array_map(fn ($t) => 'ranges='.rawurlencode(self::a1Tab($t).'!'.self::SCAN), $tabs));
        $res = Http::withToken($token)->get(self::SHEETS_URL.rawurlencode($sheetId).'/values:batchGet?'.$q.'&valueRenderOption=FORMULA');
        if (! $res->successful()) {
            return ['error' => 'シートを読めませんでした（Googleの返事 '.$res->status().'）'] + $out;
        }

        // ③ 見出しを探して、右が空なら書く
        $data = [];
        $labels = [];
        foreach ((array) $res->json('valueRanges', []) as $i => $vr) {
            $tab = $tabs[$i] ?? null;
            if ($tab === null) {
                continue;
            }
            foreach (self::targets((array) ($vr['values'] ?? []), $merges[$tab]) as $label => [$r, $c]) {
                $key = self::LABELS[$label];
                if (! isset($vals[$key])) {
                    continue;
                }
                $data[] = ['range' => self::a1Tab($tab).'!'.self::col($c).($r + 1), 'values' => [[$vals[$key]]]];
                $labels[$label] = true;
            }
        }
        if ($data === []) {
            return $out;
        }
        $w = Http::withToken($token)->post(self::SHEETS_URL.rawurlencode($sheetId).'/values:batchUpdate', [
            'valueInputOption' => 'RAW',
            'data' => $data,
        ]);
        if (! $w->successful()) {
            return ['error' => '書き込めませんでした（Googleの返事 '.$w->status().'）'] + $out;
        }

        return ['written' => count($data), 'labels' => array_keys($labels), 'error' => null];
    }

    /**
     * 見出し => 書くセル [行, 列]（0始まり）。右のセルが空のものだけ。同じ見出しはタブの中で最初の1つだけ。
     *
     * @param  list<list<mixed>>  $values
     * @param  list<array<string,int>>  $merges
     * @return array<string, array{0:int, 1:int}>
     */
    public static function targets(array $values, array $merges): array
    {
        $found = [];
        $targets = [];
        foreach ($values as $r => $row) {
            foreach ((array) $row as $c => $v) {
                $label = self::normalize((string) $v);
                if (! isset(self::LABELS[$label]) || isset($found[$label])) {
                    continue;
                }
                $col = $c + 1;   // 見出しが横に結合されていれば、結合のすぐ右
                foreach ($merges as $m) {
                    if (self::inMerge($m, $r, $c)) {
                        $col = (int) $m['endColumnIndex'];
                    }
                }
                // 書く先が「左や上から続く結合」の途中なら書けない＝飛ばす
                $blocked = false;
                foreach ($merges as $m) {
                    if (self::inMerge($m, $r, $col) && ((int) ($m['startRowIndex'] ?? 0) !== $r || (int) ($m['startColumnIndex'] ?? 0) !== $col)) {
                        $blocked = true;
                    }
                }
                $found[$label] = true;
                if (! $blocked && trim((string) (((array) ($values[$r] ?? []))[$col] ?? '')) === '') {
                    $targets[$label] = [$r, $col];
                }
            }
        }

        return $targets;
    }

    /**
     * 案件から書く値（空のものは入れない）。連日イベントは根っこの案件の値で、日程だけ初日〜最終日。
     *
     * @return array<string, string>
     */
    public static function values(Project $holder): array
    {
        $v = [];

        // 日程：本番の日（キャンセルを除く）の初日〜最終日。1日だけなら その日。
        $dates = Project::query()->notCancelled()
            ->where(fn ($q) => $q->where('date_type', '本番')->orWhereNull('date_type'))
            ->where(fn ($q) => $q->where('id', $holder->id)->orWhere('parent_project_id', $holder->id))
            ->whereNotNull('start_date')->pluck('start_date')
            ->map(fn ($d) => Carbon::parse($d)->startOfDay())->sort()->values();
        if ($dates->isEmpty() && $holder->start_date) {
            $dates = collect([Carbon::parse($holder->start_date)]);
        }
        if ($dates->isNotEmpty()) {
            $first = $dates->first();
            $last = $dates->last();
            $v['date'] = self::ymdw($first).($last->isSameDay($first) ? '' : '〜'.self::ymdw($last));
        }

        $staff = self::span($holder->start_time, $holder->end_time);
        if ($staff !== '') {
            $v['staff_time'] = $staff;
        }
        $event = $holder->event_time_tbd ? '' : self::span($holder->event_start_time, $holder->event_end_time);
        if ($event !== '') {
            $v['event_time'] = $event;
        }
        if ((int) $holder->guest_count > 0) {
            $v['guests'] = (int) $holder->guest_count.'名';
        }
        if ((int) $holder->team_count > 0) {
            $v['teams'] = (int) $holder->team_count.'チーム'.($holder->team_tentative ? '（仮）' : '');
        }
        foreach (['prefecture' => $holder->prefecture, 'place' => $holder->location, 'client' => $holder->client] as $k => $s) {
            if (trim((string) $s) !== '') {
                $v[$k] = $k === 'client' ? \App\Support\ClientName::withSama((string) $s) : trim((string) $s);
            }
        }

        return $v;
    }

    /** 知らせに足す一文。 */
    public static function message(array $res): string
    {
        if ($res['error'] !== null) {
            return ' 運営シートには書き込めませんでした（'.$res['error'].'）。';
        }
        if ($res['written'] === 0) {
            return '';
        }

        return ' 運営シートに '.implode('・', $res['labels']).' の'.$res['written'].'か所を入れました（もとから入っていたところは変えていません）。';
    }

    /** 「～」「〜」のゆれと空白をそろえる。 */
    private static function normalize(string $s): string
    {
        return str_replace('〜', '～', (string) preg_replace('/\s+/u', '', $s));
    }

    private static function inMerge(array $m, int $r, int $c): bool
    {
        return (int) ($m['startRowIndex'] ?? 0) <= $r && $r < (int) ($m['endRowIndex'] ?? 0)
            && (int) ($m['startColumnIndex'] ?? 0) <= $c && $c < (int) ($m['endColumnIndex'] ?? 0);
    }

    /** 2027/01/29（金） */
    private static function ymdw(Carbon $d): string
    {
        return $d->format('Y/m/d').'（'.self::WEEKDAYS[$d->dayOfWeek].'）';
    }

    /** 9:00〜18:00（片方だけなら「9:00〜」「〜18:00」）。 */
    private static function span(?string $from, ?string $to): string
    {
        $f = self::hm($from);
        $t = self::hm($to);

        return ($f === '' && $t === '') ? '' : $f.'〜'.$t;
    }

    private static function hm(?string $t): string
    {
        $t = trim((string) $t);

        return preg_match('/^(\d{1,2}):(\d{2})/', $t, $m) ? ((int) $m[1]).':'.$m[2] : $t;
    }

    /** タブ名をA1形式の頭に（'【新概要】'）。 */
    private static function a1Tab(string $tab): string
    {
        return "'".str_replace("'", "''", $tab)."'";
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }
}
