<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 車・音響機材の台帳（2026-12-02 小沼さん）。正本＝App\Support\GearCalendars。
 *
 * gear_calendars … 拠点ごとの機材と、その機材のGoogleリソースカレンダー（会議室と同じ仕組み）のID。
 *   ・予約の「正」はGoogleカレンダー。ECSは予約の表を持たない（ここは「どの機材がどのカレンダーか」の台帳だけ）。
 *   ・kind＝audio（音響）／vehicle（車両・あとで足す）。
 *   ・option_label＝案件の選択肢（projects.audio_equipment の「+」で区切った1つ）と結ぶ名前。空＝候補に出さない（空き一覧には出す）。
 *   ・active＝false で止める（消さない）。
 *
 * 初期値（東京の音響10台）はここで1回だけ入れる（本番でも migrate で入るように）。⚠ 表に1行でもあれば触らない。
 */
return new class extends Migration
{
    /** [表示名, 結ぶ名前, カレンダーID]。東京・音響。 */
    private const TOKYO_AUDIO = [
        ['【1号】東京サンワ', 'SANWA', 'c_1881hfnk30a0ugt2ie765b7rfrarc@resource.calendar.google.com'],
        ['【2号】東京サンワ', 'SANWA', 'c_188b69qjfs89eikunk5hll4pa7gr8@resource.calendar.google.com'],
        ['【3号】東京サンワ', 'SANWA', 'c_1888vi5qr9ptgg1rgsjjove75cm90@resource.calendar.google.com'],
        ['東京CLASSIC PRO大', 'クラシックプロ大', 'c_1889vr5j2m06ujp0ica21kvesel72@resource.calendar.google.com'],
        ['【1号】東京CLASSIC PRO中', 'クラシックプロ中', 'c_188b8kfn42i6cjhgh57efoegmpic8@resource.calendar.google.com'],
        ['【2号】東京CLASSIC PRO中', 'クラシックプロ中', 'c_188f20v9qao64j02lqcv0f56iv5l8@resource.calendar.google.com'],
        ['東京CLASSIC PRO小', 'クラシックプロ小', 'c_1883vhek2goo8gpmgki5l6u8bfs9g@resource.calendar.google.com'],
        ['東京CUBE', 'CUBE', 'c_1888alo70o35mi1amavhm3sqrruue@resource.calendar.google.com'],
        ['東京TOA②', 'TOA', 'c_188cv2eu0kr94g0bnnup11h2up4te@resource.calendar.google.com'],
        ['東京YAMAHA', '', 'c_188d5f5o3jmf8imuidejvilu6jrfk@resource.calendar.google.com'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('gear_calendars')) {
            Schema::create('gear_calendars', function (Blueprint $table) {
                $table->id();
                $table->string('office', 50);                    // 拠点（東京など）
                $table->string('kind', 20)->default('audio');    // audio／vehicle
                $table->string('label');                         // 表示名（【1号】東京サンワ）
                $table->string('option_label')->nullable();      // 案件の選択肢と結ぶ名前（SANWA）。空＝候補に出さない
                $table->string('calendar_id');                   // リソースカレンダーのID
                $table->integer('sort')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->index(['office', 'kind']);
            });
        }

        if (DB::table('gear_calendars')->count() === 0) {
            $now = now();
            foreach (self::TOKYO_AUDIO as $i => [$label, $opt, $cal]) {
                DB::table('gear_calendars')->insert([
                    'office' => '東京', 'kind' => 'audio', 'label' => $label, 'option_label' => $opt === '' ? null : $opt,
                    'calendar_id' => $cal, 'sort' => ($i + 1) * 10, 'active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gear_calendars');
    }
};
