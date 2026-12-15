<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Project;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceTravel;

/**
 * 交通費を「会場ごと」に覚える（2026-12-15 小沼さん）。
 * 前に同じ会場（案件の会場住所）の日に入れた交通費があれば、その金額をあらかじめ入れる。
 * ⚠ 初めて行く会場の日は入れない＝空のまま（小沼さん「初めて行く会場の日は入力しないでほしい」）。
 *   以前の「前回の金額を全部の日に入れる」はやめた。
 * ⚠ 1日に会場が2つ以上ある日（かけもち）は、どちらの金額か決められないので入れない・覚えない。
 * ⚠ 会場は「会場住所」の文字で見分ける。空白・全角半角はそろえるが、書き方が違えば別の会場あつかい（そのときは空になるだけ）。
 * ⚠ 集合形式も見る（2026-12-15 小沼さん「現地集合だったりOne-Ikebukuro集合だったりして変わる」）：
 *   - 事務所に集合する日（One-Ikebukuro・大住・広宣など＝ONSITE 以外）は、会場に関係なく「その事務所に集合した日」の金額。
 *   - 現地へ行く日（ONSITE・空欄）は「会場＋集合形式」で覚える＝同じ会場でも現地集合と事務所集合の金額は混ぜない。
 */
class TravelByVenue
{
    /** 会場（その場所）へ直接行く集合形式。これ以外は「事務所などに集合」＝会場に関係なく同じ交通費。 */
    public const ONSITE = ['会場現地', '事務所+会場現地', '駅', '空港', 'その他（備考に記載）'];

    /** 文字のそろえ方（空白を取り、全角英数字・カナをそろえる）。 */
    private static function norm(?string $s): string
    {
        return (string) preg_replace('/[\s\x{3000}]+/u', '', mb_convert_kana((string) $s, 'asKV'));
    }

    /** 1案件の「交通費の合言葉」。事務所集合＝「集合:形式」／現地＝「会場|形式」。会場が空の現地集合は null（決められない）。 */
    public static function key(?string $place, ?string $assembly = ''): ?string
    {
        $a = trim((string) $assembly);
        if ($a !== '' && ! in_array($a, self::ONSITE, true)) {
            return '集合:'.self::norm($a);
        }
        $p = self::norm($place);

        return $p === '' ? null : $p.'|'.self::norm($a);
    }

    /**
     * その日の会場（1つに決まるときだけ）。
     *
     * @param  list<array{place?: string, assembly?: string}>  $cases  その日の案件（PersonMonthCases の形）
     */
    public static function dayKey(array $cases): ?string
    {
        $keys = array_values(array_unique(array_filter(array_map(fn ($c) => self::key($c['place'] ?? '', $c['assembly'] ?? ''), $cases))));

        return count($keys) === 1 ? $keys[0] : null;
    }

    /**
     * この人が前に入れた交通費を、会場ごとにまとめる（同じ会場が何回もあれば、いちばん新しい日）。
     *
     * @return array<string, array{amount: int, memo: string}>
     */
    public static function memory(string $staffId): array
    {
        $travels = StaffInvoiceTravel::query()
            ->whereIn('staff_invoice_id', StaffInvoice::where('staff_id', $staffId)->select('id'))
            ->whereNotNull('amount')
            ->orderBy('date')->orderBy('id')
            ->get(['date', 'amount', 'memo']);
        if ($travels->isEmpty()) {
            return [];
        }

        // その日にどの会場へ行ったか（キャンセルは除く）。
        $dates = $travels->map(fn ($t) => $t->date->format('Y-m-d'))->unique()->values()->all();
        $asg = Assignment::where('staff_id', $staffId)->where('status', '!=', 'キャンセル')
            ->where(function ($q) use ($dates) {
                foreach ($dates as $d) {
                    $q->orWhereDate('date', $d);
                }
            })
            ->get(['project_id', 'date']);
        $projects = Project::whereIn('id', $asg->pluck('project_id')->unique())->get(['id', 'location', 'assembly_type'])->keyBy('id');
        $byDate = [];
        foreach ($asg as $a) {
            $pr = $projects->get($a->project_id);
            $byDate[substr((string) $a->date, 0, 10)][] = ['place' => (string) ($pr->location ?? ''), 'assembly' => (string) ($pr->assembly_type ?? '')];
        }

        $memory = [];
        foreach ($travels as $t) {       // 古い順＝あとの日で上書き＝いちばん新しい日が残る
            $k = self::dayKey($byDate[$t->date->format('Y-m-d')] ?? []);
            if ($k !== null) {
                $memory[$k] = ['amount' => (int) $t->amount, 'memo' => (string) ($t->memo ?? '')];
            }
        }

        return $memory;
    }
}
