<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 新人スタッフの初回フォロー所感（F-014・2026-12-22 小沼さん「所感の入力から作る」）。
 * 新人スタッフが初めて入った案件で、その案件の社員（D・イベプラ）がマイページから所感を書く。
 * 1案件×1スタッフで1行（書き直したら上書き）。正本＝App\Support\FirstFollow。
 * 追加だけ（既存のテーブルには触らない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('first_follow_notes')) {
            return;
        }
        Schema::create('first_follow_notes', function (Blueprint $table) {
            $table->id();
            $table->string('project_id');
            $table->string('staff_id');
            $table->text('note');
            $table->string('written_by')->nullable();   // 書いた社員（people.id）
            $table->timestamp('shared_at')->nullable(); // 最後に共有した時刻
            $table->timestamps();
            $table->unique(['project_id', 'staff_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('first_follow_notes');
    }
};
