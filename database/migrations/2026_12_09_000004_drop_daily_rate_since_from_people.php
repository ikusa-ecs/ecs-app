<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 「いつから（日給が上がった日）」をやめる（2026-12-09 小沼さん「いつからは消そう」）。
 * 000003 で足した列を消す＝使わない列を残さない。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('people', 'daily_rate_since')) {
            Schema::table('people', function (Blueprint $table) {
                $table->dropColumn('daily_rate_since');
            });
        }
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->date('daily_rate_since')->nullable();
        });
    }
};
