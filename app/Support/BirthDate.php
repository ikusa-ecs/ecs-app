<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * 生年月日（people.birth_date）の「入れ方・確かめ方」の正本（2026-12-09 小沼さん）。
 *
 * 【なぜ要るか】
 *   飛行機・宿の手配に生年月日が要る。身分証と違う日付だと手配ができない。
 *   入れられる画面が多い（初期設定・マイプロフィール・マイページ・スタッフ画面・名簿・社員名簿）ので、
 *   決まりを画面ごとに書き写すと食い違う。**決まりはここ1か所**に置く。
 *
 * 【入社年月日（HireDate）との違い】
 * ⚠ 入社年月日の欄に生年月日を入れてしまう事故が2回あった。混ざらないよう、わざと別の部品にしてある。
 *   ・日は「分からなければ1日」ではなく**必ず選ぶ**（生年月日なので）
 *   ・2月30日のような無い日は、寄せずに**エラー**にする（勝手に直すと身分証と違う日になる）
 *
 * 【送られてくる形】
 *   画面からは birth_y / birth_m / birth_d の3つが届く。
 *   [[\App\Http\Middleware\NormalizeBirthDate]] がこれを birth_date（Y-m-d）に組み立て直す。
 *
 * 【保存の決まり】
 * ⚠ どの画面でも「空で送られてきたら、入っている値を消さない」。
 *   画面によって欄が無い／読み込み前に保存された、などで入力済みの値が消えるのがいちばん怖いため。
 */
final class BirthDate
{
    /** 選べる・保存できる一番古い日（これより前は入力ミスとみなす）。 */
    public const OLDEST = '1920-01-01';

    /** プルダウンに出す一番古い年（これより前の人は、保存済みの値があるときだけ出す）。 */
    public const FIRST_YEAR = 1940;

    /** これより若い日付はエラー（15歳未満は働けないので、入力ミスとみなす）。 */
    public const MIN_AGE = 15;

    /** 年・月・日のどれかが欠けているときに入れる、わざと日付として読めない値（入力チェックで止める）。 */
    public const INCOMPLETE = '0000-00-00';

    /**
     * 入力チェックの決まり。⚠ 画面ごとに書き写さず、これを使う。
     * bail ＝最初に引っかかった1つだけ伝える（同じ欄に3つも赤字が出ると読まれない）。
     * ⚠ 「必須」は画面によって違うので、ここには入れない（初期設定だけ required を足す）。
     */
    public const RULE = ['bail', 'nullable', 'date', 'after_or_equal:'.self::OLDEST, 'before_or_equal:-'.self::MIN_AGE.' years'];

    /** エラー文に出す日本語名。 */
    public const LABELS = ['birth_date' => '生年月日'];

    /** エラー文の言い換え（やわらかく、でも何を直せばよいか分かるように）。 */
    public const MESSAGES = [
        'birth_date.required' => '生年月日を選んでください（飛行機・宿泊の手配に使います）。',
        'birth_date.date' => '生年月日は年・月・日をすべて選んでください（2月30日のような無い日は選べません）。',
        'birth_date.after_or_equal' => '生年月日が1920年より前になっています。身分証と同じ生年月日を選んでください。',
        'birth_date.before_or_equal' => '生年月日が今日より後、または15歳未満になっています。身分証と同じ生年月日を選んでください。',
    ];

    /**
     * プルダウンに出す年の一覧（古い順）。
     * ⚠ 入社年月日と違い「新しい順」にしない＝生年月日は昔の年なので、古い順の方が探しやすい。
     *   保存済みの年が範囲の外（1920〜1939年）にあるときは、その年も足す（選び直しで消えないように）。
     */
    public static function years(?string $keepYear = null): array
    {
        $to = (int) CarbonImmutable::now()->year - self::MIN_AGE;
        $from = self::FIRST_YEAR;
        if ($keepYear !== null && $keepYear !== '' && (int) $keepYear < $from && (int) $keepYear >= 1900) {
            $from = (int) $keepYear;
        }

        return range($from, $to);
    }

    /**
     * 年の横に添える和暦（「1995年（平成7年）」）。身分証が和暦の方も多いので、探しやすくする。
     */
    public static function wareki(int $year): string
    {
        if ($year >= 2019) {
            return '令和'.($year === 2019 ? '元' : $year - 2018).'年';
        }
        if ($year >= 1989) {
            return '平成'.($year === 1989 ? '元' : $year - 1988).'年';
        }
        if ($year >= 1926) {
            return '昭和'.($year === 1926 ? '元' : $year - 1925).'年';
        }

        return '大正'.($year - 1911).'年';
    }

    /**
     * 年・月・日 → 'Y-m-d'。
     *
     * ・3つとも空 ………… null（＝未入力）
     * ・どれかだけ空 …… self::INCOMPLETE（＝「すべて選んでください」で止める）
     * ・無い日（2/30）… そのまま返す（＝入力チェックの date で止める。寄せない）
     */
    public static function compose(mixed $y, mixed $m, mixed $d): ?string
    {
        $y = trim((string) $y);
        $m = trim((string) $m);
        $d = trim((string) $d);

        if ($y === '' && $m === '' && $d === '') {
            return null;
        }
        if ($y === '' || $m === '' || $d === '' || ! ctype_digit($y.$m.$d)) {
            return self::INCOMPLETE;
        }

        return sprintf('%04d-%02d-%02d', (int) $y, (int) $m, (int) $d);
    }

    /** 'Y-m-d' → ['y' => '1995', 'm' => '4', 'd' => '1']（空なら全部 ''）。 */
    public static function parts(mixed $date): array
    {
        if ($date instanceof \DateTimeInterface) {
            $date = $date->format('Y-m-d');
        }
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim((string) $date), $mt)) {
            return ['y' => '', 'm' => '', 'd' => ''];
        }

        return ['y' => (string) (int) $mt[1], 'm' => (string) (int) $mt[2], 'd' => (string) (int) $mt[3]];
    }

    /**
     * 送られてきた値を本人に入れる（保存はしない）。
     * ⚠ 空・キーが無いときは**何もしない**＝入力済みの値を空で上書きしない（どの画面でも同じ決まり）。
     *
     * @param  array<string, mixed>  $input
     */
    public static function apply(\App\Models\Person $person, array $input): void
    {
        $v = trim((string) ($input['birth_date'] ?? ''));
        if ($v !== '') {
            $person->birth_date = $v;
        }
    }
}
