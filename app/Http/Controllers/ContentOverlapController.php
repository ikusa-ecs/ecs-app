<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectOverlapNote;
use App\Support\ContentOverlap;
use App\Support\OfficeScope;
use App\Support\ReadOnlyAccounts;
use Illuminate\Support\Facades\Auth;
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
        // 一覧は「同じコンテンツ（list）」「同じ物品・別のコンテンツ（goods）」の2つのタブ（2026-12-15 小沼さん）。
        $view = in_array($request->query('view'), ['cal', 'goods'], true) ? $request->query('view') : 'list';

        $projects = Project::query()
            ->notCancelled()
            ->whereNotNull('start_date')
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['完了', '下書き']))
            ->whereDate('start_date', '>=', $monthStart->copy()->subDays(ContentOverlap::MARGIN_DAYS)->format('Y-m-d'))
            // 終わった案件（今日より前）は出さない＝もう取り合いにならないため（2026-12-15 小沼さん「過去のやつは表示しなくていい」）
            ->whereDate('start_date', '>=', Carbon::today()->format('Y-m-d'))
            ->whereDate('start_date', '<=', $monthEnd->copy()->addDays(ContentOverlap::MARGIN_DAYS)->format('Y-m-d'))
            ->with(['shares:id,project_id,office,kind', 'director:id,name', 'subDirector:id,name'])
            ->get(['id', 'project_name', 'client', 'office', 'start_date', 'content_ids', 'content_names', 'parent_project_id', 'status', 'director_id', 'sd_id', 'guest_count', 'team_count']);

        $master = Content::pluck('content_name', 'id');
        $sections = ContentOverlap::compute($projects, $days, $officeScope, $ym, $master, OfficeScope::options());

        // 調整メモ（案件ごと・2026-12-10 小沼さん）。画面に出る案件のぶんだけ読む。
        $ids = [];
        foreach ($sections as $s) {
            foreach ($s['groups'] as $g) {
                foreach ($g['items'] as $it) {
                    $ids[$it['id']] = true;
                }
            }
        }
        $notes = self::notesFor(array_keys($ids));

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
            'notes' => $notes,
            'myOffice' => OfficeScope::mine(),
            // 見るだけアカウントは入力欄を出さない（サーバー側でも BlockReadOnlyWrites が 403 にする）。
            'canWrite' => ! ReadOnlyAccounts::isReadOnly(Auth::user()),
        ]);
    }

    /**
     * 調整メモを画面用の形にする（project_id → 中身）。書いた人は名前に直す。
     *
     * @param  array<int,string>  $projectIds
     * @return array<string, array{items_manual:string,items_auto:string,items:string,note:string,status:string,by:string,at:string}>
     */
    public static function notesFor(array $projectIds): array
    {
        if (! $projectIds) {
            return [];
        }
        $rows = ProjectOverlapNote::whereIn('project_id', $projectIds)->get();
        $names = Person::whereIn('id', $rows->pluck('updated_by')->filter()->unique()->values())->pluck('name', 'id');
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->project_id] = self::noteView($r, $names);
        }

        return $out;
    }

    private static function noteView(ProjectOverlapNote $r, $names): array
    {
        return [
            'items_manual' => (string) ($r->items_manual ?? ''),
            'items_auto' => (string) ($r->items_auto ?? ''),
            'items' => $r->itemsText(),
            'note' => (string) ($r->note ?? ''),
            'status' => (string) ($r->status ?? ''),
            'by' => (string) ($names[$r->updated_by] ?? ''),
            'at' => $r->updated_at ? $r->updated_at->format('n/j H:i') : '',
        ];
    }

    /** その人がこの案件のメモを書けるか（管理者以上はどれでも・一般社員は自拠点が運営する案件だけ）。 */
    public static function canEditNote(Project $p): bool
    {
        return OfficeScope::canSeeAll() || ContentOverlap::operatingOffice($p) === OfficeScope::mine();
    }

    /**
     * 調整メモを保存する（POST /content-overlap/note・都度保存）。
     * 3つ（かぶっている物品・調整メモ・状態）をまとめて受け取り、全部空なら行ごと消す。
     * ⚠ items_auto（将来の自動入力）はここでは触らない＝人の保存で自動の値を消さない。
     */
    public function saveNote(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string'],
            'items_manual' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'string', 'in:'.implode(',', ProjectOverlapNote::STATUSES)],
        ]);
        $project = Project::with('shares:id,project_id,office,kind')->find($data['project_id']);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません。'], 404);
        }
        if (! self::canEditNote($project)) {
            return response()->json(['ok' => false, 'message' => 'ほかの拠点の案件のメモは書けません（読むだけ）。'], 403);
        }

        $items = trim((string) ($data['items_manual'] ?? ''));
        $note = trim((string) ($data['note'] ?? ''));
        $status = trim((string) ($data['status'] ?? ''));
        $row = ProjectOverlapNote::firstOrNew(['project_id' => (string) $project->id]);

        // 全部空＝消す（ただし将来の自動入力 items_auto が入っていれば行は残す）。
        if ($items === '' && $note === '' && $status === '' && trim((string) $row->items_auto) === '') {
            if ($row->exists) {
                $row->delete();
            }

            return response()->json(['ok' => true, 'cleared' => true, 'note' => null]);
        }

        $row->fill([
            'items_manual' => $items !== '' ? $items : null,
            'note' => $note !== '' ? $note : null,
            'status' => $status !== '' ? $status : null,
            'updated_by' => (string) Auth::id(),
        ]);
        $row->save();

        return response()->json(['ok' => true, 'cleared' => false, 'note' => self::noteView($row, collect([(string) Auth::id() => (string) (Auth::user()->name ?? '')]))]);
    }

    /** 「12/14（月）」の形。画面から呼ぶ。 */
    public static function dayLabel(string $ymd): string
    {
        $d = Carbon::parse($ymd);

        return $d->format('n/j').'（'.self::WEEKDAYS[$d->dayOfWeek].'）';
    }
}
