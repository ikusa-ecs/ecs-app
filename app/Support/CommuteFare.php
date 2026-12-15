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
 * ⚠ 場所を足すときは PLACES に1行足す（ラベルの頭の「通勤交通費 {名前}」で覚えた運賃を探す）。
 */
class CommuteFare
{
    public const PREFIX = '通勤交通費';

    /** 出社先。キー＝送る値・値＝画面と品目名に出す名前。 */
    public const PLACES = ['arena' => 'Arena', 'ikebukuro' => 'One-Ikebukuro'];

    /** 出勤簿の行の字から、その日の場所の見当をつける（無ければ null＝本人が選ぶ）。 */
    public static function hint(string $text): ?string
    {
        $t = mb_strtolower(mb_convert_kana($text, 'as'));
        if ($t === '') {
            return null;
        }
        if (preg_match('/在宅|リモート|ﾘﾓｰﾄ|テレワーク|remote|自宅/u', $t)) {
            return 'home';
        }
        if (preg_match('/arena|アリーナ/u', $t)) {
            return 'arena';
        }
        if (preg_match('/one-?ikebukuro|池袋|ikebukuro|ワン池/u', $t)) {
            return 'ikebukuro';
        }

        return null;
    }

    /** 品目名。例「通勤交通費 Arena（新宿〜○○）11/2・4・9」。150文字に収める。 */
    public static function label(int $month, string $placeKey, string $route, array $days): string
    {
        sort($days);
        $route = trim($route);
        $label = self::PREFIX.' '.self::PLACES[$placeKey].($route !== '' ? '（'.$route.'）' : '').' '.$month.'/'.implode('・', $days);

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
    public static function memory(string $staffId): array
    {
        $out = [];
        foreach (self::PLACES as $key => $name) {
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
