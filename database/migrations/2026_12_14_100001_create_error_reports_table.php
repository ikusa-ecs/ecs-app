<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 本番で起きたエラーと「🐞 おかしい」ボタンの報告をためる（2026-12-14 小沼さん）。
 * 正本＝App\Support\ErrorWatch。同じもの（signature）は1行にまとめて count を増やす。
 *
 * kind：js＝画面のプログラムが止まった／server＝サーバーのエラー（500）／
 *       rejected＝保存を断られた（入力チェックで戻された）／report＝🐞おかしいボタン
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_reports', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('signature', 64)->index();
            $table->text('message');
            $table->text('detail')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('person_id')->nullable();
            $table->string('person_name')->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_reports');
    }
};
