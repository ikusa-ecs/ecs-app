<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * エントリーに「試し」の印（2026-12-17 小沼さん）。
 * 社員がスタッフ画面を試し見して押したエントリー＝true。エントリー一覧・候補・件数などには出さない
 * （正本＝App\Models\Application の全体の絞り込み）。今までの行はすべて false（＝本物）のまま。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('applications', 'is_trial')) {
            Schema::table('applications', function (Blueprint $table) {
                $table->boolean('is_trial')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('applications', 'is_trial')) {
            Schema::table('applications', function (Blueprint $table) {
                $table->dropColumn('is_trial');
            });
        }
    }
};
