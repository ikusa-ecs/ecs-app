<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// レシートの写真を、格納のときにPDFと同じドライブのフォルダへ入れる（2026-12-15 小沼さん）。
// ドライブに入ったのを確かめたら、サーバーの写真は消す（photo_path を '' にする）。どこに入れたかをここに覚える。
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_invoice_expenses', function (Blueprint $table) {
            $table->string('drive_file_id', 100)->nullable()->after('photo_path');
            $table->string('drive_file_url', 300)->nullable()->after('drive_file_id');
        });
    }

    public function down(): void
    {
        Schema::table('staff_invoice_expenses', function (Blueprint $table) {
            $table->dropColumn(['drive_file_id', 'drive_file_url']);
        });
    }
};
