<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 「社員ではない」印（2026-12-04 小沼さん）。
 * 社員側のID・パスワードを持っているが、実は社員ではない人（業務委託など）に付ける。
 * ⚠ 効くのは集計ダッシュボードだけ（社員別の表・部署の人数と平均から外し、スタッフ側に数える）。
 *   ログイン・権限・名簿・D決めの候補などは変えない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->boolean('not_employee')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn('not_employee');
        });
    }
};
