<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 「LINE作成」＝LINEグループの箱を作った印（2026-12-15）。
// ⚠ 前からある prep_line_created は、アサイン表の✅（＝招待した）を取り込んでいたので、
//   画面の名前を「LINE招待」に変えた。中身はそのまま＝新しく足すのは箱のほうだけ。
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('prep_line_box')->default(false)->after('prep_line_sent');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('prep_line_box');
        });
    }
};
