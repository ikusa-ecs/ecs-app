<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 案件を拠点のイベントカレンダーに登録する（2026-12-01 小沼さん・FB No.33）。
 *
 * project_calendar_events … ECSが拠点のイベントカレンダーに入れた（またはつないだ）予定の控え。
 *   ・1案件につき kind ごとに1行（main＝ふつうの案件／arena_allday・arena_timed・office_copy＝ARENA案件）。
 *   ・同じ案件を2回作らないため・「↻ カレンダーも直す」で上書きするために、Google側の予定IDを覚える。
 *   ・fingerprint＝登録したときの中身の指紋。案件が変わったかどうか（直す必要があるか）を見分ける。
 *   ・linked＝手で作ってあった予定に「つないだ」もの（作ったときは中身を上書きしていない）。
 *
 * あわせて、登録先カレンダーの初期値を settings に入れる（設定画面で拠点ごとに変えられる）。
 * ⚠ カレンダーIDをコードに直書きしないため、初期値はここで1回だけ入れる。すでに値があれば触らない。
 */
return new class extends Migration
{
    /** settings のキー => 初期値。キーの作り方の正本は App\Support\EventCalendars。 */
    private const DEFAULTS = [
        'event_calendar:東京' => 'ikusa@ikusa.co.jp',   // 【東京】イベント
        'event_calendar:名古屋' => 'c_e549b1c72c20cc68751c360d8007ffd170804d63eeb4aa651120d4a76e825556@group.calendar.google.com',   // 【名古屋】イベント
        'event_calendar_arena' => 'c_c9c2622be9a10a4bd8088b8e8a78e3928a48961b2f7776db8a97b74235ad1aae@group.calendar.google.com',   // 【新】ARENAイベント
    ];

    public function up(): void
    {
        if (! Schema::hasTable('project_calendar_events')) {
            Schema::create('project_calendar_events', function (Blueprint $table) {
                $table->id();
                $table->string('project_id')->index();
                $table->string('kind', 20);              // main / arena_allday / arena_timed / office_copy
                $table->string('calendar_id');           // 入れた先のカレンダーID
                $table->string('google_event_id');       // Google側の予定ID
                $table->boolean('linked')->default(false);   // 手で作ってあった予定につないだ
                $table->string('title')->nullable();     // 登録したときの題名（画面の確かめ用）
                $table->string('fingerprint', 64)->nullable();   // 登録したときの中身の指紋
                $table->string('registered_by')->nullable();     // 押した人（people.id）
                $table->timestamp('registered_at')->nullable();
                $table->timestamps();
                $table->unique(['project_id', 'kind']);
            });
        }

        if (Schema::hasTable('settings')) {
            $now = now();
            foreach (self::DEFAULTS as $key => $value) {
                if (! DB::table('settings')->where('key', $key)->exists()) {
                    DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_calendar_events');
        // ⚠ settings の初期値は消さない（設定画面で直した値かもしれないため）。
    }
};
