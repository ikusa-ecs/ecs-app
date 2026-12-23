<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * つないだ予定（手で作った予定）の控えを「まだ上書きしていない」（fingerprint＝null）にそろえる（2026-12-23 小沼さん）。
 *
 * これまでは、つないだだけでも「登録したときの中身の指紋」を入れていたので、題名がECSと違っていても「登録ずみ」に見えた。
 * null にすると「↻ カレンダーも直す」が出て、はじめの1回だけ確認してから上書きできる。
 * ⚠ ECSが作った1本につながっている連日のほかの日（同じ予定に linked=false の控えがある）は、手で作った予定ではないので触らない。
 * ⚠ Googleの予定には何もしない。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('project_calendar_events')) {
            return;
        }
        $made = DB::table('project_calendar_events')->where('linked', false)->where('google_event_id', '!=', '')->pluck('google_event_id')->unique()->all();
        DB::table('project_calendar_events')->where('linked', true)->where('google_event_id', '!=', '')
            ->when($made, fn ($q) => $q->whereNotIn('google_event_id', $made))
            ->update(['fingerprint' => null]);
    }

    public function down(): void
    {
        // 戻さない（指紋は次に直したときに入る）
    }
};
