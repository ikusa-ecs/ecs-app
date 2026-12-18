<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 東京の機材の台帳を元に戻す（2026-12-18 小沼さん「東京のを開いているのに台帳にありませんになってる」）。
 *
 * 何が起きたか：設定画面の台帳で、大阪の方が「足す行」が1つしかないため、
 * 東京の14行（音響10台＋IKUSAカー4台）を上から書き換えて大阪の機材・移動手段（レンタカー・電車など）にしていた。
 * カレンダーIDは東京のままなので、大阪の名前で東京の機材の予定が出ていた。
 *
 * やること：カレンダーIDで14行を探し、拠点が東京でない行だけ、はじめに入れた東京の名前・種類・並びに戻す。
 *  ・東京のまま（だれかが手で直した）行は触らない。
 *  ・大阪の方が新しく足した行（東京のカレンダーでない行）は触らない。
 *  ・故障中・修理中の印は消す（大阪の書き換えのときのものかもしれないため。東京は使っていなかった）。
 */
return new class extends Migration
{
    /** [カレンダーID, 種類, 表示名, 結ぶ名前, 並び] */
    private const TOKYO = [
        ['c_1881hfnk30a0ugt2ie765b7rfrarc@resource.calendar.google.com', 'audio', '【1号】東京サンワ', 'SANWA', 10],
        ['c_188b69qjfs89eikunk5hll4pa7gr8@resource.calendar.google.com', 'audio', '【2号】東京サンワ', 'SANWA', 20],
        ['c_1888vi5qr9ptgg1rgsjjove75cm90@resource.calendar.google.com', 'audio', '【3号】東京サンワ', 'SANWA', 30],
        ['c_1889vr5j2m06ujp0ica21kvesel72@resource.calendar.google.com', 'audio', '東京CLASSIC PRO大', 'クラシックプロ大', 40],
        ['c_188b8kfn42i6cjhgh57efoegmpic8@resource.calendar.google.com', 'audio', '【1号】東京CLASSIC PRO中', 'クラシックプロ中', 50],
        ['c_188f20v9qao64j02lqcv0f56iv5l8@resource.calendar.google.com', 'audio', '【2号】東京CLASSIC PRO中', 'クラシックプロ中', 60],
        ['c_1883vhek2goo8gpmgki5l6u8bfs9g@resource.calendar.google.com', 'audio', '東京CLASSIC PRO小', 'クラシックプロ小', 70],
        ['c_1888alo70o35mi1amavhm3sqrruue@resource.calendar.google.com', 'audio', '東京CUBE', 'CUBE', 80],
        ['c_188cv2eu0kr94g0bnnup11h2up4te@resource.calendar.google.com', 'audio', '東京TOA②', 'TOA', 90],
        ['c_188d5f5o3jmf8imuidejvilu6jrfk@resource.calendar.google.com', 'audio', '東京YAMAHA', null, 100],
        ['c_188c0ojkjdssogcnkbgc56t5dbpv0@resource.calendar.google.com', 'vehicle', '【1号】東京IKUSAカー', 'IKUSAカー', 110],
        ['c_188aigssu25sagajktssp2d2vveoq@resource.calendar.google.com', 'vehicle', '【2号】東京IKUSAカー', 'IKUSAカー', 120],
        ['c_1887c4ch7gn4sisljqbs9vmbg24ak@resource.calendar.google.com', 'vehicle', '【3号】東京IKUSAカー', 'IKUSAカー', 130],
        ['c_188ab38kqpha8hl1ljncean9o467k@resource.calendar.google.com', 'vehicle', '【4号】東京IKUSAカー', 'IKUSAカー', 140],
    ];

    public function up(): void
    {
        $now = now();
        $hasRepair = \Illuminate\Support\Facades\Schema::hasColumn('gear_calendars', 'repair_status');
        foreach (self::TOKYO as [$cal, $kind, $label, $opt, $sort]) {
            $values = [
                'office' => '東京', 'kind' => $kind, 'label' => $label, 'option_label' => $opt,
                'sort' => $sort, 'active' => true, 'updated_at' => $now,
            ];
            if ($hasRepair) {
                $values += ['repair_status' => null, 'repair_from' => null, 'repair_until' => null];
            }
            DB::table('gear_calendars')
                ->where('calendar_id', $cal)
                ->where('office', '!=', '東京')
                ->update($values);
        }
    }

    public function down(): void
    {
        // 戻さない（大阪の書き換えに戻す意味はない）
    }
};
