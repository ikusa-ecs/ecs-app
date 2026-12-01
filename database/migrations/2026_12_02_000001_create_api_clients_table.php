<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 外のシステムに渡す「鍵」の台帳（API第一弾・2026-12-02 小沼さん）。
 *
 * api_clients … 連携するシステム1つにつき1行（＝システムごとに鍵を分ける）。
 *   ・token_hash＝鍵を元に戻せない形（sha256）にしたもの。**鍵そのものは保存しない**
 *     （DBが見られても鍵は漏れない。鍵は発行したときに1回だけ画面に出す）。
 *   ・revoked_at＝止めた日時。入っていたら、その鍵では何も見られない。
 *   ・last_used_at＝最後に使われた時刻（使われていない鍵を見つけて止めるため）。
 * 正本＝App\Models\ApiClient・門＝App\Http\Middleware\ApiClientToken。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');                         // システムの名前（例：社内ポータル）
            $table->string('token_hash', 64)->unique();     // 鍵のsha256（鍵そのものは持たない）
            $table->string('created_by')->nullable();       // 発行した人（people.id）
            $table->timestamp('last_used_at')->nullable();  // 最後に使われた時刻
            $table->timestamp('revoked_at')->nullable();    // 止めた日時（null＝使える）
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_clients');
    }
};
