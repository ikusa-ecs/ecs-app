<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 「前泊の集合時間」の列を広げる（2026-12-18・本番エラー #e7 長田さん）。
 *
 * 【なぜ】最初は20文字までにしていたが、画面の例が「前日 東京駅 17:30」のように
 * 場所まで書く形なので、少し長く書くと MySQL が「長すぎる」(1406) で保存を止め、
 * 案件登録が 500 になった。自由に書く欄なので 255 文字まで入るようにする。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('stay_pre_meet_time', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        // 戻すと長い文字が入った行で失敗するので、広げたままにする。
    }
};
