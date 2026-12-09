<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 生年月日（people.birth_date）を足す（2026-12-09 小沼さん）。
 *
 * なぜ要るか：飛行機・宿の手配に生年月日が要る。返事が遅い方もいるので、最初から聞いておく。
 * ⚠ 個人情報なので、一覧・CSV・API・スタッフ同士が見える画面には出さない
 *   （出してよいのは本人のプロフィールと、管理者以上の編集欄だけ）。
 * ⚠ 入社年月日（hire_date）とは別の列。取り違え事故が2回あったので、入れ方の部品も分けてある
 *   （partials/birth_date_selects と partials/hire_date_selects）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('people', 'birth_date')) {
            Schema::table('people', function (Blueprint $table) {
                $table->date('birth_date')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('people', 'birth_date')) {
            Schema::table('people', function (Blueprint $table) {
                $table->dropColumn('birth_date');
            });
        }
    }
};
