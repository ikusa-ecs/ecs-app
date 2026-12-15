<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SFで失注になって案件をキャンセルにした記録（2026-12-14 小沼さん）。
 * 担当営業のマイページに「失注のためキャンセルにしました」と出し、「確認した」で消す。正本 App\Support\SfLostCancel。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sf_inbox_items', function (Blueprint $table) {
            if (! Schema::hasColumn('sf_inbox_items', 'lost_at')) {
                $table->timestamp('lost_at')->nullable();        // 失注でキャンセルにした日時
                $table->text('lost_note')->nullable();           // そのとき何をしたか（マイページに出す文）
                $table->timestamp('lost_seen_at')->nullable();   // 担当営業が「確認した」を押した日時
            }
        });
    }

    public function down(): void
    {
        Schema::table('sf_inbox_items', function (Blueprint $table) {
            $table->dropColumn(['lost_at', 'lost_note', 'lost_seen_at']);
        });
    }
};
