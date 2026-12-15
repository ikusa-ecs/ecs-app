<?php

namespace App\Support;

use App\Models\StaffInvoice;
use App\Models\StaffInvoiceItem;

/**
 * 常勤さんの通勤交通費（2026-12-15 小沼さん）。
 * 常勤さんは日によって在宅／出社で、出社先も Arena と One-Ikebukuro で降りる駅が違う。
 * 書き方は人によってばらばらだったので、ECS で形をそろえる：
 *   出勤簿を読んだ日ごとに「在宅／Arena／One-Ikebukuro」を選ぶ → 場所ごとに「区間（駅の名前）・往復運賃」→
 *   ⑤ に場所ごと1行「通勤交通費 Arena（新宿〜○○）11/2・4・9」回数 × 往復運賃。在宅の日は入れない。
 *   1日に両方回る日（家⇒池袋⇒Arena⇒家 など）は「その他」＝その日だけ区間と金額を書く（覚えない・同じ区間と金額の日は1行にまとめる）。
 * 区間と運賃は場所ごとに覚える（前に入れた ⑤ の行から読む＝別の保存場所は作らない）。初めては空。
 * 出勤簿に「在宅」「Arena」「池袋」などの字があれば、その日ははじめから選んでおく（書いてある人と無い人がいる）。
 * 出社先は拠点ごと・設定画面で変えられる（2026-12-15 小沼さん「名古屋も大阪もちがう」「設定画面で変えれるように」）。
 *   はじめ＝東京は Arena／One-Ikebukuro、ほかの拠点は 事務所。settings の commute_places.{拠点}（1行に1つ）。
 * 覚えた運賃は「通勤交通費 {出社先の名前}」で探す＝名前を変えると、その名前では初めて扱い（空）になる。
 */
class CommuteFare
{
    public const PREFIX = '通勤交通費';

    /** 出社先。キー＝送る値・値＝画面と品目名に出す名前。 */
    /** 設定が無いときの出社先。ここに無い拠点は DEFAULT_OTHER。 */
    public const DEFAULTS = ['東京' => ['Arena', 'One-Ikebukuro']];

    public const DEFAULT_OTHER = ['事務所'];

    public const MAX_PLACES = 6;

    public const MAX_NAME = 30;

    /** その拠点の出社先の名前（設定画面の値・無ければはじめの値）。 */
    public static function namesFor(?string $office): array
    {
        $office = trim((string) $office);
        $raw = $office !== '' ? \App\Models\Setting::get('commute_places.'.$office) : null;
        if ($raw === null) {
            return self::DEFAULTS[$office] ?? self::DEFAULT_OTHER;
        }

        return self::parseNames((string) $raw);
    }

    /** 設定画面の文字（1行に1つ・「、」区切りも可）→ 名前の並び。空行・重なり・長すぎは外す。 */
    public static function parseNames(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\r\n、,，]+/u', $raw) as $n) {
            $n = trim(mb_substr(trim($n), 0, self::MAX_NAME));
            if ($n !== '' && ! in_array($n, $out, true)) {
                $out[] = $n;
            }
        }

        return array_slice($out, 0, self::MAX_PLACES);
    }

    /** 設定画面から保存（空なら設定を消す＝はじめの値に戻る）。 */
    public static function saveNames(string $office, string $raw): void
    {
        $names = self::parseNames($raw);
        if ($names === []) {
            \App\Models\Setting::where('key', 'commute_places.'.$office)->delete();

            return;
        }
        \App\Models\Setting::put('commute_places.'.$office, implode("\n", $names));
    }

    /** その人の拠点で選べる出社先（キー p1, p2… ⇒ 名前）。在宅・その他は別に必ず出る。 */
    public static function placesFor(?string $office): array
    {
        $out = [];
        foreach (self::namesFor($office) as $i => $n) {
            $out['p'.($i + 1)] = $n;
        }

        return $out;
    }

    /**
     * 出勤簿の行の字から、その日の場所の見当をつける（無ければ null＝本人が選ぶ）。
     * 在宅の字＝home／出社先の名前がそのまま書いてある＝その場所／アリーナ・池袋などの言いかえも拾う。
     */
    public static function guess(string $text, array $places): ?string
    {
        $t = self::norm($text);
        if ($t === '') {
            return null;
        }
        if (preg_match('/在宅|リモート|ﾘﾓｰﾄ|テレワーク|remote|自宅/u', $t)) {
            return 'home';
        }
        foreach ($places as $k => $n) {
            if (str_contains($t, self::norm($n))) {
                return $k;
            }
        }
        $alias = ['arena' => '/arena|アリーナ/u', 'ikebukuro' => '/ikebukuro|池袋|ワン池/u'];
        foreach ($places as $k => $n) {
            foreach ($alias as $word => $re) {
                if (str_contains(self::norm($n), $word) && preg_match($re, $t)) {
                    return $k;
                }
            }
        }
        if (count($places) === 1 && preg_match('/事務所|出社|オフィス|office/u', $t)) {
            return array_key_first($places);
        }

        return null;
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(trim(mb_convert_kana($s, 'as')));
    }

    /** 品目名。例「通勤交通費 Arena（新宿〜○○）11/2・4・9」。150文字に収める。 */
    public static function label(int $month, string $placeName, string $route, array $days): string
    {
        sort($days);
        $route = trim($route);
        $label = self::PREFIX.' '.$placeName.($route !== '' ? '（'.$route.'）' : '').' '.$month.'/'.implode('・', $days);

        return mb_strlen($label) > 150 ? mb_substr($label, 0, 149).'…' : $label;
    }

    /** 「その他」の日の品目名。例「通勤交通費 その他（新宿〜池袋〜新木場〜新宿）11/9」。 */
    public static function otherLabel(int $month, string $route, array $days): string
    {
        sort($days);
        $label = self::PREFIX.' その他（'.trim($route).'） '.$month.'/'.implode('・', $days);

        return mb_strlen($label) > 150 ? mb_substr($label, 0, 149).'…' : $label;
    }

    /**
     * 場所ごとに、前に入れた区間と往復運賃（いちばん新しいもの）。
     *
     * @return array<string, array{fare: int, route: string}>
     */
    public static function memory(string $staffId, ?string $office = '東京'): array
    {
        $out = [];
        foreach (self::placesFor($office) as $key => $name) {
            $item = StaffInvoiceItem::query()
                ->whereIn('staff_invoice_id', StaffInvoice::where('staff_id', $staffId)->select('id'))
                ->where('label', 'like', self::PREFIX.' '.$name.'%')
                ->orderByDesc('updated_at')->orderByDesc('id')->first(['label', 'unit_price']);
            if ($item) {
                $route = preg_match('/^'.preg_quote(self::PREFIX.' '.$name, '/').'（(.*?)）/u', (string) $item->label, $m) ? $m[1] : '';
                $out[$key] = ['fare' => (int) $item->unit_price, 'route' => $route];
            }
        }

        return $out;
    }
}
