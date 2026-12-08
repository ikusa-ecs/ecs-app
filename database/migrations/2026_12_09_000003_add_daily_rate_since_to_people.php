<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 日給が上がった日（2026-12-09 小沼さん「いつ日当が上がったかも出してほしい」）。
 * スタッフ評価表には日付が無かった＝最初は空。日当一覧で金額を変えると、その日が自動で入る（手で直すこともできる）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->date('daily_rate_since')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn('daily_rate_since');
        });
    }
};
