<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\Content;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use App\Support\DispatchRows;
use App\Support\ProjectEventCalendar;
use App\Support\OfficeScope;
use App\Support\ProjectContentName;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * イベント情報を外のシステムに渡す（API第一弾・2026-12-02 小沼さん）。読むだけ。
 *
 * ⚠ 出すと決めた項目だけを、ここで1つずつ書き出す（DBの行をそのまま返さない）。
 *   列を足しても勝手に外へ出ないようにするため。項目を増やすときは toArray() に1行足す。
 * ⚠ 出さないもの：中止の案件・仮のスタッフ・スタッフの連絡先/住所/口座・お金。
 */
class EventController extends Controller
{
    /** 一度に取れる期間の上限（日）。大きすぎる問い合わせでサーバーが重くならないように。 */
    private const MAX_DAYS = 366;

    /** GET /api/v1/events?from=2026-12-01&to=2026-12-31&office=東京 */
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'office' => ['nullable', 'string', 'max:20'],
        ]);

        // 何も指定しなければ「今日から30日」
        $from = isset($v['from']) ? Carbon::parse($v['from']) : today();
        $to = isset($v['to']) ? Carbon::parse($v['to']) : $from->copy()->addDays(30);

        if ($to->lt($from)) {
            return response()->json(['message' => 'to は from 以降の日付にしてください。'], 422);
        }
        if ($from->diffInDays($to) > self::MAX_DAYS) {
            return response()->json(['message' => '期間は'.self::MAX_DAYS.'日以内にしてください。'], 422);
        }

        $query = Project::query()
            ->notCancelled()
            ->whereBetween('start_date', [$from->toDateString(), $to->toDateString()])
            ->with(['director:id,name', 'subDirector:id,name'])
            ->orderBy('start_date')
            ->orderBy('start_time')
            ->orderBy('id');
        OfficeScope::applyToProjects($query, $v['office'] ?? null);

        $projects = $query->get();

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'office' => $v['office'] ?? null,
            'count' => $projects->count(),
            'events' => $this->present($projects),
        ]);
    }

    /** GET /api/v1/events/{id} */
    public function show(string $id): JsonResponse
    {
        $project = Project::query()
            ->notCancelled()
            ->with(['director:id,name', 'subDirector:id,name'])
            ->find($id);

        if (! $project) {
            return response()->json(['message' => 'イベントが見つかりません。'], 404);
        }

        return response()->json(['event' => $this->present(collect([$project]))[0]]);
    }

    /**
     * 案件の束 → 外に出す形。スタッフ・派遣・コンテンツ名はまとめて読む（件数ぶん問い合わせない）。
     *
     * @return array<int, array<string, mixed>>
     */
    private function present(Collection $projects): array
    {
        $ids = $projects->pluck('id')->all();

        // 確定のスタッフだけ（仮・キャンセルは出さない）。名前と役割だけ。
        // 🧪お試しスタッフ（S-TRIAL）は外のアプリに出さない（2026-12-17 小沼さん）。
        $staffByProject = Assignment::query()
            ->real()
            ->confirmed()
            ->whereIn('project_id', $ids)
            ->with('staff:id,name')
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->groupBy('project_id');

        $dispatch = DispatchRows::liveCountsFor($ids);
        $master = Content::pluck('content_name', 'id');

        // Googleカレンダーの予定とのつながり（2026-12-02 駐車場アプリ連携）。
        // 車・機材のカレンダーの予定IDから案件を引けるようにする（「手で登録済み」の印だけ・IDが空のものは出さない）。
        $calendarByProject = ProjectCalendarEvent::query()
            ->whereIn('project_id', $ids)
            ->where('kind', '!=', ProjectEventCalendar::KIND_MANUAL)
            ->where('google_event_id', '!=', '')
            ->get(['project_id', 'kind', 'calendar_id', 'google_event_id'])
            ->groupBy('project_id');

        return $projects->map(fn (Project $p) => $this->toArray(
            $p,
            $staffByProject->get($p->id, collect()),
            (int) ($dispatch[$p->id] ?? 0),
            ProjectContentName::of($p, $master),
            $calendarByProject->get($p->id, collect()),
        ))->values()->all();
    }

    /** 1件ぶん。⚠ ここに書いた項目だけが外に出る。 */
    private function toArray(Project $p, Collection $assignments, int $dispatchCount, string $contentName, Collection $calendarEvents): array
    {
        $staff = $assignments
            ->filter(fn ($a) => $a->staff)
            ->unique('staff_id')   // 同じ人が日ごとに並ぶので1人1行に
            ->map(fn ($a) => ['name' => $a->staff->name, 'role' => $a->role])
            ->values()
            ->all();

        return [
            'id' => $p->id,
            'date' => $p->start_date?->toDateString(),
            'date_type' => $p->date_type,              // 本番／前日設営／リハ／予備日
            'parent_id' => $p->parent_project_id,       // 連日・設営・リハのとき、つながる本番の案件
            'office' => $p->office ?: OfficeScope::DEFAULT_OFFICE,
            'company' => $p->client,
            'content_name' => $contentName,
            'project_name' => $p->project_name,
            'time' => [
                'staff_meet' => $p->start_time,          // 集合
                'staff_leave' => $p->end_time,           // 解散
                'event_enter' => $p->event_enter_time,   // お客様の入場
                'event_start' => $p->event_start_time,
                'event_end' => $p->event_end_time,
                'event_time_tbd' => (bool) $p->event_time_tbd,
            ],
            'venue' => [
                'name_and_address' => $p->location,      // 「会場名　住所」
                'prefecture' => $p->prefecture,
                'city' => $p->city,
            ],
            'required_count' => $p->required_count,
            'director' => $p->director?->name,
            'sub_director' => $p->subDirector?->name,
            // ECSの社員ID（名簿CSVの「ECSの社員ID」と同じ）。同じ名前の人がいても取り違えないように（2026-12-03 駐車場アプリ）
            'director_id' => $p->director?->id,
            'sub_director_id' => $p->subDirector?->id,
            'staff' => $staff,
            'dispatch_count' => $dispatchCount,
            'transport' => $p->transport,
            'audio_equipment' => $p->audio_equipment,
            // 営業担当（氏名・複数あり）。駐車場アプリの「帰着予定」の営業担当に使う（2026-12-02）
            'sales' => array_values(array_filter(array_map(fn ($s) => trim((string) $s), is_array($p->sales_owners) ? $p->sales_owners : []), fn ($s) => $s !== '')),
            // つながっているGoogleカレンダーの予定。event_id＝APIの予定ID／GASの CalendarEvent.getId() は「event_id@google.com」
            'calendar_events' => $calendarEvents->map(fn ($r) => [
                'kind' => ProjectEventCalendar::baseKind((string) $r->kind),   // 手でつないだ2つ目（arena_timed#2）も、もとの枠の名前で出す（12/3）
                'calendar_id' => $r->calendar_id,
                'event_id' => $r->google_event_id,
            ])->values()->all(),
        ];
    }
}
