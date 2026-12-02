<?php

namespace App\Support;

/**
 * 東北の案件かどうか（2026-12-02 小沼さん決定）。
 *
 * 東北は東京の管轄なので、登録拠点は「東京」で入ることが多い（SF連携で来る案件も同じ）。
 * そこで「会場住所が東北6県」なら、登録拠点が東京でも東北の案件と見なす。
 * 登録拠点が「東北」の案件も、今までどおり東北の案件。
 * ⚠ 管轄（どの拠点の案件か）は変えない＝見え方・締切・エントリーの届き先は登録拠点のまま。
 */
class TohokuArea
{
    public const PREFECTURES = ['青森県', '岩手県', '宮城県', '秋田県', '山形県', '福島県'];

    public static function isTohoku(?string $office, ?string $address): bool
    {
        if (trim((string) $office) === '東北') {
            return true;
        }
        $a = (string) $address;
        foreach (self::PREFECTURES as $pref) {
            if (str_contains($a, $pref)) {
                return true;
            }
        }

        return false;
    }
}
