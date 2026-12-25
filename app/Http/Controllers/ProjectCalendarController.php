<?php

namespace App\Http\Controllers;

use App\Models\GoogleCalendarLink;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use App\Support\EventCalendars;
use App\Support\EventCalendarTitle;
use App\Support\GoogleCalendarSync;
use App\Support\OfficeScope;
use App\Support\ProjectAccess;
use App\Support\ProjectContentName;
use App\Support\ProjectEventCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * 案件を拠点のイベントカレンダーに登録する（2026-12-01 小沼さん・FB No.33）。中身の正本＝App\Support\ProjectEventCalendar。
 *
 *  ・POST /project-calendar/{id}/register … 「📅 カレンダーに登録」「↻ カレンダーも直す」（AJAX）。押した人の名義で書く。
 *  ・GET  /calendar-unregistered       … アサイン担当向け「カレンダー未登録の案件」一覧。そこから代わりに登録できる。
 * 【使う人】社員以上（ルートのグループが tier:employee）。
 */
class ProjectCalendarController extends Controller
{
    public function register(Request $request, string $id)
    {
        $project = Project::find($id);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません'], 404);
        }
        // 書いてよいのは：その案件を直せる人（自拠点・共有された拠点・管理者）か、その案件の営業担当。
        $me = Auth::user();
        $isSales = in_array(trim((string) $me->name), array_map('trim', (array) ($project->sales_owners ?? [])), true);
        if (! $isSales && ! ProjectAccess::canEdit($project, $me)) {
            return response()->json(['ok' => false, 'message' => 'この案件は登録できません（ほかの拠点の案件です）'], 403);
        }
        if (! GoogleCalendarSync::configured()) {
            return response()->json(['ok' => false, 'message' => 'Googleカレンダーとの連携は、まだ準備中です（管理者の設定待ち）'], 422);
        }
        if (! GoogleCalendarLink::whereKey($me->id)->exists()) {
            return response()->json(['ok' => false, 'needLink' => true, 'message' => '先にGoogleカレンダーと連携してください（マイページの「🔗 Googleカレンダーと連携する」）'], 422);
        }

        $links = $request->input('links', []);
        $links = is_array($links) ? array_map(fn ($v) => is_string($v) ? $v : '', $links) : [];
        try {
            $res = ProjectEventCalendar::register($me, $project, $request->boolean('decided'), $links, $request->boolean('confirmed'));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($res);
    }

    /** カレンダー未登録の案件（受けた拠点のカレンダーが設定ずみの拠点・今日以降・キャンセルでない）。 */
    /** 「まとめてつなぐ」1回に見る案件の数（Googleへの問い合わせが多いとタイムアウトするため）。残りは「続きをつなぐ」。 */
    public const LINK_ALL_LIMIT = 60;

    /**
     * 一覧に出す案件（受けた拠点のカレンダーが設定ずみの拠点・今日以降・キャンセルと下書きでない・未登録）。
     * ⚠ 一覧と「まとめてつなぐ」は必ずこれを通す（出ている案件と、つなぐ案件がずれないように）。並びも同じにする。
     */
    private function unregisteredQuery(?string $office, bool $registered = false)   // $registered＝true で「登録済み」の一覧（2026-12-01）
    {
        $targets = EventCalendars::offices();   // カレンダーIDが入っている拠点（はじめは東京・名古屋）

        // ⚠ 登録先は「受けた拠点（案件の登録拠点）」なので、共有（巻き取り）ではなく projects.office で絞る。
        //   拠点が空の案件は東京あつかい（OfficeScope と同じ）。
        $offices = $office === null ? $targets : array_values(array_intersect($targets, OfficeScope::members($office)));   // 東京でしぼったら東北も

        return Project::query()
            ->notCancelled()
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', '下書き'))   // ⚠ != だけだと状態が空の案件まで落ちる
            ->whereDate('start_date', '>=', Carbon::today()->format('Y-m-d'))
            ->where(function ($q) use ($offices) {
                $q->whereIn('office', $offices ?: ['__none__']);
                if (in_array(OfficeScope::DEFAULT_OFFICE, $offices, true)) {
                    $q->orWhereNull('office')->orWhere('office', '');
                }
            })
            ->when($registered,
                fn ($q) => $q->whereIn('id', ProjectCalendarEvent::query()->select('project_id')),
                fn ($q) => $q->whereNotIn('id', ProjectCalendarEvent::query()->select('project_id')))
            ->orderBy('start_date')
            ->orderBy('id');
    }

