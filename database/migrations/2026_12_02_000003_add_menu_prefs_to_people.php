<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 左メニューの「マイメニュー」（本人が選んで並べた項目）を人ごとに覚える列（2026-12-02）。
 *
 * 【なぜブラウザ（localStorage）ではなくアカウントか】会社のPCでもスマホでも同じメニューにするため。
 *   画面の色（theme）と同じ考え方。
 * 中身＝メニューの合言葉（URL）を並べたJSON。空（null）＝いままでどおりのメニュー。
 * ⚠ 読み書きは App\Support\MyMenu を通す（知らない値の捨て方はそこが正本）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->text('menu_prefs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn('menu_prefs');
        });
    }
};
