<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 案件のフォルダを「表のどの行（サービス）で作ったか」を覚える（2026-12-22 小沼さん「コンテンツが決まったらフォルダの名前が変わって、そのコンテンツのフォルダに入ってほしい」）。
 * コンテンツを変えたあと、今のコンテンツの行とちがえば、フォルダを移す・名前を変える（正本＝App\Support\ProjectDriveFolder::relocate）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('projects', 'drive_folder_service')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->string('drive_folder_service')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('projects', 'drive_folder_service')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropColumn('drive_folder_service');
            });
        }
    }
};
