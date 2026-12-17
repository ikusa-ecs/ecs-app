<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\Person;
use App\Models\Project;
use App\Models\ShiftPreference;
use App\Support\AssignmentRole;
use App\Support\TrialStaff;
use App\Support\RecentWindow;
use App\Support\AssignSlots;
use App\Support\AssignmentStamp;
use App\Support\DirectorSync;
use App\Support\EventCount;
use App\Support\SameVenueKey;
use App\Support\Departments;
use App\Support\OfficeScope;
use App\Support\PersonNotes;
use App\Support\ProjectAccess;
use App\Support\ProjectContentName;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * D決め（S-017 / /assign-director）。月次MTGで各案件の
 * D（ディレクター）／SD（サブディレクター）をカレンダー上で決める画面。
 *
 * 作りの型（このアプリ共通）：
 *   Controller が view([...]) にデータを渡す → Blade が window.ECS_* = @json(...) でJSへ橋渡し
 *   → DBが空ならBlade側で既存の見本（cases.js）にフォールバックする。
 *
 * Dの保存先：assignments テーブルを role='D' / role='SD' で使う。
 *   （案件 × スタッフ × 日 が1行。D・SDは別の人なので unique 制約に収まる）
 *   ※ D/SD の決定は assignments に一本化する（2026-08-05 baba確定）。
 *     ただし移行①の間は、古い列（projects.director_id / sd_id）にも同じ値を「写し」で書く
 *     ＝表示がまだ古い列を読んでいる画面を壊さないため（App\Support\DirectorSync::mirrorToProject）。
 *     写しをやめるのは、表示の切替が全部終わったあと（移行③）。
 */
