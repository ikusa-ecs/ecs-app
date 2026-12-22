<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 「オリジナルWS」（CT-201）を「オリジナルワークショップ」（CT-228）1つにまとめる（2026-12-22 小沼さん「WSがワークショップの略」「オリジナルワークショップ1つにまとめて」）。
 * 案件の名前（content_names）とID（content_ids）を書きかえ、CT-201 は消さずに「使わない」にする（ほかの表から参照されていても壊れないように）。
 */
return new class extends Migration
{
    private const OLD_ID = 'CT-201';

    private const NEW_ID = 'CT-228';

    private const OLD = 'オリジナルWS';

    private const NEW = 'オリジナルワークショップ';

    public function up(): void
    {
        if (! DB::table('contents')->where('id', self::NEW_ID)->exists()) {
            return;
        }
        DB::table('projects')->where(fn ($q) => $q->where('content_names', 'like', '%WS%')->orWhere('content_ids', 'like', '%'.self::OLD_ID.'%'))   // 日本語は \u でしまわれていることがあるので、英字で絞る
            ->orderBy('id')->get(['id', 'content_names', 'content_ids'])->each(function ($p) {
                $set = [];
                $names = json_decode((string) $p->content_names, true);
                if (is_array($names) && in_array(self::OLD, $names, true)) {
                    $set['content_names'] = json_encode(array_values(array_unique(array_map(fn ($n) => $n === self::OLD ? self::NEW : $n, $names))), JSON_UNESCAPED_UNICODE);
                }
                $ids = json_decode((string) $p->content_ids, true);
                if (is_array($ids) && in_array(self::OLD_ID, $ids, true)) {
                    $set['content_ids'] = json_encode(array_values(array_unique(array_map(fn ($n) => $n === self::OLD_ID ? self::NEW_ID : $n, $ids))));
                }
                if ($set) {
                    DB::table('projects')->where('id', $p->id)->update($set);
                }
            });
        DB::table('contents')->where('id', self::OLD_ID)->update(['active' => false]);
    }

    public function down(): void
    {
        // 人があとから直したかもしれないので、戻さない
    }
};
