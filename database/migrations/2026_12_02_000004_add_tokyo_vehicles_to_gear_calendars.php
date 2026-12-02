<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 車・音響機材の台帳に、東京のIKUSAカー4台を足す（2026-12-02 小沼さん）。正本＝App\Support\GearCalendars。
 *  ・kind＝vehicle／結ぶ名前（option_label）＝「IKUSAカー」（案件の「移動・車両」の選択肢と同じ名前）。
 *  ・同じカレンダーIDがもうあれば入れない（2回流しても増えない・設定画面で先に足していても重ならない）。
 *  ・並び（sort）は音響（10〜100）の後ろ＝110〜140。
 */
return new class extends Migration
{
    /** [表示名, カレンダーID]。東京・車両。 */
    private const TOKYO_VEHICLES = [
        ['【1号】東京IKUSAカー', 'c_188c0ojkjdssogcnkbgc56t5dbpv0@resource.calendar.google.com'],
        ['【2号】東京IKUSAカー', 'c_188aigssu25sagajktssp2d2vveoq@resource.calendar.google.com'],
        ['【3号】東京IKUSAカー', 'c_1887c4ch7gn4sisljqbs9vmbg24ak@resource.calendar.google.com'],
        ['【4号】東京IKUSAカー', 'c_188ab38kqpha8hl1ljncean9o467k@resource.calendar.google.com'],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::TOKYO_VEHICLES as $i => [$label, $cal]) {
            if (DB::table('gear_calendars')->where('calendar_id', $cal)->exists()) {
                continue;
            }
            DB::table('gear_calendars')->insert([
                'office' => '東京', 'kind' => 'vehicle', 'label' => $label, 'option_label' => 'IKUSAカー',
                'calendar_id' => $cal, 'sort' => 110 + $i * 10, 'active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('gear_calendars')->whereIn('calendar_id', array_column(self::TOKYO_VEHICLES, 1))->delete();
    }
};
