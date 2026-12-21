<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * コンテンツ → ドライブのフォルダを作るときに見る「コンテンツの表（データベースタブ）」の行（「サービス」の名前）。
 * 2026-12-21 小沼さん：名前や略称が表とずれていて79個つながらなかった → マスタの「📁 ドライブの表とのつなぎ」で1つずつ選ぶ。
 * 空＝今までどおり（名前＝サービス、または略称＝略称で合わせる）。正本＝App\Support\ProjectDriveFolder::rowFor。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contents', 'drive_service')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->string('drive_service')->nullable()->after('short_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contents', 'drive_service')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->dropColumn('drive_service');
            });
        }
    }
};
