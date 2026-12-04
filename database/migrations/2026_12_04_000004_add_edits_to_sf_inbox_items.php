<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SFの受信箱の商談に「直した内容」をとっておく列（2026-12-04 小沼さん）。
 *
 * 受信箱の「✏ 編集」で案件の編集画面を開いて保存すると、案件は作らずに直した内容だけここに入れる。
 * そのあと「案件として登録」を押すと、ここの内容で案件ができる（正本＝App\Support\SfInboxDraft・SfInboxRegister）。
 * 空（null）＝直しなし＝今までどおりSFの値で登録する。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sf_inbox_items', function (Blueprint $table) {
            $table->longText('edits')->nullable()->after('payload');
        });
    }

    public function down(): void
    {
        Schema::table('sf_inbox_items', function (Blueprint $table) {
            $table->dropColumn('edits');
        });
    }
};