class AssignDirectorController extends Controller
{
    public function index(Request $request)
    {
        $today = Carbon::today();

        // 拠点の表示範囲（全拠点運用・設計書19.2／2026-08-05 baba確定＝D決めは第1弾）。
        // 管理者以上はスイッチで選んだ拠点（未選択＝全拠点）、一般社員は自拠点固定。null＝絞らない。
        $officeScope = OfficeScope::filter($request);

        // この画面に出す案件＝完了/下書き以外。拠点で絞るときは「登録拠点」＋「共有された案件」。
        // ※ 先に案件を確定させてから、その案件のD/SD/FCだけを引く（他拠点の分まで数えない）。
        // ⚠ 2026-10-09：3か月より前は読まない（範囲の正本＝RecentWindow）。
        // ⚠ 2026-11-17 小沼さん：他拠点に巻き取ってもらう案件は、この拠点でDを決めないので出さない
        //   （出ていると「D未定」に数えられて、どきっとする）。正本＝OfficeScope::hideTakenOver。
        //   巻き取った側の拠点には出る。全拠点で見ているときは外さない（札「○○が巻き取り」で見分ける）。
        //   「登録した拠点からも人を出す」印があっても外す＝Dは巻き取った拠点が決めるため。
        $projects = RecentWindow::apply(OfficeScope::hideTakenOver(OfficeScope::applyToProjects(Project::query(), $officeScope), $officeScope))
            ->notCancelled()->needsAssign()   // キャンセルになった案件はDを決めない（2026-08-26）
            ->orderBy('start_date')
            ->get()
            ->filter(fn (Project $p) => ! in_array($p->status, ['完了', '下書き'], true))
            ->values();
        $projectIds = $projects->pluck('id')->all();

        // 巻き取りの札に使う「拠点間共有」（2026-11-17 小沼さん「D未定でも、他拠点に巻き取ってもらう案件だと分かるように」）。
        // いま見ている拠点＝スイッチで選んだ拠点。全拠点で見ているときは自分の拠点。
        $sharesByProject = $projectIds === []
            ? collect()
            : \App\Models\ProjectShare::whereIn('project_id', $projectIds)->get()->groupBy('project_id');
        $viewOffice = (string) ($officeScope ?: (optional(\Illuminate\Support\Facades\Auth::user())->office ?: '東京'));

        // この案件のD/SDを assignments から引く（role='D' / 'SD'）。
        // project_id => ['D'=>['id'=>staff_id,'status'=>...], 'SD'=>...]
        // ⚠ SDは**複数可**（2026-09-02 baba要望）。大型案件はコンテンツごとにSDが2名いたりする。
        //   Dは1案件1名のまま（複数にすると「誰が責任者か」が分からなくなる）。
        $dirByProject = Assignment::whereIn('project_id', $projectIds)
            ->whereIn('role', [AssignmentRole::D, AssignmentRole::SD])
            ->where('status', '!=', 'キャンセル')
            ->get(['project_id', 'staff_id', 'role', 'status'])
            ->groupBy('project_id')
            ->map(function ($rows) {
                $out = ['D' => null, 'SD' => [], 'sdStatus' => null];
                foreach ($rows as $r) {
                    if ($r->role === AssignmentRole::D) {
                        $out['D'] = ['id' => $r->staff_id, 'status' => $r->status];
                    } else {
                        $out['SD'][] = $r->staff_id;
                        $out['sdStatus'] ??= $r->status;
                    }
                }
                $out['SD'] = array_values(array_unique($out['SD']));

                return $out;
            });

        // FC（フロアコーディネーター）もこの画面で選べるようにする。
        // project_id => [staff_id, ...]（role='FC'・キャンセル除く・重複排除）。
        $fcByProject = Assignment::whereIn('project_id', $projectIds)
            ->where('role', AssignmentRole::FC)
            ->where('status', '!=', 'キャンセル')
            ->get(['project_id', 'staff_id'])
            ->groupBy('project_id')
            ->map(fn ($rows) => $rows->pluck('staff_id')->unique()->values()->all());

        // アサイン表で立てた「D枠（イベプラ待ち）」を読む（2026-09-28）。1回だけ読む。
        $slotsByProject = AssignSlots::forProjects($projectIds);

        // 拠点で絞っても「すでにD/SD/FCに入っている他拠点の社員」は残す。
        // 理由：保存は「いま画面に出ている人で上書き」なので、候補から消えると保存時に担当が外れてしまう。
        $keepIds = $dirByProject
            ->flatMap(fn ($roles) => array_merge(
                $roles['D'] ? [$roles['D']['id']] : [],
                $roles['SD'] ?? []
            ))
            ->merge($fcByProject->flatten())
            ->filter()
            ->unique()
            ->values()
            ->all();

        // マスに並べる社員＝自拠点の社員（people の role='employee'。管理者が全拠点表示なら全員）。
        // 既定はイベプラ＋新人だけ表示、画面の「＋全社員」で全員に広げる（front 側で出し分け）。
        // 同姓の取り違えを防ぐため、保存・判定はすべて社員ID基準で行う。
        // 並びは「その拠点のイベプラ」を先頭に、あとは氏名順（baba要望 2026-08-24）。
        // ⚠ 「アサインの候補に出さない」社員は並べない（2026-08-26 baba要望）。
        //   ただし すでにD/SD/FCに入っている人（$keepIds）は残す＝保存で担当が外れないように。
        $employees = OfficeScope::applyToPeople(Person::employees(), $officeScope, $keepIds)
            ->inAssignPool($keepIds)
            // 退職した人は外す。ただしこの期間にD/SD/FCに入っている人は残す（2026-10-16 baba決定・正本＝Person::inService）。
            ->inService($keepIds)
            ->plannersOfOfficeFirst($officeScope)
            ->get()
            ->map(fn (Person $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'surname' => $this->surname($p->name),       // 例: '田中 健一' → '田中'
                // 本人の拠点。⚠ 表示中の拠点と違う人には画面で札を出す（2026-09-01 baba報告）。
                //   「東京と書いてあるのに福岡の人が出ている」＝すでに担当に入っているので
                //   残している（keepIds）か、名簿の拠点が未設定か、のどちらか。
                //   どちらなのかが画面で分かるようにする。空は未設定として空文字で渡す。
                'office' => (string) ($p->office ?? ''),
                'department' => $p->department,               // 実際の所属名（10種類）
                'deptCode' => Departments::code($p->department), // 色分け用（3つ以外は other）
                // 既定表示の対象＝イベプラ。兼務でイベプラに入っている人も含める。
                'planner' => $p->hasDepartment(Departments::PLANNER),
                'newbie' => $p->skill_level === '新人',       // 在籍1年未満＝既定表示の対象
                // 入社日（2026-10-17 baba「日付で見るは名前順じゃなくて歴順」）。空＝未入力。
                'hire' => optional($p->hire_date)->format('Y-m-d') ?? '',
            ])
            ->values();

        // コンテンツID → コンテンツ名（見出し用）
        $contentNames = Content::pluck('content_name', 'id');

        // カレンダーに並べる案件（上で拠点・状態を絞り込んだもの）を画面用の形に詰め替える。
        $cases = $projects
            ->map(function (Project $p) use ($today, $dirByProject, $fcByProject, $contentNames, $slotsByProject, $sharesByProject, $viewOffice) {
                $start = $p->start_date;
                $off = $start ? (int) $today->diffInDays($start, false) : 0;

                // 見出し＝コンテンツ名。複数選んであれば「A・B」と全部つなぐ（正本＝ProjectContentName）。
                $content = ProjectContentName::of($p, $contentNames);

                // 実施形態のコード。⚠ ここに判定を書かない。
                //   正本＝App\Support\ProjectFormats::countCode（cases.js の ECS_fmtCode と同じ規則）。
                //   未設定は空のまま＝勝手に「リアル」と決めない。
                $format = (string) ($p->format ?? '');
                $fmt = trim($format) === '' ? '' : \App\Support\ProjectFormats::countCode($format);

                // 決まっているD/SD（社員ID。未決は null）
                $decided = $dirByProject->get($p->id, []);

                return [
                    'id' => $p->id,
                    'off' => $off,
                    'name' => $p->project_name,
                    'client' => $p->client ?? '',
                    'content' => $content,
                    'scale' => $p->scale ?? '中型',
                    'format' => $format,
                    'fmt' => $fmt,
                    'dirId' => $decided['D']['id'] ?? null,    // D の社員ID（1名）
                    // ⚠ SDは複数可（2026-09-02 baba要望）。大型はコンテンツごとに2名いたりする。
                    'sdIds' => $decided['SD'] ?? [],           // SD の社員ID（複数可）
                    'fcIds' => $fcByProject->get($p->id, []),  // FC の社員ID（複数可）
                    'dStatus' => $decided['D']['status'] ?? null,
                    'sStatus' => $decided['sdStatus'] ?? null,
                    // アサイン表で「D枠を作る（イベプラ）」を押した案件＝**イベプラ待ち**（2026-09-28 baba要望）。
                    // ⚠ ねらい＝Dがまだ決まっていない案件のうち、「決めると先方に約束した案件」を
                    //   この画面で先に片づけられるようにする。判定の正本＝App\Support\AssignSlots。
                    'plannerWait' => AssignSlots::waitingForPlanner($slotsByProject[$p->id] ?? []),
                    // 案件の2行目に出す札（2026-11-17 小沼さん「埋まっていないとどきっとする」）。
                    // ヨミ＝Aヨミ・Bヨミ・Cヨミ（「確定」と空は出さない＝アサイン表と同じ決め）。
                    // 巻き取り＝「大阪が巻き取り」「大阪から巻き取り」。文字の正本＝App\Support\TakeoverTag。
                    'yomi' => in_array(trim((string) $p->yomi), ['', '確定'], true) ? '' : trim((string) $p->yomi),
                    'takeoverTag' => \App\Support\TakeoverTag::of($sharesByProject->get($p->id) ?? [], (string) ($p->office ?? ''), $viewOffice),
                    'dayType' => $p->date_type ?? '本番',
                    // 本番日か（空も本番あつかい）。人ごとの「D計」「SD」「D◯」は本番日だけ数える
                    // （2026-11-16 小沼さん決定：設営・リハ日まで数えると件数がふくらむ）。判定の正本＝EventCount::isMainDay。
                    'isMain' => EventCount::isMainDay($p->date_type),
                    // 同じ日・同じ会場・同じお客様の合言葉（無ければ null）。同じ人がかけもちしても件数は1件
                    // （2026-11-20 小沼さん決定）。正本＝App\Support\SameVenueKey。
                    'sameKey' => SameVenueKey::of(optional($start)->format('Y-m-d'), $p->client, $p->location),
                    'status' => $p->status ?? '',
                    'guests' => $p->guest_count,
                    'teams' => $p->team_count,
                    'repeat' => (bool) $p->is_repeat,
                    'evStart' => $p->event_start_time,
                    'evEnd' => $p->event_end_time,
                    'meet' => $p->start_time,
                    'leave' => $p->end_time,
                    'date' => optional($start)->format('Y-m-d'),  // 保存に使う実日付
                ];
            })
            ->values();

        // D/SD/FC 以外のロール（OP・MC等）でその日アサイン済みの社員（チップの色分け用）。
        // FCはこの画面で選べるので $fcByProject 側で扱い、ここでは二重に数えないよう除外する。
        // 形：日付(Y-m-d) => [ staff_id => [role, ...] ]
        // ※ 他拠点の案件で稼働している分も「その日は埋まっている」として数える（本人の予定なので拠点は問わない）。
        //   画面に出ている社員の分だけ渡す（見えない人の予定は使わないため）。
        // ⚠ $empBusyMain＝同じ並びで「その役割は本番日の案件か」（true/false）。
        //   件数（合計・前半・後半・計）は本番日だけ数える（2026-11-20 小沼さん決定：アサイン表と同じく
        //   当日運営だけ数える）。予定そのもの（マスの印・候補の色）は設営・リハ日も今までどおり出すので、
        //   $empBusy からは抜かず、印を別に渡す。判定の正本＝EventCount::isMainDay。
        $empBusy = [];
        $empBusyMain = [];
        $busyRows = Assignment::whereIn('staff_id', $employees->pluck('id')->all())
            ->whereNotIn('role', [AssignmentRole::D, AssignmentRole::SD, AssignmentRole::FC])
            ->where('status', '!=', 'キャンセル')->onLiveProject()   // キャンセル案件の日は空いている扱い（2026-10-21）
            ->whereDate('date', '>=', RecentWindow::from()->format('Y-m-d'))   // 3か月より前の予定は使わない
            ->get(['staff_id', 'date', 'role', 'project_id']);
        // $empBusyKey＝同じ並びで「同じ日・同じ会場・同じお客様」の合言葉（無ければ null・正本 SameVenueKey）。
        $empBusyKey = [];
        $busyProjects = Project::whereIn('id', $busyRows->pluck('project_id')->unique()->all())
            ->get(['id', 'date_type', 'client', 'location'])->keyBy('id');
        $busyRows->each(function ($a) use (&$empBusy, &$empBusyMain, &$empBusyKey, $busyProjects) {
            $key = Carbon::parse($a->date)->format('Y-m-d');
            $pr = $busyProjects->get($a->project_id);
            $empBusy[$key][$a->staff_id][] = $a->role;
            $empBusyMain[$key][$a->staff_id][] = EventCount::isMainDay($pr?->date_type);
            $empBusyKey[$key][$a->staff_id][] = $pr ? SameVenueKey::of($key, $pr->client, $pr->location) : null;
        });

        // D/SD/FC に入っているのに社員一覧に居ない人（＝スタッフや退職者）の名前。
        // ⚠ これが無いと画面が名前を見つけられず、`S-015` のようなIDがそのまま出る（2026-08-26 baba指摘）。
        //   例：アサイン表の取込で、Dやフロアの欄に書かれていた名前がスタッフ名簿の人と一致した場合。
        // 消さずに「名前（スタッフ）」と出す＝誰なのか分かるようにし、担当を外す判断ができるようにする。
        $otherIds = array_values(array_diff($keepIds, $employees->pluck('id')->all()));
        $others = Person::whereIn('id', $otherIds)
            ->get(['id', 'name', 'role'])
            ->mapWithKeys(fn (Person $p) => [$p->id => [
                'name' => $p->name,
                'surname' => $this->surname($p->name),
                'kind' => $p->role === 'staff' ? 'スタッフ' : '社員以外',
            ]]);

        // その日「お休み」の社員（2026-09-01 baba要望）。
        // ⚠ それまでこの画面は出勤可能日（shift_preferences）を**まったく見ていなかった**。
        //   休みの見た目（CSSの .c-dayoff / .dc-offwarn）だけがあって、中身が無い状態だった
        //   ＝休みの人がふつうに候補として並んでいた（babaの指摘どおり）。
        // 形： { "E-001": { "2026-9-6": true, ... }, ... }（画面のキーは "Y-M-D"・ゼロ埋めなし）
        // ⚠ お休み＝「NG」と「希望休」だけ。「未定（△）」は休みにしない（入れるかもしれないため）。
        $dayOff = [];
        ShiftPreference::query()
            ->whereIn('staff_id', $employees->pluck('id')->all())
            ->whereIn('availability', ['NG', '希望休'])
            ->get(['staff_id', 'date'])
            ->each(function (ShiftPreference $sp) use (&$dayOff) {
                if (! $sp->date) {
                    return;
                }
                $dayOff[$sp->staff_id][$sp->date->year.'-'.$sp->date->month.'-'.$sp->date->day] = true;
            });

        return view('assign_director', [
            'cases' => $cases,
            'employees' => $employees,
            'others' => $others,
            'empBusy' => $empBusy,
            'empBusyMain' => $empBusyMain,
            'empBusyKey' => $empBusyKey,
            'dayOff' => $dayOff,
            // 人ごとのメモ（2026-09-02 baba要望）。社員名を押したときのふきだしに出す。
            // 例：「10/3 大型入ってるからアサインしない」。正本＝App\Support\PersonNotes。
            'personNotes' => PersonNotes::forMany($employees->pluck('id')->all()),
            'officeScope' => $officeScope,   // 今絞っている拠点（null＝全拠点）。画面の注記に使う。
            // 「DBに社員がいるか」（拠点で絞る前）。絞った結果が0人でも見本データに戻らないようにするための旗。
            // ※ これが false のとき（DBが空の環境）だけ、画面は従来どおり見本(cases.js)を表示する。
            'usingDb' => Person::employees()->exists(),
        ]);
    }

