<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * レンタカーの知らせを送った記録（2026-12-18 小沼さん）。正本＝App\Support\RentacarNotice。
 * 同じ案件・同じDへ二度送らないため（保存のたびに飛ばない）。Dが替わったら新しいDへは送る。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rentacar_notice_logs')) {
            return;
        }
        Schema::create('rentacar_notice_logs', function (Blueprint $table) {
            $table->id();
            $table->string('project_id', 32)->index();
            $table->string('director_id', 32);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'director_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rentacar_notice_logs');
    }
};
