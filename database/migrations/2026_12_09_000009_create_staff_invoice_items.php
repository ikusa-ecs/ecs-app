<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * スタッフが自分で足す品目（2026-12-09 小沼さん）。
 * 例＝常勤も兼ねているスタッフが「常勤勤務 11/5・12（時給1,375円）」を自分で入れる。
 * 金額＝数量×単価（円未満は切り捨て）。税は「10%内税」（既定）か「非課税」。正本＝App\Support\StaffInvoicePdf::lines。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_invoice_items')) {
            Schema::create('staff_invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('staff_invoice_id')->constrained('staff_invoices')->cascadeOnDelete();
                $table->string('label', 200);
                $table->decimal('qty', 8, 2);                    // 小数可（例 7.5時間）
                $table->string('unit', 20)->default('日');       // 時間／日／回／式 など
                $table->unsignedInteger('unit_price');
                $table->string('tax_type', 10)->default('10');   // '10'＝10%内税／'free'＝非課税
                $table->string('memo', 200)->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invoice_items');
    }
};
