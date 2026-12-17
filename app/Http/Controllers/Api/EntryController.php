<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Support\OfficeScope;
use App\Support\PersonLookup;
use App\Support\StaffOfficeReach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 拠点ごとの「エントリーした人の名前」を外のシステムに渡す（読むだけ・2026-12-17 小沼さん）。
 * 使う人＝大阪アサイン表のGAS。初代ECSが表の「エントリー枠」に名前を書いていたのを、初代の引退後に引き継ぐため。
 *
 * ⚠ 出すのは 案件ID・開催日・エントリーした人の名前（＋同じ人と見なす書き方 keys）だけ（コメント・連絡先・アサインの中身は出さない）。
 * ⚠ 出す人はエントリー一覧のCSV（AssignBoardController::entriesCsv）と同じ決まり：
 *   見ている拠点のスタッフ（＋その拠点の案件に届く拠点のスタッフ）。すでにその案件に入っている人は他拠点でも出す。
 */
class EntryController extends Controller
{
    /** どこまで先の案件を出すか（日）。 */
    private const DAYS_AHEAD = 180;

    /** GET /api/v1/entries?office=大阪 … 今日から先の案件のエントリー */
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'office' => ['required', 'string', 'max:20'],
        ]);
        $office = trim($v['office']);

        $projects = OfficeScope::applyToProjects(Project::query(), $office)
            ->notCancelled()
            ->whereBetween('start_date', [today()->toDateString(), today()->addDays(self::DAYS_AHEAD)->toDateString()])
            ->orderBy('start_date')->orderBy('id')
            ->get()
            ->keyBy('id');
        $ids = $projects->keys()->all();

        // 🧪お試しスタッフ（S-TRIAL）は外へ出さない＝大阪の表に書かれない（2026-12-17 小沼さん）。
        $apps = $ids ? Application::real()->whereIn('project_id', $ids)->orderBy('created_at')
            ->get(['project_id', 'staff_id']) : collect();
        $assigned = $ids ? Assignment::whereIn('project_id', $ids)->where('status', '!=', 'キャンセル')
            ->get(['project_id', 'staff_id'])
            ->groupBy('project_id')->map(fn ($rows) => $rows->pluck('staff_id')->flip()) : collect();
        $people = Person::whereIn('id', $apps->pluck('staff_id')->unique()->all())
            ->get(['id', 'name', 'office', 'role'])->keyBy('id');

        $byProject = [];
        foreach ($apps as $a) {
            $p = $projects->get($a->project_id);
            $person = $people->get($a->staff_id);
            if (! $p || ! $person || trim((string) $person->name) === '') {
                continue;
            }
            $inIt = isset($assigned->get($a->project_id)[$a->staff_id]);
            if (! $inIt && ! StaffOfficeReach::applicantShown($person, $office, $p)) {
                continue;   // エントリー一覧と同じ＝他拠点のスタッフの応募は出さない（入っている人は出す）
            }
            $byProject[$p->id] ??= ['project_id' => $p->id, 'date' => optional($p->start_date)->format('Y-m-d'), 'names' => [], 'keys' => []];
            if (! in_array($person->name, $byProject[$p->id]['names'], true)) {
                $byProject[$p->id]['names'][] = (string) $person->name;
                // 表の上で同じ人と見なす書き方（空白・【社】・印・異体字をそろえた形＋言い換え）。names と同じ並び
                $byProject[$p->id]['keys'][] = PersonLookup::matchKeys((string) $person->name);
            }
        }

        return response()->json([
            'office' => $office,
            'count' => count($byProject),
            'entries' => array_values($byProject),
        ]);
    }
}