    /**
     * 「🔗 まとめてつなぐ」（POST /calendar-unregistered/link-all・AJAX・2026-12-01 小沼さん）。
     * いま一覧に出ている案件を頭から見て、手作りの予定が「ちょうど1件」見つかった案件だけつなぐ。中身の正本＝ProjectEventCalendar::linkAll。
     * offset＝前回までに見て「つながらなかった」案件の数（つないだ案件は一覧から消えるので、その分は数えない）。
     */
    public function linkAll(Request $request)
    {
        $me = Auth::user();
        if (! GoogleCalendarSync::configured()) {
            return response()->json(['ok' => false, 'message' => 'Googleカレンダーとの連携は、まだ準備中です（管理者の設定待ち）'], 422);
        }
        if (! GoogleCalendarLink::whereKey($me->id)->exists()) {
            return response()->json(['ok' => false, 'needLink' => true, 'message' => '先にGoogleカレンダーと連携してください（マイページの「🔗 Googleカレンダーと連携する」）'], 422);
        }
        // ⚠ POSTなので ?office= ではなく送られた値を見る（一般社員は自分の拠点に固定される）。
        $office = OfficeScope::fromValue((string) $request->input('office', ''));
        $offset = max(0, (int) $request->input('offset', 0));

        $all = $this->unregisteredQuery($office)->get();
        $todo = $all->slice($offset)->values();
        try {
            $res = ProjectEventCalendar::linkAll($me, $todo, self::LINK_ALL_LIMIT);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        $rest = max(0, $todo->count() - $res['checked']);

        return response()->json(['ok' => true] + $res + [
            'rest' => $rest,
            // 次に押したときの offset＝今回見て「つながらなかった」分も飛ばす。
            'nextOffset' => $offset + $res['checked'] - count($res['linked']),
        ]);
    }

    /** 「この月のDをカレンダーに招待」1回に見る案件の数（残りは「続き」）。 */
    public const INVITE_LIMIT = 60;

    /**
     * D決めの「📅 この月のDをカレンダーに招待」（POST /assign-director/invite-calendar・AJAX・2026-12-01 小沼さん）。
     * 中身の正本＝App\Support\DirectorCalendarInvite。offset＝前回までに見た案件の数（招待しても一覧から消えないので、見た数そのまま）。
     */
    public function inviteDirectors(Request $request)
    {
        $data = $request->validate([
            'ym' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'office' => ['nullable', 'string', 'max:50'],
            'offset' => ['nullable', 'integer', 'min:0'],
        ], [], ['ym' => '対象の月']);
        $me = Auth::user();
        if (! GoogleCalendarSync::configured()) {
            return response()->json(['ok' => false, 'message' => 'Googleカレンダーとの連携は、まだ準備中です（管理者の設定待ち）'], 422);
        }
        if (! GoogleCalendarLink::whereKey($me->id)->exists()) {
            return response()->json(['ok' => false, 'needLink' => true, 'message' => '先にGoogleカレンダーと連携してください（マイページの「🔗 Googleカレンダーと連携する」）'], 422);
        }
        // ⚠ D決めと同じ拠点で動かす（一般社員は自分の拠点に固定）。
        $office = OfficeScope::fromValue((string) ($data['office'] ?? ''));
        $offset = (int) ($data['offset'] ?? 0);
        $todo = \App\Support\DirectorCalendarInvite::projectsOf($data['ym'], $office)->slice($offset)->values();
        try {
            $res = \App\Support\DirectorCalendarInvite::run($me, $todo, self::INVITE_LIMIT);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true] + $res + [
            'rest' => max(0, $todo->count() - $res['checked']),
            'nextOffset' => $offset + $res['checked'],
        ]);
    }

