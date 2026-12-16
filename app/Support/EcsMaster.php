<?php

namespace App\Support;

/**
 * 「この日から先の案件は、ECSが正」（2026-12-16 小沼さん決定）。
 *
 * 【なぜ】2026-12-15 から東京はセールスもECSに案件を入れるようになった。ECSのほうが新しい・詳しいことが
 *   増えたので、アサイン表の古い値・空欄でECSを上書きしないようにする。
 *
 * 【何が変わるか】この日から先の案件は、アサイン表の取込（下見・取込・毎朝の自動取込）で**何も入れない**。
 *   案件の中身もスタッフも、すでにある案件も新しい案件も入れない。表にだけある案件は、セールスに
 *   マイページから登録してもらう（取込で作らない）。
 *   ⚠ 下見と取込で必ずこの1か所を見る（片方だけだと「入らないはずが入る」事故になる）。
 *
 * 拠点ごとに日付を持つ。書いていない拠点は今までどおり（全部取り込める）。
 */
final class EcsMaster
{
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

    /** 画面・知らせに出す言い方（例「2月1日以降」）。 */
    public static function label(string $office): string
    {
        $from = self::from($office);

        return $from === null ? '' : (int) substr($from, 5, 2).'月'.(int) substr($from, 8, 2).'日以降';
    }
}
