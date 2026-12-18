<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 機材の台帳の「結ぶ名前」を新しい名前に戻し、こわれた案件の音響機材の欄を片づける（2026-12-18 水内さんの不具合報告）。
 *
 * 何が起きたか：
 *   2026_12_18_000001（東京の14行を元に戻す）が、結ぶ名前（option_label）を **12/3 より前の名前**（SANWA・クラシックプロ大中小）で戻した。
 *   ＝案件の欄（サンワ・CLASSIC PRO）と名前が合わず、
 *     ・車・音響機材の空きで、押さえていても「不要（サンワ）」と出る
 *     ・カレンダーからの書き戻しで前の名前が足され「サンワ1号+SANWA1号」「CLASSIC PRO小+クラシックプロ小・TOA」のように二重になる
 *   YAMAHA の行も結ぶ名前が空に戻った。
 *
 * 直すもの：
 *   1. gear_calendars.option_label：前の名前 → 新しい名前（全拠点）。表示名に YAMAHA がある音響の行で空なら YAMAHA。
 *   2. projects.audio_equipment：前の名前を新しい名前に直し、ほかの区切り（+）に同じ号がもう入っている区切りは消す。
 *      例「サンワ1号+SANWA1号」→「サンワ1号」／「CLASSIC PRO小+クラシックプロ小・TOA」→「CLASSIC PRO小・TOA」／「不要+SANWA2号」→「不要+サンワ2号」
 * ⚠ 編集履歴には残さない（人が直したのではないため・12/3 の名前の書き換えと同じ）。
 */
return new class extends Migration
{
    /** 旧 => 新（OfficeOptions::RENAMED と同じ。マイグレーションはあとでアプリが変わっても同じ動きをするよう、ここに写しを持つ）。 */
    private const MAP = [
        'SANWA' => 'サンワ',
        'クラシックプロ大' => 'CLASSIC PRO大',
        'クラシックプロ中' => 'CLASSIC PRO中',
        'クラシックプロ小' => 'CLASSIC PRO小',
    ];

    public function up(): void
    {
        if (Schema::hasTable('gear_calendars')) {
            foreach (self::MAP as $old => $new) {
                DB::table('gear_calendars')->where('option_label', $old)->update(['option_label' => $new]);
            }
            DB::table('gear_calendars')->where('kind', 'audio')->where('label', 'like', '%YAMAHA%')
                ->where(fn ($q) => $q->whereNull('option_label')->orWhere('option_label', ''))
                ->update(['option_label' => 'YAMAHA']);
        }

        if (Schema::hasTable('projects')) {
            $q = DB::table('projects')->select(['id', 'audio_equipment'])->where(function ($w) {
                foreach (array_keys(self::MAP) as $old) {
                    $w->orWhere('audio_equipment', 'like', '%'.$old.'%');
                }
            });
            foreach ($q->get() as $row) {
                $was = (string) $row->audio_equipment;
                $now = self::repair($was);
                if ($now !== $was) {
                    DB::table('projects')->where('id', $row->id)->update(['audio_equipment' => $now]);
                }
            }
        }
    }

    public function down(): void
    {
        // 戻さない（前の名前に戻す意味はない）
    }

    /** 欄1つを直す（テストからも呼ぶ）。 */
    public static function repair(string $value): string
    {
        $tokens = array_values(array_filter(array_map(
            fn ($t) => trim(strtr($t, self::MAP)),
            explode('+', $value)
        ), fn ($t) => $t !== ''));
        $parts = array_map([self::class, 'parts'], $tokens);
        $keep = [];
        foreach ($tokens as $i => $t) {
            $drop = false;
            foreach ($tokens as $j => $u) {
                if ($i === $j || ! $parts[$i] || array_diff($parts[$i], $parts[$j])) {
                    continue;
                }
                // 自分の号が全部ほかの区切りに入っている：同じなら後ろのほうを消す・ほかのほうが多ければ自分を消す
                if (count($parts[$i]) < count($parts[$j]) || $j < $i) {
                    $drop = true;
                    break;
                }
            }
            if (! $drop) {
                $keep[] = $t;
            }
        }

        return implode('+', $keep);
    }

    /** 「サンワ1号・3号・YAMAHA」→ [サンワ1号, サンワ3号, YAMAHA]（数字だけの号は前の名前を付ける）。 */
    private static function parts(string $token): array
    {
        $out = [];
        $prefix = '';
        foreach (array_map('trim', explode('・', $token)) as $p) {
            if ($p === '') {
                continue;
            }
            if (preg_match('/^[0-9０-９]+号$/u', $p)) {
                $p = $prefix.$p;
            } elseif (preg_match('/^(.*?)[0-9０-９]+号$/u', $p, $m)) {
                $prefix = $m[1];
            } else {
                $prefix = '';
            }
            $out[] = $p;
        }

        return array_values(array_unique($out));
    }
};
