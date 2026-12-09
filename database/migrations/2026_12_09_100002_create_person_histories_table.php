<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 人（社員・スタッフ）の情報の編集履歴（先人の要件定義 #48／2026-12-09 小沼さん）。
 *
 * ねらい：名簿の情報（拠点・権限・できるポジション・NGペア・人柄メモなど）を複数人で直すので、
 *   「誰がいつ何を何に変えたか」を追えるようにする。案件の編集履歴（project_histories）と同じ形。
 *
 * 記録の入口は App\Support\PersonHistoryRecorder の1か所だけ（Person モデルの保存イベントから呼ぶ）。
 * 1行＝1項目の変更。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('person_histories')) {
            return;
        }
        Schema::create('person_histories', function (Blueprint $table) {
            $table->id();
            $table->string('target_id');                     // だれの情報か（people.id）
            $table->string('target_name')->nullable();       // 参考：そのときの氏名（消された人でも読めるように）
            $table->string('action', 20)->default('updated'); // created＝登録／updated＝変更／deleted＝削除
            $table->string('field')->nullable();             // 変えた項目（DBの列名）
            $table->string('field_label')->nullable();       // 参考：そのときの日本語名
            $table->text('old_value')->nullable();           // 変更前（人が読める形）
            $table->text('new_value')->nullable();           // 変更後（人が読める形）
            $table->string('person_id')->nullable();         // 変えた人（people.id・不明なら空）
            $table->string('person_name')->nullable();       // 参考：そのときの変えた人の氏名
            $table->string('source')->nullable();            // どの画面から変えたか（HistorySource）
            $table->timestamps();

            $table->index(['target_id', 'id']);   // 人ごとに新しい順で引く
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_histories');
    }
};
