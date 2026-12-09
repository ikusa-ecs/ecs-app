<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 手当の種類と金額を画面から変えられるようにする（2026-12-09 小沼さん「⚙ 手当の種類と金額」タブ）。
 *
 * allowance_kind_amounts＝金額の履歴。「この日から この金額」。その日より前の手当は前の金額のまま
 *   （何も無い種類は、コードの規定の金額＝StaffAllowances::KINDS）。同じ種類・同じ日は1行（入れ直すと上書き）。
 * allowance_kind_settings＝種類ごとの設定。
 *   ・もとからある種類＝説明（hint）を書き換えたときだけ行ができる（名前は変えられない・消せない）。
 *   ・足した種類（is_custom）＝名前・金額（null＝毎回金額を入れる）・説明・止めたか（active）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allowance_kind_amounts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 60)->index();
            $table->unsignedInteger('amount');
            $table->date('effective_from');
            $table->string('created_by')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'effective_from']);
        });

        Schema::create('allowance_kind_settings', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 60)->unique();
            $table->boolean('is_custom')->default(false);
            $table->unsignedInteger('amount')->nullable();
            $table->text('hint')->nullable();
            $table->boolean('active')->default(true);
            $table->integer('sort')->default(0);
            $table->string('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allowance_kind_settings');
        Schema::dropIfExists('allowance_kind_amounts');
    }
};
