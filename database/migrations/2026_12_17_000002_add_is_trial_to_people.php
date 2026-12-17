<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🧪お試しスタッフの印（people.is_trial・2026-12-17 小沼さん）。正本＝App\Support\TrialStaff。
 *
 * あわせて、同じ日に入れた「社員のエントリーに試しの印（applications.is_trial）」のやり方は取りやめた
 * （確定・カレンダー・請求書まで試せないため）。その印で保存された社員の試しのエントリーはここで消す
 * （印を外すと、社員の本物のエントリーとしてエントリー一覧に出てしまうため）。列そのものは残す（使わない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('people', 'is_trial')) {
            Schema::table('people', function (Blueprint $table) {
                $table->boolean('is_trial')->default(false);
            });
        }
        if (Schema::hasColumn('applications', 'is_trial')) {
            DB::table('applications')->where('is_trial', true)->delete();
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('people', 'is_trial')) {
            Schema::table('people', function (Blueprint $table) {
                $table->dropColumn('is_trial');
            });
        }
    }
};
