<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use Illuminate\Support\Carbon;

/**
 * マイページの「物品担当の案件」（2026-11-30 小沼さん）。
 *
 * 自分が物品担当（projects.goods_owner_id）になっている、**今日以降**の案件を集める。
 *   ・はじめに出すのは「今日から2週間」（SOON_DAYS）。それより先は「一覧」を開くと出る。
 *     月ごとにしない理由＝月末に、翌月はじめの案件に気づけなくなるため。
 *   ・終わった案件は出さない（物品は準備したら終わりなので、振り返りは要らない）。
 *   ・キャンセルの案件は出さない。
 *   ・「要注意」＝自分がその案件のDではない（アサインはあるがD以外／そもそもアサインされていない）。
 *     現場に行かない・仕切らない案件の物品は忘れやすいので、目立たせる。
 * ⚠ ここは並べるだけ。物品担当を変えるのは案件一覧・アサイン表（保存先は projects.goods_owner_id のまま）。
 */
class MyGoodsCases
{
    /** はじめに出す範囲（今日を入れて何日先までか）。 */
    public const SOON_DAYS = 14;

    /**
     * @return array{soon: array<int, array>, later: array<int, array>}
     */
    public static function for(?Person $me, ?Carbon $today = null): array
    {
        $out = ['soon' => [], 'later' => []];
        if (! $me) {
            return $out;
        }

        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $limit = $today->copy()->addDays(self::SOON_DAYS);

        $projects = Project::with(['director:id,name'])
            ->notCancelled()
            ->where('goods_owner_id', $me->id)
            ->whereDate('start_date', '>=', $today->format('Y-m-d'))
            ->orderBy('start_date')
            ->orderBy('start_time')
            ->get();
        if ($projects->isEmpty()) {
            return $out;
        }

        // 自分のアサイン（案件ID → 役割）。キャンセルは数えない。
        $myRoles = Assignment::where('staff_id', $me->id)
            ->whereIn('project_id', $projects->pluck('id'))
            ->where('status', '!=', 'キャンセル')
            ->get()
            ->mapWithKeys(fn (Assignment $a) => [$a->project_id => $a->role ?: '現場'])
            ->all();

        $contentNames = \App\Models\Content::pluck('content_name', 'id');

        foreach ($projects as $p) {
            $role = $myRoles[$p->id] ?? null;
            $isD = ((string) $p->director_id === (string) $me->id) || $role === AssignmentRole::D;

            // 要注意の理由（Dなら空）。
            $caution = '';
            if (! $isD) {
                $caution = $role === null ? 'アサインされていない' : '自分はDではない';
            }

            $row = [
                'id' => $p->id,
                'date' => $p->start_date,
                'days_left' => (int) $today->diffInDays($p->start_date->copy()->startOfDay()),
                'name' => ProjectContentName::of($p, $contentNames) ?: (string) $p->project_name,
                'client' => (string) ($p->client ?? ''),
                'director' => $p->director->name ?? '未定',
                'my_role' => $isD ? 'D' : ($role ?? ''),
                'meet' => (string) ($p->start_time ?? ''),
                'leave' => (string) ($p->end_time ?? ''),
                'place' => (string) ($p->location ?? ''),
                'caution' => $caution,
            ];

            $out[$p->start_date->lt($limit) ? 'soon' : 'later'][] = $row;
        }

        // 要注意を上に。同じなら日付が近い順（もとの並びを保つ）。
        foreach (['soon', 'later'] as $k) {
            $out[$k] = collect($out[$k])
                ->sortBy(fn ($r) => $r['caution'] === '' ? 1 : 0, SORT_REGULAR)
                ->values()
                ->all();
        }

        return $out;
    }
}
