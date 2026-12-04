<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 収支の売上に「SFの金額から仮に入れた」印を付ける（2026-12-04 小沼さん）。
 * revenue_source＝'sf' のとき、売上は Salesforce の商談金額（税込）から税抜きで仮に入れたもの。
 *   人が収支入力画面で保存したら null に戻す（＝人が確かめた）。
 * revenue_sf_amount＝そのときの SF の金額（税込）。画面の注意書きに出す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_finances', function (Blueprint $table) {
            $table->string('revenue_source')->nullable()->after('revenue');       // 'sf'＝SFから仮に入れた売上（null＝人が入れた）
            $table->integer('revenue_sf_amount')->nullable()->after('revenue_source'); // SFの金額（税込）
        });
    }

    public function down(): void
    {
        Schema::table('project_finances', function (Blueprint $table) {
            $table->dropColumn(['revenue_source', 'revenue_sf_amount']);
        });
    }
};
