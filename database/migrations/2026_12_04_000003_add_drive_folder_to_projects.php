<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 案件のドライブのフォルダ（2026-12-04 小沼さん・GASの「フォルダとひな形をコピー」をECSへ移した）。正本＝App\Support\ProjectDriveFolder。
 *
 * projects … 作ったフォルダのIDとURL、作った人と日時。空＝まだ作っていない。
 *   ⚠ 連日イベントは根っこ（parent_project_id ?: id）の案件にだけ入れる＝2日目以降は根っこのフォルダを見る（1つのイベントにフォルダは1つ）。
 * google_calendar_links.scopes … 本人がGoogleで「許可」した範囲（カレンダーだけ／ドライブも）。
 *   空＝ドライブを足す前に連携した人＝フォルダを作るには、連携し直してもらう。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (! Schema::hasColumn('projects', 'drive_folder_id')) {
                $table->string('drive_folder_id')->nullable();
                $table->string('drive_folder_url')->nullable();
                $table->string('drive_folder_by')->nullable();      // 作った人（people.id）
                $table->timestamp('drive_folder_at')->nullable();   // 作った日時
            }
        });
        Schema::table('google_calendar_links', function (Blueprint $table) {
            if (! Schema::hasColumn('google_calendar_links', 'scopes')) {
                $table->text('scopes')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['drive_folder_id', 'drive_folder_url', 'drive_folder_by', 'drive_folder_at']);
        });
        Schema::table('google_calendar_links', function (Blueprint $table) {
            $table->dropColumn('scopes');
        });
    }
};
