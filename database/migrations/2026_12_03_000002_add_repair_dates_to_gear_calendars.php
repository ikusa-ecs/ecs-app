<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 機材の故障中・修理中の期間（2026-12-03 小沼さん「何日から何日みたいな感じで入れられるように」）。
 * repair_from〜repair_until（その日を含む）。空＝はじまり／おわりを決めない（ずっと）。
 * 期間の日だけ空き一覧のマスがグレーになり、その日の案件では押さえられない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gear_calendars', function (Blueprint $table) {
            if (! Schema::hasColumn('gear_calendars', 'repair_from')) {
                $table->date('repair_from')->nullable()->after('repair_status');
            }
            if (! Schema::hasColumn('gear_calendars', 'repair_until')) {
                $table->date('repair_until')->nullable()->after('repair_from');
            }
        });
    }

    public function down(): void
    {
        Schema::table('gear_calendars', function (Blueprint $table) {
            foreach (['repair_from', 'repair_until'] as $c) {
                if (Schema::hasColumn('gear_calendars', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
