<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * コンテンツ「BOSAI TRIAL」（略称 防災トライアル）をマスタに足す（2026-12-22 小沼さん「マスタに追加して」）。
 * フォルダを作る場所＝コンテンツの表「BOSAI TRIAL」の行（★リアル案件フォルダの「その他」）とつなぐ。
 * ID はマスタの追加と同じく、CT-の最大＋1。同じ名前がもうあれば何もしない。
 */
return new class extends Migration
{
    public function up(): void
    {
        // 台帳が空（テスト・作りたてのDB）なら足さない。同じ名前がもうあれば足さない。
        if (! DB::table('contents')->exists() || DB::table('contents')->where('content_name', 'BOSAI TRIAL')->exists()) {
            return;
        }
        $max = DB::table('contents')->where('id', 'like', 'CT-%')->pluck('id')->map(fn ($id) => (int) substr($id, 3))->max();
        $row = [
            'id' => 'CT-'.str_pad((string) (($max ?? 0) + 1), 3, '0', STR_PAD_LEFT),
            'content_name' => 'BOSAI TRIAL',
            'short_name' => '防災トライアル',
            'is_physical' => true,
            'active' => true,
            'sort_order' => (int) (DB::table('contents')->max('sort_order') ?? 0) + 10,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('contents', 'drive_service')) {
            $row['drive_service'] = 'BOSAI TRIAL';
        }
        DB::table('contents')->insert($row);
    }

    public function down(): void
    {
        // 人があとから使ったかもしれないので、消さない
    }
};
