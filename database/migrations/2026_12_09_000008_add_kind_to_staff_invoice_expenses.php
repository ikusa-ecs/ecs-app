<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 立替に「種類」を足す（2026-12-09 小沼さん）。税区分が中身で変わるため：
 *   travel＝交通費（電車・タクシーなど）＝非課税／lunch＝昼食費＝10%内税（上限 税込770円）／other＝その他（物品など）＝10%内税。
 * 前から入っている行は「その他」あつかい（default 'other'）。種類と税区分の正本＝App\Support\StaffInvoicePdf::EXPENSE_KINDS。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('staff_invoice_expenses', 'kind')) {
            Schema::table('staff_invoice_expenses', function (Blueprint $table) {
                $table->string('kind', 20)->default('other');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('staff_invoice_expenses', 'kind')) {
            Schema::table('staff_invoice_expenses', function (Blueprint $table) {
                $table->dropColumn('kind');
            });
        }
    }
};
