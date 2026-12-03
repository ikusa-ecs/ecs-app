<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 機材の「故障中／修理中」（2026-12-03 小沼さん「音響とかIKUSAカーで故障中とか修理中でグレーアウト」）。
 * repair_status … 空＝使える／故障中／修理中。空き一覧でグレーにし、押さえられないようにする。
 * ⚠ active（台帳から止める）とは別。直れば空に戻すだけ。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('gear_calendars', 'repair_status')) {
            Schema::table('gear_calendars', function (Blueprint $table) {
                $table->string('repair_status', 20)->nullable()->after('active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('gear_calendars', 'repair_status')) {
            Schema::table('gear_calendars', function (Blueprint $table) {
                $table->dropColumn('repair_status');
            });
        }
    }
};