    public function unregistered(Request $request)
    {
        $office = OfficeScope::filter($request);
        $targets = EventCalendars::offices();
        $projects = $this->unregisteredQuery($office)->limit(500)->get();

        $states = ProjectEventCalendar::states($projects);
        $rows = $projects->map(function (Project $p) use ($states) {
            try {
                return [
                    'id' => $p->id,
                    'day' => $p->start_date->format($p->start_date->year === Carbon::today()->year ? 'n/j' : 'Y/n/j').'（'.['日', '月', '火', '水', '木', '金', '土'][(int) $p->start_date->dayOfWeek].'）',
                    'office' => EventCalendarTitle::office($p),
                    'content' => ProjectContentName::of($p),
                    'client' => (string) ($p->client ?? ''),
                    'yomi' => (string) ($p->yomi ?? ''),
                    'sales' => (string) ((is_array($p->sales_owners) ? $p->sales_owners : [])[0] ?? ''),
                    'title' => EventCalendarTitle::for($p),
                    'state' => $states[$p->id] ?? ['state' => 'none', 'reason' => '', 'label' => ''],
                ];
            } catch (\Throwable $e) {
                report($e);

                return null;
            }
        })->filter()->values();

        $me = Auth::user();

        return view('calendar_unregistered', [
            'rows' => $rows,
            'officeScope' => $office,
            'targets' => $targets,
            // 「まとめてつなぐ」で送る拠点（URLの ?office= そのまま・一般社員はサーバー側で自拠点に固定）。
            'officeParam' => (string) $request->query('office', ''),
            'linkAllLimit' => self::LINK_ALL_LIMIT,
            'gcal' => [
                'configured' => GoogleCalendarSync::configured(),
                'linked' => $me ? GoogleCalendarLink::whereKey($me->id)->exists() : false,
            ],
        ]);
    }

    /** その案件に印を付けてよいか（登録と同じ＝直せる人か営業担当）。 */
    private function mayTouch(Project $project): bool
    {
        $me = Auth::user();
        $isSales = in_array(trim((string) $me->name), array_map('trim', (array) ($project->sales_owners ?? [])), true);

        return $isSales || ProjectAccess::canEdit($project, $me);
    }

    /**
     * 「✔ 登録済みにする」（POST /calendar-unregistered/{id}/mark・2026-12-01 小沼さん）。
     * 手で作った連日の予定など、ECSが探せない予定を人が見て「登録されている」と印を付ける。
     * ⚠ Googleには何もしない＝未連携の人でも押せる。
     */
    public function mark(string $id)
    {
        $project = Project::find($id);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません'], 404);
        }
        if (! $this->mayTouch($project)) {
            return response()->json(['ok' => false, 'message' => 'この案件は変えられません（ほかの拠点の案件です）'], 403);
        }
        ProjectEventCalendar::markManual(Auth::user(), $project);

