<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D決めの「この月のDをカレンダーに招待」（2026-12-01 小沼さん）。
 * invited_emails＝ECSがその予定にゲストとして足したメールアドレス（JSONの配列）。
 *   ・2回目に押しても重ねない／Dが替わったら「ECSが前に招待した人だけ」外す（手で足したゲストには触らない）ために覚える。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_calendar_events') && ! Schema::hasColumn('project_calendar_events', 'invited_emails')) {
            Schema::table('project_calendar_events', function (Blueprint $table) {
                $table->text('invited_emails')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_calendar_events', 'invited_emails')) {
            Schema::table('project_calendar_events', function (Blueprint $table) {
                $table->dropColumn('invited_emails');
            });
        }
    }
};
