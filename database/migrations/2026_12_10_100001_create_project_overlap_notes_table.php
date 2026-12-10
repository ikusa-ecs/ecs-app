<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 「コンテンツのかぶり」の調整メモ（案件ごと・2026-12-10 小沼さん）。
 *
 * 1行＝1案件。画面 /content-overlap の各案件の下で書く（都度保存）。
 *  - items_manual … かぶっている物品（人が手で書く。例：チャンバラ刀・玉入れ）
 *  - items_auto   … ⚠ 今は使わない。将来 ECS に物品リスト（在庫表）を持ったとき、
 *                   コンテンツ→物品の対応から自動で入れる値をここに置く。
 *                   手入力（items_manual）と分けておくのは、自動の入れ直しで人の書いたものを消さないため。
 *  - note         … 調整メモ（例：東北から20本借りる）
 *  - status       … 「要調整」「調整済み」（空＝未入力）
 *  - updated_by   … 最後に書いた人（people.id）
 * projects に列を足さないのは、案件の編集履歴・取込の対象にしないため（かぶり画面だけのメモ）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_overlap_notes')) {
            return;
        }
        Schema::create('project_overlap_notes', function (Blueprint $table) {
            $table->id();
            $table->string('project_id')->unique();
            $table->text('items_manual')->nullable();
            $table->text('items_auto')->nullable();   // 将来の物品リストからの自動入力用（今は空のまま）
            $table->text('note')->nullable();
            $table->string('status', 20)->nullable();
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_overlap_notes');
    }
};
