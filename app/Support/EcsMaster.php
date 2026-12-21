<?php

namespace App\Support;

/**
 * 「この日から先の案件は、ECSが正」（2026-12-16 小沼さん決定）。
 *
 * 【なぜ】2026-12-15 から東京はセールスもECSに案件を入れるようになった。ECSのほうが新しい・詳しいことが
 *   増えたので、アサイン表の古い値・空欄でECSを上書きしないようにする。
 *
 * 【何が変わるか】この日から先の案件は、アサイン表の取込で**ECSの値を書き換えない**。
 *   ・毎朝の自動取込（朝チェックのスクリプト＝空欄だけ埋めるの印 fill_blanks を送らない）… 今までどおり**何も入れない**。
 *   ・人が押した取込（/past-import の画面・/diff-check の画面＝fill_blanks=1 を送る）… **空欄だけ埋める**
 *     （2026-12-21 小沼さん決定「2月の取り込みで空白の情報が埋まるのは取り込みできるにしよう」。
 *      きっかけ＝飯島さん「2月の『この内容で取り込む』が押せません」＝2月は全部「ECSが正」で、押せるものが無かった）。
 *       - 案件の項目：ECSの欄が空（null・空文字・空白だけ・空の並び）で、表に値があるところだけ入れる（fillBlanks）。
 *         ECSに値がある欄は変えない・何も消さない・キャンセルの印は入れない。
 *       - スタッフ：「人を足すだけ」と同じ＝ECSにまだいない人だけ足す。外さない・役割も備考も変えない。
 *       - ECSにまだ無い案件（表にだけある案件）は今までどおり作らない＝セールスにマイページから登録してもらう。
 *   ⚠ 下見と取込で必ずこの1か所を見る（片方だけだと「入らないはずが入る」事故になる）。
 *
 * 拠点ごとに日付を持つ。書いていない拠点は今までどおり（全部取り込める）。
 */
final class EcsMaster
{
    /**
     * 人が押した取込で「空欄だけ埋める」を頼む印（リクエストの項目名）。
     * ⚠ 毎朝の自動取込（朝チェックのスクリプト）はこれを送らない＝ECSが正の日は今までどおり何も入れない
     *   （2026-12-21 小沼さん「手で押したときだけ」）。
     */
    public const FILL_PARAM = 'fill_blanks';

    /** その取込が「空欄だけ埋める」を頼んでいるか（人が画面で押したときだけ true）。 */
    public static function fillRequested(\Illuminate\Http\Request $request): bool
    {
        return $request->boolean(self::FILL_PARAM);
    }

    /** 空欄か（null・空文字・空白だけ（全角も）・空の並び）。false や 0 は「値がある」とみなす。 */
    public static function isBlank($value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $v) {
                if (! self::isBlank($v)) {
                    return false;
                }
            }

            return true;
        }
        if (is_bool($value) || is_int($value) || is_float($value)) {
            return false;
        }

        return preg_replace('/[\s\x{3000}]+/u', '', (string) $value) === '';
    }

    /**
     * 「空欄だけ埋める」で入れてよい項目だけに絞る（2026-12-21 小沼さん決定）。
     * ⚠ 下見（差分）と取込の両方がここを通す＝「下見では変わらないと出たのに書き換わる」を作らない。
     *
     *   ・くらべる項目（SheetDiff::fields）だけ＝状態・公開・募集・拠点・名前などは入れない
     *   ・ECSの欄が空で、表に値があるときだけ
     *   ・キャンセルの印（is_cancelled）は入れない＝ECSが正の日はキャンセルもECSで決める
     *   ・運営人数を「仮」で出したもの（表が空欄だった）は入れない＝表に書いてある値ではないため
     *   ・ECSの運営人数が「仮」なら空欄あつかい＝表に本当の人数があれば入れて仮の印を外す（2026-12-21）
     *
     * @param  array<string, mixed>  $attrs  取込が入れようとしている中身（keepOnUpdate のあと）
     * @return array<string, mixed>
     */
    public static function fillBlanks(\App\Models\Project $existing, array $attrs): array
    {
        if (! empty($attrs['count_tentative'])) {
            unset($attrs['required_count'], $attrs['required_count_min'], $attrs['count_tentative']);
        }
        // ECSの運営人数が「仮」（count_tentative＝仮うめ）なら、人数は空欄とみなす（2026-12-21 小沼さん）。
        //   表にセールスが書いた本当の人数があれば入れて、仮の印を外す（ふつうの取込で人数が届いたときと同じ）。
        //   表の運営人数が空欄なら、上で外しているのでECSのまま（仮のまま）。
        $countWasTentative = (bool) $existing->getAttribute('count_tentative');
        $countFields = ['required_count', 'required_count_min'];

        $out = [];
        foreach (SheetDiff::fields() as $field) {
            if ($field === 'is_cancelled' || $field === 'count_tentative' || ! array_key_exists($field, $attrs)) {
                continue;
            }
            $ecsBlank = self::isBlank($existing->getAttribute($field))
                || ($countWasTentative && in_array($field, $countFields, true));
            if (self::isBlank($attrs[$field]) || ! $ecsBlank) {
                continue;
            }
            $out[$field] = $attrs[$field];
        }
        if (array_key_exists('required_count', $out) && $countWasTentative) {
            $out['count_tentative'] = false;
        }

        return $out;
    }
    /** 拠点 => この日（を含む）から先はECSが正。 */
    public const FROM = [
        '東京' => '2027-02-01',
    ];

    /** その拠点の「ECSが正」の始まりの日（無ければ null）。 */
    public static function from(string $office): ?string
    {
        return self::FROM[$office] ?? null;
    }

    /** その拠点・その日の案件は、表から取り込まない（ECSが正）か。日付が読めないときは false（今までどおり）。 */
    public static function applies(string $office, ?string $date): bool
    {
        $from = self::from($office);
        if ($from === null || ! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        return $date >= $from;
    }

    /**
     * 「今日から、ECSが正の日の前の日まで」（東京は 今日〜1/31）か＝スタッフはECSが正の日（2026-12-21 小沼さん）。
     *   ・ECSで保存したら、表の空いているマスだけ埋めて、スタッフはECSのとおりに書く（SheetWriteBack の blanks）
     *   ・表→ECSの取込では、スタッフは「足すだけ」（ECSのアサインを消さない・役割も備考も変えない）。案件の欄は今までどおり入る
     *     （小沼さん「アサインはECSですでにしてるからECSを正としてほしい」「足すだけにする」）
     * ⚠ 書き戻し・下見・取込はみなここを見る（範囲がずれないように1か所）。拠点は東北も東京として見る（OfficeScope::groupOf）。
     * 今日＝日本時間。今日より前・ECSが正の日から先・ECSが正の日が無い拠点は false。
     */
    public static function staffOnly(?string $office, ?string $date): bool
    {
        $group = OfficeScope::groupOf($office);
        $from = self::from($group);
        if ($from === null || ! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        return $date < $from && $date >= \Illuminate\Support\Carbon::now('Asia/Tokyo')->format('Y-m-d');
    }

    /** 画面・知らせに出す言い方（例「2月1日以降」）。 */
    public static function label(string $office): string
    {
        $from = self::from($office);

        return $from === null ? '' : (int) substr($from, 5, 2).'月'.(int) substr($from, 8, 2).'日以降';
    }
}
