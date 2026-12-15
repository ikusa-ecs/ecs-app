<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * スタッフの請求書を CSV でまとめて入れる（2026-12-15 小沼さん・スタッフ要望「交通費」「追記手当（運転など）」）。
 * 流れ＝ECS から「その月のひな形」をダウンロード → 表計算で書いて保存 → ECS で読み込む。
 *
 * ひな形＝働いた日（③ 交通費の行と同じ日）を1行ずつ。日付・案件・会場は ECS が入れる（変えない）。
 *   本人が書くのは「交通費（往復・円）」「区間（駅の名前）」「手当の種類」「手当の回数」「手当の金額（決まっていない手当だけ）」「メモ」。
 *   同じ日に手当が2つあるときは、その日の行をコピーして2行にする（交通費は1行にだけ書く）。
 * 読み込み＝
 *   交通費 → ③ のその日の行に入れる（空の日はそのまま＝消さない）。
 *   手当   → ⑤ に種類ごと（金額ごと）1行「運転手当：11/7、21」回数 × 金額（⑤ の「手当を選ぶ」と同じ形）。
 *   ⚠ 1行でもおかしい行があれば、何も入れない（どの行の何がおかしいかを全部返す）＝半分だけ入る事故を防ぐ。
 *   ⚠ 担当がもう「手当の記録」に入れている日・種類は入れない（二重になるため・知らせる）。
 */
class StaffInvoiceCsv
{
    public const HEAD = ['日付', '曜日', '案件（変えない）', '会場（変えない）', '交通費（往復・円）', '区間（駅の名前）', '手当の種類', '手当の回数', '手当の金額（決まっていない手当だけ）', 'メモ'];

