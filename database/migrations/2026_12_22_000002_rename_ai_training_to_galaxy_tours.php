<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * コンテンツ「AI研修」（CT-052）を「ギャラクシーツアーズ」に名前を変える（2026-12-22 小沼さん「AI研修はギャラクシーツアーズになった・かえてほしい」）。
 * 略称は「AI研修」にして、カレンダーの予定名などは今までどおり短く出す。
 * フォルダを作る場所＝コンテンツの表「ギャラクシーツアーズ」の行（あそぶ社員研修）とつなぐ。
 * 案件は名前（projects.content_names）でコンテンツを覚えているので、「AI研修」の案件も新しい名前に書きかえる（名前が変わると台帳と合わなくなるため）。
 */
return new class extends Migration
{
    private const OLD = 'AI研修';

    private const NEW = 'ギャラクシーツアーズ';

    public function up(): void
    {
        $c = DB::table('contents')->where('id', 'CT-052')->where('content_name', self::OLD)->first();
        if (! $c) {
            return;
        }
        $set = ['content_name' => self::NEW];
        if (trim((string) ($c->short_name ?? '')) === '') {
            $set['short_name'] = self::OLD;
        }
        if (Schema::hasColumn('contents', 'drive_service')) {
            $set['drive_service'] = self::NEW;
        }
        DB::table('contents')->where('id', 'CT-052')->update($set);

        DB::table('projects')->whereNotNull('content_names')->where('content_names', 'like', '%AI%')   // 日本語は \u でしまわれていることがあるので、英字の部分で絞る
            ->orderBy('id')->get(['id', 'content_names'])->each(function ($p) {
                $names = json_decode((string) $p->content_names, true);
                if (! is_array($names) || ! in_array(self::OLD, $names, true)) {
                    return;
                }
                $names = array_map(fn ($n) => $n === self::OLD ? self::NEW : $n, $names);
                DB::table('projects')->where('id', $p->id)->update(['content_names' => json_encode($names, JSON_UNESCAPED_UNICODE)]);
            });
    }

    public function down(): void
    {
        // 人があとから直したかもしれないので、戻さない
    }
};