        return response()->json(['ok' => true]);
    }

    /** 「未登録に戻す」（POST /calendar-registered/{id}/unmark）。手で付けた印だけ消す。 */
    public function unmark(string $id)
    {
        $project = Project::find($id);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません'], 404);
        }
        if (! $this->mayTouch($project)) {
            return response()->json(['ok' => false, 'message' => 'この案件は変えられません（ほかの拠点の案件です）'], 403);
        }
        // 手で付けた印、または「手でつないだ」つなぎだけ外せる（Googleの予定は何も変えない）。
        if (! ProjectEventCalendar::unmarkManual($project) && ! ProjectEventCalendar::unlinkHand($project)) {
            return response()->json(['ok' => false, 'message' => '手で付けた「登録済み」の印・手でつないだ記録がありません（作った・まとめてつないだ予定は戻せません）'], 422);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * 「外す」（POST /calendar-registered/{id}/remove・2026-12-03 小沼さん）。作った・つないだ予定を外して未登録に戻す。
     * ECSが作った予定は Google からも消す（押した人の Google 名義）。正本＝ProjectEventCalendar::removeRegistered。
     */
    public function remove(string $id)
    {
        $project = Project::find($id);
        if ($bad = $this->handGate($project)) {
            return $bad;
        }
        try {
            $n = ProjectEventCalendar::removeRegistered(Auth::user(), $project);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        if ($n['failed'] > 0) {
            return response()->json(['ok' => false, 'message' => 'Googleの予定を消せなかった分があります（'.$n['failed'].'件）。カレンダーの権限を確かめて、もう一度押してください'] + $n, 422);
        }

        return response()->json(['ok' => true] + $n);
    }

    /** 「🔗 手でつなぐ」の前段のチェック（mark と同じ門＋Google連携ずみ）。だめなら JSON の返事、よければ null。 */
    private function handGate(?Project $project)
    {
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません'], 404);
        }
        if (! $this->mayTouch($project)) {
            return response()->json(['ok' => false, 'message' => 'この案件は変えられません（ほかの拠点の案件です）'], 403);
        }
        if (! GoogleCalendarSync::configured()) {
            return response()->json(['ok' => false, 'message' => 'Googleカレンダーとの連携は、まだ準備中です（管理者の設定待ち）'], 422);
        }
        if (! GoogleCalendarLink::whereKey(Auth::id())->exists()) {
            return response()->json(['ok' => false, 'needLink' => true, 'message' => '先にGoogleカレンダーと連携してください（マイページの「🔗 Googleカレンダーと連携する」）'], 422);
        }

        return null;
    }

    /**
     * 「🔗 手でつなぐ」の候補（GET /calendar-unregistered/{id}/candidates・AJAX・2026-12-01 小沼さん）。
     * 枠（ふつうは1つ・ARENAは3つ）ごとに、その日の登録先カレンダーの予定。正本＝ProjectEventCalendar::handCandidates。
     */
    public function handCandidates(string $id)
    {
        $project = Project::find($id);
        if ($bad = $this->handGate($project)) {
            return $bad;
        }
        try {
            $slots = ProjectEventCalendar::handCandidates(GoogleCalendarSync::tokenFor(Auth::user()), $project);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'slots' => $slots]);
    }

    /** 「🔗 手でつなぐ」の確定（POST /calendar-unregistered/{id}/link・AJAX）。picks＝{kind: 予定ID または 予定IDの並び（1つの枠に複数・12/3）}。予定の中身は書き換えない。 */
    public function handLink(Request $request, string $id)
    {
        $project = Project::find($id);
        if ($bad = $this->handGate($project)) {
            return $bad;
        }
        $picks = (array) $request->input('picks', []);
        try {
            $n = ProjectEventCalendar::linkByHand(Auth::user(), $project, array_map(fn ($v) => is_array($v) ? array_values($v) : (is_scalar($v) ? (string) $v : ''), $picks));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'linked' => $n]);
    }

    /**
     * カレンダー登録済みの案件（GET /calendar-registered・2026-12-01 小沼さん）。未登録の一覧と同じ条件の「登録済み」側。
     * どうやって登録済みになったか（作った／つないだ／手で登録済み）と、だれがいつ、を出す。
     */
    public function registered(Request $request)
    {
        $office = OfficeScope::filter($request);
        $projects = $this->unregisteredQuery($office, true)->limit(500)->get();
        $records = ProjectCalendarEvent::whereIn('project_id', $projects->pluck('id')->all())->get()->groupBy('project_id');
        $names = \App\Models\Person::whereIn('id', $records->flatten()->pluck('registered_by')->filter()->unique()->values()->all())
            ->pluck('name', 'id');

        // 「↻ カレンダーも直す」をこの一覧にも出す（2026-12-23 小沼さん）。直すものがある案件だけ。
        $stale = collect(ProjectEventCalendar::states($projects))->filter(fn ($s) => $s['state'] === 'stale')
            ->map(fn ($s) => ['label' => ''] + $s);   // だれが・いつは表に出ているので、ここでは出さない
        $me = Auth::user();

        $rows = $projects->map(function (Project $p) use ($records, $names) {
            try {
                $rs = $records->get($p->id, collect());
                $manual = $rs->contains('kind', ProjectEventCalendar::KIND_MANUAL);
                $hand = $rs->contains('kind', ProjectEventCalendar::KIND_HAND_LINK);
                $how = $manual ? '手で登録済み' : ($hand ? '手でつないだ' : ($rs->contains('linked', true) ? ($rs->contains('linked', false) ? '作った・つないだ' : 'つないだ') : '作った'));
                $first = $rs->sortBy('registered_at')->first();

                return [
                    'id' => $p->id,
                    'day' => $p->start_date->format($p->start_date->year === Carbon::today()->year ? 'n/j' : 'Y/n/j').'（'.['日', '月', '火', '水', '木', '金', '土'][(int) $p->start_date->dayOfWeek].'）',
                    'office' => EventCalendarTitle::office($p),
                    'content' => ProjectContentName::of($p),
                    'client' => (string) ($p->client ?? ''),
                    'sales' => (string) ((is_array($p->sales_owners) ? $p->sales_owners : [])[0] ?? ''),
                    'how' => $how,
                    'manual' => $manual,
                    'hand' => $hand,
                    'who' => (string) ($names[(string) ($first->registered_by ?? '')] ?? ''),
                    'when' => $first && $first->registered_at ? $first->registered_at->format('n/j H:i') : '',
                ];
            } catch (\Throwable $e) {
                report($e);

                return null;
            }
        })->filter()->values();

        return view('calendar_registered', [
            'rows' => $rows,
            'officeScope' => $office,
            'targets' => EventCalendars::offices(),
            'officeParam' => (string) $request->query('office', ''),
            'calStates' => $stale->all(),
            'gcal' => [
                'configured' => GoogleCalendarSync::configured(),
                'linked' => $me ? GoogleCalendarLink::whereKey($me->id)->exists() : false,
            ],
        ]);
    }
}
