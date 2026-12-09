<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * スタッフの請求書に「欠席した」を足す（staff_invoices.absences・2026-12-09 小沼さん）。
 *
 * なぜ要るか：体調不良などで休んだのにアサインが残っていると、その日の報酬が請求書に入ってしまう。
 *   本人が「① 働いた日」で欠席を付けると、その日の報酬・手当・交通費が請求書から外れる。
 * 形＝[{"key":"YYYY-MM-DD|案件ID","reason":"体調不良"}]。アサインそのものは消さない（社員が見て外す）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('staff_invoices', 'absences')) {
            Schema::table('staff_invoices', function (Blueprint $table) {
                $table->json('absences')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('staff_invoices', 'absences')) {
            Schema::table('staff_invoices', function (Blueprint $table) {
                $table->dropColumn('absences');
            });
        }
    }
};
