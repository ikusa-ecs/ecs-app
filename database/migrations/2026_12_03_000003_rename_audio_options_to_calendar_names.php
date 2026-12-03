<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 音響機材の選択肢の名前を、Googleの車・機材カレンダーの表記にそろえる（2026-12-03 小沼さん）。
 *   SANWA → サンワ ／ クラシックプロ大・中・小 → CLASSIC PRO大・中・小 ／ CUBE・TOA はそのまま。
 *   台帳の「東京YAMAHA」の結ぶ名前（option_label・今は空）を YAMAHA にし、選択肢にも YAMAHA を足す。
 *
 * 書き換えるもの：
 *   1. gear_calendars.option_label
 *   2. settings の office_options.<拠点>.audio_equipment（1行1項目のテキスト）。YAMAHA の機材がある拠点の一覧には YAMAHA を足す。
 *   3. projects.audio_equipment（「SANWA+会場音響」のように + でつながる。1つずつ丸ごと一致したときだけ置き換える＝部分一致で別の言葉を壊さない）
 * ⚠ 案件の編集履歴には残さない（人が直したのではないため）。DB::table で直接書く＝保存のフック（履歴・カレンダー直しの印）を通らない。
 * ⚠ これからの取込で旧い名前が来たときの置き換えは App\Support\OfficeOptions::RENAMED（ここは1回きりの書き換え）。
 */
return new class extends Migration
{
    /** 旧 => 新（OfficeOptions::RENAMED と同じ。マイグレーションはあとでアプリが変わっても同じ動きをするよう、ここに写しを持つ）。 */
    private const MAP = [
        'SANWA' => 'サンワ',
        'クラシックプロ大' => 'CLASSIC PRO大',
        'クラシックプロ中' => 'CLASSIC PRO中',
        'クラシックプロ小' => 'CLASSIC PRO小',
    ];

    private const YAMAHA = 'YAMAHA';

    public function up(): void
    {
        $this->run(self::MAP, true);
    }

    public function down(): void
    {
        $this->run(array_flip(self::MAP), false);
    }

    private function run(array $map, bool $up): void
    {
        // 1. 台帳
        if (Schema::hasTable('gear_calendars')) {
            foreach ($map as $old => $new) {
                DB::table('gear_calendars')->where('option_label', $old)->update(['option_label' => $new]);
            }
            if ($up) {
                DB::table('gear_calendars')->where('kind', 'audio')->where('label', 'like', '%YAMAHA%')
                    ->where(fn ($q) => $q->whereNull('option_label')->orWhere('option_label', ''))
                    ->update(['option_label' => self::YAMAHA]);
            } else {
                DB::table('gear_calendars')->where('kind', 'audio')->where('label', 'like', '%YAMAHA%')
                    ->where('option_label', self::YAMAHA)->update(['option_label' => null]);
            }
        }

        // 2. 拠点ごとの選択肢（マスタで直した拠点だけ行がある）
        if (Schema::hasTable('settings')) {
            $yamahaOffices = Schema::hasTable('gear_calendars')
                ? DB::table('gear_calendars')->where('kind', 'audio')->where('label', 'like', '%YAMAHA%')->pluck('office')->map(fn ($v) => (string) $v)->all()
                : [];
            foreach (DB::table('settings')->where('key', 'like', 'office_options.%.audio_equipment')->get() as $row) {
                $text = (string) $row->value;
                if (trim($text) === '') {
                    continue;   // 空＝既定（OfficeOptions::DEFAULTS）を使う拠点。既定はコードで直した
                }
                $lines = array_map(fn ($l) => array_key_exists(trim($l), $map) ? $map[trim($l)] : $l, preg_split('/\R/u', $text) ?: []);
                $office = substr($row->key, strlen('office_options.'), -strlen('.audio_equipment'));
                $trimmed = array_map('trim', $lines);
                if ($up && in_array($office, $yamahaOffices, true) && ! in_array(self::YAMAHA, $trimmed, true)) {
                    // TOA の次（無ければ「不要」の前・それも無ければ最後）に足す
                    $at = array_search('TOA', $trimmed, true);
                    $at = $at !== false ? $at + 1 : (($n = array_search('不要', $trimmed, true)) !== false ? $n : count($lines));
                    array_splice($lines, $at, 0, [self::YAMAHA]);
                }
                if (! $up) {
                    $lines = array_values(array_filter($lines, fn ($l) => trim($l) !== self::YAMAHA));
                }
                $new = implode("\n", $lines);
                if ($new !== $text) {
                    DB::table('settings')->where('key', $row->key)->update(['value' => $new]);
                }
            }
        }

        // 3. 案件の音響機材（1つずつ丸ごと一致したものだけ）
        if (Schema::hasTable('projects')) {
            $q = DB::table('projects')->select(['id', 'audio_equipment'])->where(function ($w) use ($map) {
                foreach (array_keys($map) as $old) {
                    $w->orWhere('audio_equipment', 'like', '%'.$old.'%');
                }
            });
            foreach ($q->get() as $row) {
                $was = (string) $row->audio_equipment;
                $now = implode('+', array_map(fn ($t) => array_key_exists(trim($t), $map) ? $map[trim($t)] : $t, explode('+', $was)));
                if ($now !== $was) {
                    DB::table('projects')->where('id', $row->id)->update(['audio_equipment' => $now]);
                }
            }
        }
    }
};