    /**
     * ひな形の中身（Excel で文字化けしないよう先頭に BOM を付けた UTF-8）。
     *
     * @param  list<array>  $travels  画面の ③ と同じ行（ymd, label, place, amount, memo）
     * @param  array  $days  日付 ⇒ ['cases' => …]
     */
    public static function template(array $travels, array $days): string
    {
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, self::HEAD, ',', '"', '');
        foreach ($travels as $t) {
            $d = Carbon::parse($t['ymd']);
            $cases = $days[$t['ymd']]['cases'] ?? [];
            $names = implode('／', array_values(array_unique(array_map(fn ($c) => trim((string) ($c['name'] ?? '')), $cases))));
            fputcsv($fp, [
                $d->format('Y/m/d'), ['日', '月', '火', '水', '木', '金', '土'][$d->dayOfWeek], $names, (string) ($t['place'] ?? ''),
                $t['amount'] === null ? '' : (string) $t['amount'], (string) ($t['memo'] ?? ''), '', '', '', '',
            ], ',', '"', '');
        }
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return "\xEF\xBB\xBF".$csv;
    }

    /**
     * 読み込む（保存はしない＝結果を返すだけ）。
     *
     * @param  list<string>  $workDays  交通費を入れられる日（Y-m-d・③ の行の日）
     * @param  array<string, ?int>  $kinds  手当の種類 ⇒ 決まった金額（null＝決まっていない＝金額の欄が要る）
     * @param  array<string, true>  $recorded  担当がもう入れている「種類|Y-m-d」
     * @return array{ok: bool, errors: list<string>, travel: array<string, array{amount: int, memo: string}>, allowances: list<array{kind: string, days: list<int>, qty: int, price: int, memo: string}>, skipped: list<string>}
     */
    public static function parse(string $bytes, Carbon $month, array $workDays, array $kinds, array $recorded = []): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $bytes);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'SJIS-win');   // Excel で保存した CSV（Shift_JIS）
        }
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, $text);
        rewind($fp);
        $rows = [];
        while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
            $rows[] = $r;
        }
        fclose($fp);

        $fail = fn (string $m) => ['ok' => false, 'errors' => [$m], 'travel' => [], 'allowances' => [], 'skipped' => []];
        // 見出しの行（「日付」がある行）から、列の場所を名前で探す（列を足したり並べ替えたりしても読める）。
        $col = null;
        $start = 0;
        foreach ($rows as $i => $r) {
            $cells = array_map(fn ($c) => trim(mb_convert_kana((string) $c, 'as')), $r);
            if (in_array('日付', $cells, true)) {
                $find = function (string $word) use ($cells) {
                    foreach ($cells as $j => $c) {
                        if (str_starts_with($c, $word)) {
                            return $j;
                        }
                    }

                    return null;
                };
                $col = ['date' => array_search('日付', $cells, true), 'fare' => $find('交通費'), 'route' => $find('区間'), 'kind' => $find('手当の種類'),
                    'qty' => $find('手当の回数'), 'price' => $find('手当の金額'), 'memo' => $find('メモ')];
                $start = $i + 1;
                break;
            }
        }
        if ($col === null) {
            return $fail('見出しの行（「日付」）が見つかりませんでした。ECSからダウンロードしたひな形を使ってください。');
        }

        $errors = [];
        $travel = [];
        $allow = [];
        $skipped = [];
        $work = array_flip($workDays);
        $get = fn ($r, $k) => $col[$k] === null ? '' : trim((string) ($r[$col[$k]] ?? ''));
        $num = fn (string $v) => str_replace([',', '，', '円', ' '], '', mb_convert_kana($v, 'n'));
        for ($i = $start; $i < count($rows); $i++) {
            $r = $rows[$i];
            $line = ($i + 1).'行目';
            $rawDate = $get($r, 'date');
            if ($rawDate === '' && implode('', array_map('trim', array_map('strval', $r))) === '') {
                continue;   // 空の行
            }
            $ymd = self::date($rawDate, $month);
            if ($ymd === null) {
                $errors[] = $line.'：日付「'.$rawDate.'」が読めないか、'.$month->month.'月の日ではありません（例 '.$month->format('Y/m').'/7）。';

                continue;
            }
            $md = Carbon::parse($ymd)->format('n/j');

            // 交通費
            $fare = $num($get($r, 'fare'));
            if ($fare !== '') {
                if (! preg_match('/^\d{1,6}$/', $fare)) {
                    $errors[] = $line.'（'.$md.'）：交通費「'.$get($r, 'fare').'」は数字で書いてください（例 640）。';
                } elseif (! isset($work[$ymd])) {
                    $errors[] = $line.'（'.$md.'）：この日はECSにお仕事（確定のアサイン）が無いので、交通費を入れられません。担当にお知らせください。';
                } elseif (isset($travel[$ymd]) && $travel[$ymd]['amount'] !== (int) $fare) {
                    $errors[] = $line.'（'.$md.'）：同じ日に交通費が2つ書いてあります（'.number_format($travel[$ymd]['amount']).'円と'.number_format((int) $fare).'円）。1行にだけ書いてください。';
                } else {
                    $travel[$ymd] = ['amount' => (int) $fare, 'memo' => mb_substr($get($r, 'route'), 0, 200)];
                }
            }

            // 手当
            $kindRaw = $get($r, 'kind');
            if ($kindRaw !== '') {
                $kind = self::kind($kindRaw, $kinds);
                if ($kind === null) {
                    $errors[] = $line.'（'.$md.'）：手当の種類「'.$kindRaw.'」がありません（使える種類：'.implode('・', array_keys($kinds)).'）。';

                    continue;
                }
                $qty = $num($get($r, 'qty'));
                $qty = $qty === '' ? 1 : (preg_match('/^\d{1,2}$/', $qty) ? (int) $qty : null);
                if (! $qty) {
                    $errors[] = $line.'（'.$md.'）：手当の回数「'.$get($r, 'qty').'」は 1〜99 の数字で書いてください（空なら1回）。';

                    continue;
                }
                $price = $kinds[$kind];
                if ($price === null) {
                    $p = $num($get($r, 'price'));
                    if (! preg_match('/^\d{1,7}$/', $p) || (int) $p < 1) {
                        $errors[] = $line.'（'.$md.'）：'.$kind.'は金額が決まっていないので、「手当の金額」に書いてください。';

                        continue;
                    }
                    $price = (int) $p;
                }
                if (isset($recorded[$kind.'|'.$ymd])) {
                    $skipped[] = $md.' の'.$kind.'（担当がもう入れているので入れませんでした）';

                    continue;
                }
                $key = $kind.'|'.$price;
                $allow[$key]['kind'] = $kind;
                $allow[$key]['price'] = $price;
                $allow[$key]['days'][] = (int) Carbon::parse($ymd)->day;
                $allow[$key]['qty'] = ($allow[$key]['qty'] ?? 0) + $qty;
                $memo = $get($r, 'memo');
                if ($memo !== '') {
                    $allow[$key]['memos'][] = ['md' => $md, 'text' => $memo];
                }
            }
        }

        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'travel' => [], 'allowances' => [], 'skipped' => []];
        }
        $out = [];
        foreach ($allow as $a) {
            $days = array_values(array_unique($a['days']));
            sort($days);
            // メモは、日が2つ以上のときだけ頭に日付を付ける（1日だけなら品目名に日付があるので二重になる）。
            $memos = array_map(fn ($m) => (count($days) > 1 ? $m['md'].' ' : '').$m['text'], $a['memos'] ?? []);
            $out[] = ['kind' => $a['kind'], 'days' => $days, 'qty' => $a['qty'], 'price' => $a['price'], 'memo' => mb_substr(implode('／', $memos), 0, 200)];
        }
        if (! $travel && ! $out && ! $skipped) {
            return $fail('入れるものがありませんでした（交通費か手当の欄に書いてから保存してください）。');
        }

        return ['ok' => true, 'errors' => [], 'travel' => $travel, 'allowances' => $out, 'skipped' => $skipped];
    }

    /** 品目名。例「運転手当：11/7、21」（⑤ の「手当を選ぶ」と同じ形）。 */
    public static function allowanceLabel(int $month, string $kind, array $days): string
    {
        $label = $kind.'：'.$month.'/'.implode('、', $days);

        return mb_strlen($label) > 150 ? mb_substr($label, 0, 149).'…' : $label;
    }

    /** 「2026/11/7」「2026-11-07」「11/7」「11月7日」→ Y-m-d（その月の日だけ）。 */
    private static function date(string $v, Carbon $month): ?string
    {
        $v = trim(mb_convert_kana($v, 'as'));
        if (preg_match('#^(\d{4})[/\-.年](\d{1,2})[/\-.月](\d{1,2})日?#u', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/\-.月](\d{1,2})日?#u', $v, $m)) {
            [$y, $mo, $d] = [(int) $month->year, (int) $m[1], (int) $m[2]];
        } else {
            return null;
        }
        if ($y !== (int) $month->year || $mo !== (int) $month->month || ! checkdate($mo, $d, $y)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $y, $mo, $d);
    }

    /** 手当の種類を名前で探す（全角半角・前後の空白は気にしない。「運転」だけでも1つに決まれば OK）。 */
    private static function kind(string $v, array $kinds): ?string
    {
        $n = fn ($s) => mb_strtolower(trim(mb_convert_kana((string) $s, 'asKV')));
        $v = $n($v);
        foreach (array_keys($kinds) as $k) {
            if ($n($k) === $v) {
                return $k;
            }
        }
        $hit = array_values(array_filter(array_keys($kinds), fn ($k) => str_contains($n($k), $v)));

        return count($hit) === 1 ? $hit[0] : null;
    }
}