    /**
     * 人ごと・その日ごとのメモを保存する（POST /assign-director/person-note）。2026-09-02 baba要望。
     *
     * ⚠ 日付は必須（2026-09-03 baba報告）。日付なしで持っていたときは
     *   **カレンダーの全部の日に同じメモが出て**しまい、かえって分からなくなった。
     * ⚠ 他人のメモも書ける＝これは「その人あての個人情報」ではなく、
     *   アサインを決めるための**業務のメモ**（できるポジション・NGペアと同じ扱い）。
     *   社員以上なら書ける（ルートの区画で社員以上に絞ってある）。
     */
    public function savePersonNote(Request $request)
    {
        $data = $request->validate([
            'person_id' => ['required', 'string', 'exists:people,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:'.PersonNotes::MAX],
        ], [], ['note' => 'メモ', 'date' => '日付']);

        $note = PersonNotes::put(
            $data['person_id'],
            $data['date'],
            $data['note'] ?? '',
            optional(\Illuminate\Support\Facades\Auth::user())->id
        );

        return response()->json(['ok' => true, 'note' => $note, 'date' => $data['date']]);
    }

    /**
     * D/SD の決定を保存する。
     * フォームは案件ごとに「D社員ID」「SD社員ID」を送る想定。
     * assignments を role='D' / 'SD' で、その案件×その人×開催日に1行ずつ保存する。
     * 外された（未定/なしに戻された）D・SDは削除する。
     *
     * 受け取る形：
     *   dir[<project_id>]  = <社員ID or 空>
     *   sd[<project_id>]   = <社員ID or 空>
     *   status             = '仮' or '確定'（既定: 仮）
     */
    public function save(Request $request)
    {
        $data = $request->validate([
            'dir' => ['nullable', 'array'],
            'dir.*' => ['nullable', 'string'],
            // ⚠ SDは複数可（2026-09-02 baba要望）＝案件ID => [社員ID, ...]。
            //   ⚠ 社員IDを1つだけ（文字列）で送ってくる呼び出しも受ける＝古い形で壊れないように。
            //     どちらで来ても、下で配列にそろえる。
            'sd' => ['nullable', 'array'],
            'fc' => ['nullable', 'array'],
            'fc.*' => ['nullable', 'array'],
            'fc.*.*' => ['nullable', 'string'],
            'status' => ['nullable', 'in:仮,確定'],
        ]);

        // 状態（仮／確定）は「送られてきたときだけ」使う。
        // ⚠ 既定を '仮' にして既存行にも書くと、確定済みのD・SD・FCがこの画面の保存で
        //   「仮」へ落ちてしまう（＝確定が壊れる）。null＝既存行の状態は変えない、
        //   新しく作る行だけ '仮' から始める、という扱いにする。
        $status = $data['status'] ?? null;
        $newStatus = $status ?? '仮';
        $dirs = $data['dir'] ?? [];
        $sds = $data['sd'] ?? [];
        $fcs = $data['fc'] ?? [];   // [案件ID => [社員ID, ...]]（FCは複数可）

        // 対象になる案件IDを集める（D・SD・FC のいずれかが送られてきた案件）
        $projectIds = collect(array_keys($dirs))
            ->merge(array_keys($sds))
            ->merge(array_keys($fcs))
            ->unique()
            ->values();

        // 拠点チェック＝自分が書き換えてよい案件だけに絞る（他拠点の案件は黙って除外し、
        // 件数だけ知らせる）。この画面は複数案件をまとめて保存するので、1件のせいで
        // 全部が止まらないように「弾く」のではなく「外す」形にしている。
        $targets = Project::whereIn('id', $projectIds)->get();
        $allowed = $targets->filter(fn (Project $p) => ProjectAccess::canEdit($p));
        $blocked = $targets->count() - $allowed->count();
        $projectIds = $allowed->pluck('id')->values();

        // 開催日を引く（assignments は日付必須）。日付の無い案件はスキップ。
        $startDates = $allowed->pluck('start_date', 'id');

        $saved = 0;
        $skipped = [];

        DB::transaction(function () use ($projectIds, $dirs, $sds, $fcs, $startDates, $status, $newStatus, &$saved, &$skipped) {
            foreach ($projectIds as $pid) {
                $start = $startDates[$pid] ?? null;
                if (! $start) {
                    $skipped[] = $pid;   // 開催日未設定の案件はDを保存できない
                    continue;
                }
                $date = Carbon::parse($start)->format('Y-m-d');

                // いま選ばれているD（1名）とSD（複数可）の社員ID（未定／なしは空）
                $dId = trim((string) ($dirs[$pid] ?? ''));
                // 🧪お試しスタッフはD・SDにしない（2026-12-17 小沼さん・外への知らせやカレンダー招待の宛先にならないように）。
                if (TrialStaff::isTrial($dId)) {
                    $dId = '';
                }
                // ⚠ 文字列1つでも配列でも受ける（古い形で呼ばれても壊れないように）。
                $rawSd = $sds[$pid] ?? [];
                $sIds = array_values(array_unique(array_filter(
                    array_map(fn ($x) => trim((string) $x), is_array($rawSd) ? $rawSd : [$rawSd]),
                    fn ($x) => $x !== '' && $x !== $dId && ! TrialStaff::isTrial($x)   // 同じ人をDとSDの両方にはしない・🧪お試しは外す
                )));
                $keep = array_values(array_filter(array_merge([$dId], $sIds), fn ($x) => $x !== ''));

                // 以前のD/SDで「今回は選ばれていない人」の行だけ消す（担当を外す操作を反映）。
                // ※ 日付は whereDate で「日付部分」だけ照合する（DB保存は 00:00:00 付きのため、
                //   文字列 'Y-m-d' の完全一致だと取りこぼして重複エラーになる）。
                Assignment::where('project_id', $pid)
                    ->whereDate('date', $date)
                    ->whereIn('role', [AssignmentRole::D, AssignmentRole::SD])
                    ->when($keep, fn ($q) => $q->whereNotIn('staff_id', $keep))
                    ->delete();

                // 選ばれたD/SDを保存。同じ案件×人×日が既にあれば role/status を更新するだけ。
                // ※ 既存行を探すときも whereDate で「日付部分」だけ照合する（DB保存は 00:00:00 付き。
                //   updateOrCreate は date を完全一致で探すため取りこぼし→新規作成→重複エラーになる）。
                // 役割と社員IDの組（Dは1名・SDは複数）。
                $pairs = [];
                if ($dId !== '') {
                    $pairs[] = [AssignmentRole::D, $dId];
                }
                foreach ($sIds as $sid) {
                    $pairs[] = [AssignmentRole::SD, $sid];
                }

                foreach ($pairs as [$role, $staffId]) {
                    $existing = Assignment::where('project_id', $pid)
                        ->where('staff_id', $staffId)
                        ->whereDate('date', $date)
                        ->first();
                    if ($existing) {
                        $existing->update(
                            ['role' => $role]
                            + ($status !== null ? ['status' => $status] : [])
                            + AssignmentStamp::forUpdate($existing, $status)
                        );
                    } else {
                        Assignment::create([
                            'project_id' => $pid,
                            'staff_id' => $staffId,
                            'date' => $date,
                            'role' => $role,
                            'status' => $newStatus,
                        ] + AssignmentStamp::forCreate($newStatus));
                    }
                    $saved++;
                }

                // 古い列（projects.director_id / sd_id）へ「写し」を書く＝移行①（2026-08-05 baba確定）。
                // 表示がまだ古い列を読んでいる画面（案件一覧・アサイン表など）に、
                // D決め画面で決めた担当がちゃんと出るようにするため。写しをやめるのは移行③。
                // ⚠ 古い列（projects.sd_id）は1人ぶんしか持てないので、**先頭のSDだけ**を写す。
                //   本当のSDは assignments 側（複数行）。写しを読んでいる画面は「1人目」を見ることになる。
                $projectModel = Project::find($pid);
                if ($projectModel) {
                    DirectorSync::mirrorToProject($projectModel, $dId ?: null, $sIds[0] ?? null);
                }

                // FC（複数可）を同期：いま選ばれているFC集合に揃える。
                // 集合に無い既存FCは削除し、有るものは作成／更新する。
                $fcIds = array_values(array_filter(
                    array_map(fn ($x) => trim((string) $x), (array) ($fcs[$pid] ?? [])),
                    fn ($x) => $x !== ''
                ));
                Assignment::where('project_id', $pid)
                    ->whereDate('date', $date)
                    ->where('role', AssignmentRole::FC)
                    ->when($fcIds, fn ($q) => $q->whereNotIn('staff_id', $fcIds))
                    ->delete();
                foreach ($fcIds as $sid) {
                    // 同じ人が同案件でD/SDに就いている場合は、その役割を優先（FCは付けない）。
                    // ⚠ SDは複数になったので、配列で見る（2026-09-02）。
                    if ($sid === $dId || in_array($sid, $sIds, true)) {
                        continue;
                    }
                    $existing = Assignment::where('project_id', $pid)
                        ->where('staff_id', $sid)
                        ->whereDate('date', $date)
                        ->first();
                    if ($existing) {
                        $existing->update(
                            ['role' => AssignmentRole::FC]
                            + ($status !== null ? ['status' => $status] : [])
                            + AssignmentStamp::forUpdate($existing, $status)
                        );
                    } else {
                        Assignment::create([
                            'project_id' => $pid,
                            'staff_id' => $sid,
                            'date' => $date,
                            'role' => AssignmentRole::FC,
                            'status' => $newStatus,
                        ] + AssignmentStamp::forCreate($newStatus));
                    }
                    $saved++;
                }
            }
        });

        // 状態を送っていないとき（＝既存の仮/確定をそのまま保つ）は文言も変える。
        $msg = $status === null
            ? "D／SD／FCの担当を {$saved} 件保存しました（すでに確定していた担当はそのまま確定のままです）。"
            : "D／SD／FCの担当を {$saved} 件、「{$status}」で保存しました。";
        if (! empty($skipped)) {
            $msg .= '（開催日が未設定の案件 ' . count($skipped) . ' 件は保存できませんでした）';
        }
        if ($blocked > 0) {
            $msg .= "（他の拠点の案件 {$blocked} 件は編集できないため保存していません）";
        }

        // ⚠ 都度保存（自動保存）からの呼び出しは、画面を作り直さずに返事だけ返す。
        //   （2026-09-02 baba要望「保存を押し忘れて消えた」＝押した瞬間に1案件ぶん送ってくる）
        //   ここで画面ごと返すと、担当を1つ押すたびにカレンダーが再読み込みされてしまう。
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'saved' => $saved,
                'skipped' => count($skipped),
                'blocked' => $blocked,
                'message' => $msg,
                'at' => now()->format('H:i'),
            ]);
        }

        // ⚠ 保存したら、**見ていた月へ戻す**（2026-09-02 baba報告）。
        //   これが無いと、保存のたびに既定の月へ飛ばされて「8月に戻っちゃう」ことになる。
        //   拠点の切替も持ち回す（管理者が拠点を選んで作業しているため）。
        $back = '/assign-director';
        $query = array_filter([
            'ym' => preg_match('/^\d{4}-\d{2}$/', (string) $request->input('ym')) ? $request->input('ym') : null,
            'office' => $request->input('office') ?: null,
        ]);
        if ($query) {
            $back .= '?'.http_build_query($query);
        }

        return redirect($back)->with('status', $msg);
    }

    /** 氏名から姓だけを取り出す（'田中 健一' → '田中'。全角/半角スペース対応）。 */
    private function surname(string $name): string
    {
        $parts = preg_split('/[\s\x{3000}]+/u', trim($name));

        return $parts[0] ?? $name;
    }
}
