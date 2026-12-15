<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 人ごとの「その月のアサイン明細」を作る（正本・2026-10-13）。
 * 使う画面＝請求書チェック・手当管理表（スタッフ）／社員別アサイン一覧（社員）。
 * ⚠ 画面ごとに明細を作り直さない（項目を足したら両方に出るように）。
 */
final class PersonMonthCases
{
    private const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    /**
     * その月のアサイン（キャンセル以外）を人ごとに。
     *
     * @param  list<string>  $personIds
     * @return array{byPerson: array<string, list<array<string, mixed>>>, projects: Collection}
     */
    public static function build(array $personIds, Carbon $month, array $extraProjectIds = []): array
    {
        $rows = Assignment::whereIn('staff_id', $personIds)
            ->whereDate('date', '>=', $month->format('Y-m-d'))
            ->whereDate('date', '<=', $month->copy()->endOfMonth()->format('Y-m-d'))
            ->where('status', '!=', 'キャンセル')
            ->orderBy('date')->get(['project_id', 'staff_id', 'role', 'status', 'date']);

        $projects = Project::whereIn('id', $rows->pluck('project_id')->merge($extraProjectIds)->filter()->unique())->get()->keyBy('id');
        $contentNames = Content::pluck('content_name', 'id');

        $byPerson = [];
        foreach ($rows as $a) {
            $pr = $projects->get($a->project_id);
            $d = Carbon::parse($a->date);
            $byPerson[$a->staff_id][] = [
                'ymd' => $d->format('Y-m-d'),
                'roleCode' => (string) $a->role,
                'lodging' => $pr ? (string) ($pr->lodging ?? '') : '',
                'date' => $d->format('n/j').'('.self::WEEKDAYS[$d->dayOfWeek].')',
                'projectId' => $a->project_id,
                'name' => $pr ? ProjectContentName::of($pr, $contentNames, (string) $pr->project_name) : $a->project_id,
                'client' => $pr ? (string) ($pr->client ?? '') : '',
                'dayType' => $pr ? (string) ($pr->date_type ?? '本番') : '',
                'role' => AssignmentRole::label((string) $a->role),
                // 実施形態・集合／解散・会場住所（2026-10-13 baba「住所と集合解散・リアル/リアルロング/オンラインも」）。
                'format' => $pr ? trim((string) ($pr->format ?? '')) : '',
                'meet' => $pr ? trim((string) ($pr->start_time ?? '')) : '',
                'leave' => $pr ? trim((string) ($pr->end_time ?? '')) : '',
                'place' => $pr ? trim((string) preg_replace('/\s+/u', ' ', (string) ($pr->location ?? ''))) : '',
                // 集合形式（交通費を会場ごとに覚えるときに使う・2026-12-15 正本 TravelByVenue）。
                'assembly' => $pr ? trim((string) ($pr->assembly_type ?? '')) : '',
                'status' => (string) $a->status,
                // 同じ日・同じ会場・同じお客様の合言葉（かけもちは件数1件・2026-11-20 小沼さん決定）。無ければ null。
                'sameKey' => $pr ? SameVenueKey::of($d->format('Y-m-d'), $pr->client, $pr->location) : null,
                // 中止になった案件も消さずに印を付けて出す（キャンセル料の請求が来ることがあるため）。
                'cancelled' => $pr ? (bool) $pr->is_cancelled : false,
                // 規模（大型手当を自動で数える・2026-12-09 小沼さん）。分からなければ ''。
                // ⚠ 案件に書いた「規模」だけで決める（12/9 小沼さん「案件規模で決めてほしい」。参加人数は見ない＝
                //   規模は小型なのに参加人数600名で大型手当が付いたため）。規模が空なら大型手当は付かない。
                'scale' => $pr && in_array((string) $pr->scale, \App\Support\RoleRequirementCsv::SCALES, true) ? (string) $pr->scale : '',
            ];
        }

        return ['byPerson' => $byPerson, 'projects' => $projects, 'contentNames' => $contentNames];
    }
}
