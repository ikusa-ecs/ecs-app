<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * スタッフがECSで請求書を作る（第1歩・2026-12-09 小沼さん）。
 * いまはスタッフが外のサービス（INVOY）で手で書いている請求書を、ECSで作れるようにする。
 * 第1歩＝ECSが明細を自動で出し、スタッフは「交通費（日ごと）」と「立替（写真つき）」を入れて下書き保存する。
 * ⚠ 個人情報（住所・口座・インボイス番号）・PDF・提出の流れは**まだ決まっていない**＝ここでは作らない。
 *   あとで足す列（submitted_at など）は、そのときに別のmigrationで足す。
 *
 * staff_invoices         … 1行＝1人×1か月（status は今は 'draft' だけ）
 * staff_invoice_travels  … 交通費（1日1行・往復の金額・区間メモ）。金額が空の行も残す＝「入れない」と決めた日に前回の金額を出し直さないため
 * staff_invoice_expenses … 立替（日付・金額・メモ・写真）。写真は private ディスク（公開フォルダに置かない）
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_invoices')) {
            Schema::create('staff_invoices', function (Blueprint $table) {
                $table->id();
                $table->string('staff_id', 40);
                $table->string('ym', 7);                         // 例 2026-11
                $table->string('status', 20)->default('draft');  // 今は下書きだけ
                $table->timestamps();
                $table->unique(['staff_id', 'ym']);
                $table->index('ym');
            });
        }
        if (! Schema::hasTable('staff_invoice_travels')) {
            Schema::create('staff_invoice_travels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('staff_invoice_id')->constrained('staff_invoices')->cascadeOnDelete();
                $table->date('date');
                $table->unsignedInteger('amount')->nullable();   // 往復の金額（空＝この日は無し）
                $table->string('memo', 200)->nullable();         // 区間（例 新宿〜幕張本郷）
                $table->timestamps();
                $table->unique(['staff_invoice_id', 'date']);
            });
        }
        if (! Schema::hasTable('staff_invoice_expenses')) {
            Schema::create('staff_invoice_expenses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('staff_invoice_id')->constrained('staff_invoices')->cascadeOnDelete();
                $table->date('date');
                $table->unsignedInteger('amount');
                $table->string('memo', 200)->nullable();
                $table->string('photo_path', 300);               // local（storage/app/private）ディスク上の場所
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invoice_expenses');
        Schema::dropIfExists('staff_invoice_travels');
        Schema::dropIfExists('staff_invoices');
    }
};
