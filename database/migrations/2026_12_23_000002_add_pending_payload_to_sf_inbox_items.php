<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 登録ずみの商談がSFで変わったときの「新しい中身」と「気づいた日時」（2026-12-23 小沼さん・正本 App\Support\SfChange）。
 * payload＝ECSの案件に反映ずみ（または見て「このまま」にした）中身のまま。人がOKを押すと pending_payload が payload に入る。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sf_inbox_items', function (Blueprint $table) {
            if (! Schema::hasColumn('sf_inbox_items', 'pending_payload')) {
                $table->longText('pending_payload')->nullable();
            }
            if (! Schema::hasColumn('sf_inbox_items', 'changed_at')) {
                $table->timestamp('changed_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sf_inbox_items', fn (Blueprint $table) => $table->dropColumn(['pending_payload', 'changed_at']));
    }
};
