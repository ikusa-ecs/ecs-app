<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\Project;
use App\Support\ContentOverlap;
use App\Support\OfficeScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * 「コンテンツのかぶり」（GET /content-overlap・社員以上・2026-12-10 小沼さん）。
 *
 * 同じコンテンツ（道具）を使う案件が近い日に重なっていないかを、月ごとに「一覧」と「カレンダー」で見る。
 * 判定の正本は App\Support\ContentOverlap。ここは案件を集めて画面に渡すだけ。
 *
 * 出さない案件はアサイン表と同じ：キャンセル（中止）・開催日なし・状態が「完了」「下書き」。
 * ⚠ 案件は全拠点ぶん読む（「他拠点とも」の印を付けるため）。見せる拠点を絞るのは ContentOverlap 側。
 */
class ContentOverlapController extends Controller
{
    private const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    public function index(Request $request)
    {
        $officeScope = OfficeScope::filter($request);

        // 月（?month=YYYY-MM・無ければ今月）。
        $req = (string) $request->query('month', '');
        $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $req) ? $req : Carbon::now()->format('Y-m');
        $monthStart = Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $days = ContentOverlap::days($request->query('span'));
        $view = $request->query('view') === 'cal' ? 'cal' : 'list';

        $projects = Project::query()
            ->notCancelled()
            ->whereNotNull('start_date')
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['完了', '下書き']))
            ->whereDate('start_date', '>=', $monthStart->copy()->subDays(ContentOverlap::MARGIN_DAYS)->format('Y-m-d'))
            ->whereDate('start_date', '<=', $monthEnd->copy()->addDays(ContentOverlap::MARGIN_DAYS)->format('Y-m-d'))
            ->with(['shares:id,project_id,office,kind', 'director:id,name', 'subDirector:id,name'])
            ->get(['id', 'project_name', 'client', 'office', 'start_date', 'content_ids', 'content_names', 'parent_project_id', 'status', 'director_id', 'sd_id', 'guest_count', 'team_count']);

        $master = Content::pluck('content_name', 'id');
        $sections = ContentOverlap::compute($projects, $days, $officeScope, $ym, $master, OfficeScope::options());

        // カレンダー用：日付 → [拠点, まとまり] の並び（その月の日だけ）。
        $byDay = [];
        foreach ($sections as $s) {
            foreach ($s['groups'] as $gi => $g) {
                foreach (array_unique(array_column($g['items'], 'ymd')) as $d) {
                    if (substr($d, 0, 7) === $ym) {
                        $byDay[$d][] = ['office' => $s['office'], 'group' => $g];
                    }
                }
            }
        }

        // カレンダーのマス（月曜はじまり・前後の空きマスは null）。
        $cells = [];
        $lead = ($monthStart->dayOfWeekIso + 6) % 7;   // 月=0 … 日=6
        for ($i = 0; $i < $lead; $i++) {
            $cells[] = null;
        }
        for ($d = $monthStart->copy(); $d->lte($monthEnd); $d->addDay()) {
            $cells[] = ['ymd' => $d->format('Y-m-d'), 'day' => $d->day, 'dow' => $d->dayOfWeek];
        }
        while (count($cells) % 7 !== 0) {
            $cells[] = null;
        }

        return view('content_overlap', [
            'officeScope' => $officeScope,
            'ym' => $ym,
            'ymLabel' => $monthStart->format('Y').'年'.$monthStart->month.'月',
            'prevYm' => $monthStart->copy()->subMonth()->format('Y-m'),
            'nextYm' => $monthStart->copy()->addMonth()->format('Y-m'),
            'days' => $days,
            'view' => $view,
            'sections' => $sections,
            'byDay' => $byDay,
            'cells' => $cells,
            'groupCount' => array_sum(array_map(fn ($s) => count($s['groups']), $sections)),
            'showOffice' => $officeScope === null,
            'canSeeAll' => OfficeScope::canSeeAll(),
        ]);
    }

    /** 「12/14（月）」の形。画面から呼ぶ。 */
    public static function dayLabel(string $ymd): string
    {
        $d = Carbon::parse($ymd);

        return $d->format('n/j').'（'.self::WEEKDAYS[$d->dayOfWeek].'）';
    }
}
