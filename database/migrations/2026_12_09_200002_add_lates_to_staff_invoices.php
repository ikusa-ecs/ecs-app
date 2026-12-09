<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * スタッフの請求書に「遅刻した」を足す（staff_invoices.lates・2026-12-09 小沼さん）。
 *
 * なぜ要るか：遅刻したときは報酬から減額する（ルール＝StaffInvoiceMonth::lateDeduction）。
 *   本人が「① 働いた日」で遅刻した時間を入れると、減額が自動で計算されて品目に入る。
 * 形＝[{"key":"YYYY-MM-DD|案件ID","minutes":40,"notified":false}]。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('staff_invoices', 'lates')) {
            Schema::table('staff_invoices', function (Blueprint $table) {
                $table->json('lates')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('staff_invoices', 'lates')) {
            Schema::table('staff_invoices', function (Blueprint $table) {
                $table->dropColumn('lates');
            });
        }
    }
};
