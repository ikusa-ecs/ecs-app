<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 人ごとの日給（2026-12-09 小沼さん）。
 * 請求書チェックの「🧾 請求書の目安」で、標準（リアル 9,000円・オンライン 6,000円）と違う人の日給を入れておく。
 * 空（null）＝標準のまま。使うところ＝App\Support\StaffInvoiceDraft（1日2・3案件の×1.5・×2、4時間以上のリハ＝1日分にも効く）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->unsignedInteger('daily_rate_real')->nullable();
            $table->unsignedInteger('daily_rate_online')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['daily_rate_real', 'daily_rate_online']);
        });
    }
};
