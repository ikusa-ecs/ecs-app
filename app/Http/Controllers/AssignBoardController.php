<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\Content;
use App\Models\ContentRoleRequirement;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectShare;
use App\Models\ShiftPreference;
use App\Support\AssignmentRole;
use App\Support\AssignSlots;
use App\Support\DateChange;
use App\Support\Departments;
use App\Support\RepeatHistory;
use App\Support\RecentWindow;
use App\Support\AssignmentStamp;
use App\Support\DispatchRows;
use App\Support\EntryFeed;
use App\Support\Headcount;
use App\Support\LineGroupText;
use App\Support\RecruitAgainText;
use App\Support\Lodging;
use App\Support\OfficeCounts;
use App\Support\OfficePublish;
use App\Support\OfficeScope;
use App\Support\PositionTemplate;
use App\Support\ProjectAccess;
use App\Support\ProjectContentName;
use App\Support\ProjectSeries;
use App\Support\ShiftWish;
use App\Support\StaffOfficeReach;
use App\Support\ShareTags;
use App\Support\StayDayCheck;
use App\Support\RecruitStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * アサイン系の画面（/assign・/entries・/pickup）。
 *
 * スタッフ名の一覧（NAME_POOL の単一ソース）を DB（people のスタッフ）から渡す。
 *
 * さらに /assign（日別ボード）は、案件リストと「割当メンバー」を本物のデータにする：
 *   - 案件＝projects（今日〜BOARD_DAYS日先の本番・予備日）
 *   - 割当メンバー＝assignments（/project-assign・/assign-director で保存した実データ）
 * Blade は window.ECS_BOARD_CASES があればそれを使い、空なら従来の見本(cases.js)合成にフォールバックする。
 *
 * ※ 希望者カラム・今月件数・稼働可数はまだ見本（応募/カレンダー〇のデータ源は別途＝第3段）。
 */
class AssignBoardController extends Controller
{
    /**
     * 日別ボードに並べる日数（今日から何日先まで）＝**6週間**（2026-09-07 baba指示）。
     *
     * ⚠ この数字の正本はここ1か所だけ。以前は4か所（案件を集める所・希望を読む所・
     *   件数を数える所・画面の絞り込み）にバラバラに「21」と書いてあり、
     *   1つ直し忘れると「案件は出るのに希望者が出ない日がある」といった食い違いになる。
     *   画面（Blade）へも下の 'boardDays' で渡している＝画面にも数字を書かないこと。
     *
     * もともと21日（3週間）だったのは、この画面を「もうすぐ本番の日を詰める場所」と決めて
     * 遠い先は案件一覧で見る、という役割分担にしていたため。業務上の根拠ではなかったので、
     * 「もっと先まで見たい」という baba の指示で 42日 に広げた。
     * ⚠ 増やすほど重くなる（1日ぶんの列に、その日の希望者・空き・割当が全部載るため）。
     */
    private const BOARD_DAYS = 42;

    /** カレンダー表示（📅 空いている人）で先まで見せる日数。3か月ぶん。 */
    private const WISH_CALENDAR_DAYS = 92;

    /** 役割キー → ボード表示用のポジション名（assignments.role の値に対応）。 */
    private const POS_LABELS = [
        'D' => 'D', 'SD' => 'SD', 'MC' => 'MC', 'OP' => 'OP',
        'FC' => 'FC', 'CK' => 'CK', 'RP' => '受付', 'SP' => '軍師・サポーター',
    ];

    /** 主ポジションを選ぶ優先順（重要・経験者向けの役割を上に）。 */
    private const POS_PRIORITY = ['D', 'SD', 'MC', 'OP', 'SP', 'FC', 'RP', 'CK'];

    /** アサインボード（日別）/assign。案件＋割当メンバー＋希望者・稼働可・今月件数を DB から渡す。
     *  ?from=YYYY-MM-DD が来たら、その日を基準（先頭）に BOARD_DAYS 日分を表示する（既定＝今日）。 */
    /**
     * 稼働可/希望の一覧を作った結果の覚え書き（同じ問い合わせを2回しないため）。
     *
     * @var array<string, array{byDay: array<int, mixed>, hidden: array<int, int>}>
     */
    private array $availCache = [];

    public function assign(Request $request)
    {
        $anchor = $this->boardAnchor($request);
        $office = OfficeScope::filter($request);

        return view('assign', [
            'staffPool' => $this->staffPool($office),
            // 「名簿から追加…」に出す人（社員＋スタッフ）。DBが元＝架空の名前を出さない。
            'roster' => $this->rosterPeople($office),
            'boardCases' => $this->boardCases($anchor, $office),
            // キャンセルになった案件（2026-10-21 baba OK）。その日の欄の下にグレーで見るだけ。
            'boardCancelled' => $this->boardCancelled($anchor, $office),
            'boardAvail' => $this->boardAvail($anchor, $office), // off → その日に稼働可/希望のスタッフ一覧
            // 拠点がちがうので出していない人数（off → 人数）。
            // ⚠ 黙って消すと「終日〇を出したのに希望者に出てこない」になるので、理由を画面に出す。
            'boardAvailHidden' => $this->boardAvailHidden($anchor, $office),
            'boardMonth' => $this->boardMonthCount($anchor),  // 名前 → ボード期間のアサイン件数（上限バッジ用）
            'anchor' => $anchor->format('Y-m-d'),             // 画面の基準日（日付ピッカーの初期値・日付計算の起点）
            'roleOptions' => AssignmentRole::assignLabels(),   // ポジション編集プルダウンの選択肢（正本・SDも選べる＝2026-09-30）
            // 「登録が無くても、みんなできる」役割（2026-09-09 baba＝FC・CK）。自動アサインの判定に使う。
            // ⚠ 画面に役割名を直書きしない（正本＝AssignmentRole::ANYONE_CAN。月まとめ自動アサインも同じものを見る）。
            'anyoneRoles' => AssignmentRole::ANYONE_CAN,
            // 規模の並び（小さい順）と、案件規模が空のときの数え方。MCの規模別の判定に使う。
            // ⚠ 画面に規模名を書かない（正本＝RoleRequirementCsv::SCALES と ProjectScale）。
            'scaleOrder' => \App\Support\RoleRequirementCsv::SCALES,
            'scaleWhenBlank' => \App\Support\ProjectScale::UNSET_GOES_TO,
            'noteOptions' => $this->allNoteOptions(),          // 担当メモ入力の候補（軍師/サポ 等）
            'officeScope' => $office,                          // 今絞っている拠点（null＝全拠点）。注記に使う
            'usingDb' => Project::exists(),                    // DBに案件があるか（絞って0件でも見本に戻さない旗）
            // ⚠ 画面の絞り込みにも同じ日数を使う。画面に数字を書くと、ここと食い違って
            //   「案件は出るのに希望者が出ない」状態になる（2026-09-07）。
            'boardDays' => self::BOARD_DAYS,
            // 「📣 再募集の文章」の見出しと締め（2026-09-28）。正本＝App\Support\RecruitAgainText。
            'recruitHeader' => RecruitAgainText::HEADER,
            'recruitFooter' => RecruitAgainText::footer(),
            // 「🗑 まとめて削除」を出すか（2026-10-05・一時的）。Administratorだけ＋共通設定のスイッチ。
            'bulkDelete' => \App\Support\BoardBulkDelete::visibleFor($request->user()),
        ]);
    }

    /**
     * 1案件ぶんの「必要ポジションの空き枠」を取り直す（日別ボードでメンバーを足す・外したあとに画面が呼ぶ・2026-11-12）。
     * 返り値＝{ok, roles: ['OP','FC',…]}。⚠ 判定はカードを作るときと同じ autoSlotRoles（画面に判定を写さない）。
     */
    public function autoSlots(Request $request)
    {
        $project = Project::find((string) $request->query('id', ''));
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません。'], 404);
        }
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }

        $assigned = self::onePerPerson(
            // 🧪お試しスタッフは埋まった枠に数えない（2026-12-17 小沼さん）。
            Assignment::real()->where('project_id', $project->id)->where('status', '!=', 'キャンセル')
                ->get(['project_id', 'staff_id', 'date', 'role', 'status']),
            $project
        )->map(fn ($a) => ['roleCode' => (string) ($a->role ?? ''), 'status' => $a->status])->values()->all();

        $slots = AssignSlots::forProjects([$project->id])[$project->id] ?? [];

        return response()->json(['ok' => true, 'roles' => self::autoSlotRoles(
            $project,
            $assigned,
            DispatchRows::forProjects([$project->id])[$project->id] ?? [],
            $slots
        ), 'memoSlots' => self::memoSlots($slots)]);
    }

    /**
     * アサイン表で書いた枠（project_slots）のうち、日別ボードに出すもの（2026-12-03 小沼さん
     * 「備考に書かれていることは日別ボードにも出てほしくて、そこにアサインができる感じ」）。
     * ⚠ イベプラの印の枠（Dのイベプラ待ち）は出さない＝今までどおり赤い「空き D」で出る（D決めの画面が正本）。
     *
     * @return list<array{id:int, role:string, note:string, patrol:?int, remark:string}>
     */
    private static function memoSlots(array $slots): array
    {
        $out = [];
        foreach ($slots as $s) {
            // ⚠ 出さないのはイベプラの印だけ。派遣の印の枠（2026-12-10）は出して、頭に「派遣」と付ける。
            if ((string) ($s['placeholder'] ?? '') === AssignSlots::EVENT_PLANNER) {
                continue;
            }
            $out[] = [
                'id' => (int) $s['id'],
                'role' => (string) ($s['role'] ?? ''),
                'note' => (string) ($s['note'] ?? ''),
                'patrol' => $s['patrol'] ?? null,
                'remark' => (string) ($s['remark'] ?? ''),
                'mark' => (string) ($s['placeholder'] ?? ''),   // 「派遣」の印（無ければ空）
            ];
        }

        return $out;
    }

    /**
     * 必要ポジションの空き枠を役割コードの並びで返す。正本＝AssignSlots::autoSlots（アサイン表と同じ入力＝運営人数を超えない・D/SDは出さない）。
     *
     * @param  array<int, array<string, mixed>>  $assigned  roleCode・status を持つメンバー（人ごとに1行）
     * @return list<string>
     */
    private static function autoSlotRoles(Project $p, array $assigned, array $dispatches, array $slots): array
    {
        return array_column(
            AssignSlots::autoSlots(PositionTemplate::of($p), $assigned, $dispatches, $slots, (int) ($p->required_count ?? 0)),
            'role'
        );
    }

    /**
     * アサインを人ごとに1行にまとめる（2日以上の案件は同じ人の行が日数ぶんあるため・2026-09-07）。
     * 残す1行＝その案件の開催日の行を優先、次に「確定」を優先。
     */
    private static function onePerPerson(Collection $rows, Project $p): Collection
    {
        $startDate = $p->start_date?->format('Y-m-d');

        return $rows
            ->sortBy(fn ($a) => [
                (optional($a->date)->format('Y-m-d') === $startDate) ? 0 : 1,
                ($a->status === '確定') ? 0 : 1,
                optional($a->date)->format('Y-m-d') ?? '9999-12-31',
            ])
            ->unique('staff_id');
    }

    /** 表示の基準日。?from=YYYY-MM-DD が正しい日付ならその日、無ければ今日。 */
    private function boardAnchor(Request $request): Carbon
    {
        $from = (string) $request->query('from', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $from)->startOfDay();
            } catch (\Throwable $e) {
                // 不正な日付は今日に倒す
            }
        }

        return Carbon::today();
    }

    /**
     * エントリー一覧 /entries。案件＋応募者（applications）を DB から渡す。
     *
     * タブは4つ＝案件ごと／月ごと／空いている人／**新着（来た順）**。
     * ⚠ 新着タブは 2026-09-10 に独立画面 `/entry-feed` から引っ越してきたもの
     *   （サイドメニューが長くなったため・baba要望）。中身の正本＝`App\Support\EntryFeed`。
     *   古いURLは `/entries?view=feed` へ転送している。
     */
    public function entries(Request $request)
    {
        $office = OfficeScope::filter($request);

        // 新着タブ（来た順）。絞り込みはURLで受け取る（days＝直近何日／extra＝追加案件のみ／new＝新人のみ）。
        $feedDays = EntryFeed::normalizeDays($request->query('days', EntryFeed::DEFAULT_DAYS));
        $feedOnlyExtra = $request->boolean('extra');
        $feedOnlyNew = $request->boolean('new');
        $feed = EntryFeed::build($office, $feedOnlyExtra, $feedOnlyNew, $feedDays);

        return view('entries', [
            'staffPool' => $this->staffPool($office),
            'entriesCases' => $this->entriesCases($office),
            // カレンダー表示（📅 空いている人）用＝日付ごとの「終日〇を出している人」。
            'wishCalendar' => $this->wishCalendar($office),
            'wishCalendarDays' => self::WISH_CALENDAR_DAYS,
            'officeScope' => $office,
            'usingDb' => Project::exists(),
            // 🆕 新着（来た順）タブ
            'feedRows' => $feed['rows'],
            'feedNewCount' => $feed['newCount'],
            'feedTodoCount' => $feed['todoCount'],
            'feedDays' => $feedDays,
            'feedOnlyExtra' => $feedOnlyExtra,
            'feedOnlyNew' => $feedOnlyNew,
        ]);
    }

    /**
     * エントリー一覧の「📅 空いている人」カレンダー用（2026-09-03 baba要望
     * 「カレンダーを見れば終日〇の人の名前が載っている、が理想」）。
     *
     * 返り値＝ 'Y-m-d' => [ ['id','name','lv','pos','st'], ... ]
     *   st ＝ 'asg'（その日すでにアサイン済み）／'ent'（エントリー済み・まだアサインされていない）／''（まだ何も）
     *
     * ⚠ 出す人の決まりは日別ボードの希望者カラムと同じにそろえる。ずれると
     *   「ボードには出るのにカレンダーには出ない」で混乱する。
     *   ・スタッフだけ（社員はふだんイベントに出ないので出さない）
     *   ・退職・無効にした人は出さない
     *   ・拠点で絞って見ているときは自拠点だけ（事務所が未設定の人は東京で見たときに出る）
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function wishCalendar(?string $office = null): array
    {
        $from = Carbon::today();
        $to = $from->copy()->addDays(self::WISH_CALENDAR_DAYS);

        $byDay = ShiftWish::okStaffByDay($from->format('Y-m-d'), $to->format('Y-m-d'));
        if (! $byDay) {
            return [];
        }

        $ids = collect($byDay)->flatten()->unique()->values()->all();

        // 出してよい人（スタッフ・在籍中・拠点）。ここで一度に絞る。
        $allowed = OfficeScope::applyToPeople(Person::staff(), $office)
            ->whereIn('id', $ids)
            ->where(fn ($q) => $q->where('active', true)->orWhereNull('active'))
            ->with('roleEligibilities:staff_id,position')
            ->get()
            ->keyBy('id');

        if ($allowed->isEmpty()) {
            return [];
        }

        // その日すでにアサインされている人（キャンセル以外）。キャンセルになった案件は「入っている」にしない（2026-10-21）。
        $asg = Assignment::whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->where('status', '!=', 'キャンセル')->onLiveProject()
            ->get(['staff_id', 'date'])
            ->groupBy(fn ($a) => Carbon::parse($a->date)->format('Y-m-d'))
            ->map(fn ($rows) => array_flip($rows->pluck('staff_id')->all()))
            ->all();

        // その日の案件にエントリー（応募）している人。
        $projectDay = Project::whereNotNull('start_date')
            ->whereBetween('start_date', [$from->format('Y-m-d'), $to->format('Y-m-d').' 23:59:59'])
            ->notCancelled()->needsAssign()
            ->pluck('start_date', 'id')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->all();

        $ent = [];
        if ($projectDay) {
            foreach (Application::whereIn('project_id', array_keys($projectDay))->get(['project_id', 'staff_id']) as $a) {
                $ent[$projectDay[$a->project_id]][$a->staff_id] = true;
            }
        }

        $out = [];
        foreach ($byDay as $day => $staffIds) {
            foreach (array_unique($staffIds) as $sid) {
                $person = $allowed->get($sid);
                if (! $person) {
                    continue;   // 社員・退職者・他拠点
                }
                $out[$day][] = [
                    'id' => $sid,
                    'name' => $person->name ?? $sid,
                    'lv' => $this->lvCode($person->skill_level),
                    'pos' => $this->primaryPos($person),
                    'st' => isset($asg[$day][$sid]) ? 'asg' : (isset($ent[$day][$sid]) ? 'ent' : ''),
                ];
            }
            if (isset($out[$day])) {
                // まだ何も決まっていない人を先に＝声を掛けられる人が上に来る。
                usort($out[$day], fn ($a, $b) => [$a['st'] === '' ? 0 : 1, $a['name']] <=> [$b['st'] === '' ? 0 : 1, $b['name']]);
            }
        }

        return $out;
    }

    /** ピックアップ /pickup。案件＋候補者（応募＋当日稼働可）＋現メンバーを DB から渡す。 */
    public function pickup(Request $request)
    {
        $office = OfficeScope::filter($request);

        return view('pickup', [
            'staffPool' => $this->staffPool($office),
            'pickupCases' => $this->pickupCases($office),
            'roleOptions' => AssignmentRole::assignLabels(),     // 担当役割プルダウンの選択肢（正本・SDも選べる＝2026-09-30）
            'noteOptions' => $this->allNoteOptions(),            // 担当メモ入力の候補（軍師/サポ 等）
            'officeScope' => $office,
            'usingDb' => Project::exists(),
        ]);
    }

    /**
     * ピックアップのメンバーを DB（assignments）へ保存する。
     * 「いま画面にいるメンバー」で、その案件×開催日 を上書きする（外した人は削除）。
     * project-assign の save() と同じ“上書き”の考え方。担当メモ・巡回数も一緒に保存する。
     */
    public function pickupSave(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string'],
            'members' => ['nullable', 'array'],
            'members.*.staff_id' => ['required', 'string'],
            'members.*.role' => ['nullable', 'string'],
            'members.*.role2' => ['nullable', 'string'],
            'members.*.note' => ['nullable', 'string'],
            'members.*.patrol' => ['nullable'],
            'members.*.remark' => ['nullable', 'string'],
            'members.*.status' => ['nullable', 'in:仮,確定'],
        ]);

        $project = Project::find($data['project_id']);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません。'], 404);
        }
        // 拠点チェック（保存の入口で必ず通す）＝他拠点の案件をURL直打ちで書き換えられないようにする。
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }
        if (! $project->start_date) {
            return response()->json(['ok' => false, 'message' => 'この案件は開催日が未設定です。先に案件登録で日付を入れてください。'], 422);
        }

        $date = $project->start_date->format('Y-m-d');
        $members = $data['members'] ?? [];
        $memberIds = collect($members)->pluck('staff_id')->filter()->unique()->values()->all();

        DB::transaction(function () use ($project, $date, $members, $memberIds) {
            // 日付部分だけで照合して消す（date キャストの時刻付き保存対策。save()と同じ）。
            //
            // ⚠ 消すのは「この画面が扱う人」の行だけにする（手動アサイン画面と同じ案A・2026-08-06 確定）。
            //    以前はその案件×その日を無条件で全部消していたため、D決め画面で決めた社員の行
            //    （D/SD/FC）まで消えて「ピックアップを保存したらDが消える」事故になっていた。
            //    ＝スタッフの行（＋今回送られてきた人の行）だけを消してから作り直す。
            Assignment::where('project_id', $project->id)
                ->whereDate('date', $date)
                ->where(function ($q) use ($memberIds) {
                    $q->whereIn('staff_id', Person::staff()->select('id'));
                    if ($memberIds) {
                        $q->orWhereIn('staff_id', $memberIds);
                    }
                })
                ->delete();

            $seen = [];
            foreach ($members as $m) {
                $sid = $m['staff_id'];
                if (isset($seen[$sid])) {
                    continue;   // 同じ人の重複は1回だけ
                }
                $seen[$sid] = true;

                $note = trim((string) ($m['note'] ?? ''));
                $patrolRaw = $m['patrol'] ?? null;
                $remark = trim((string) ($m['remark'] ?? ''));
                $status = ($m['status'] ?? '仮') === '確定' ? '確定' : '仮';
                Assignment::create([
                    'project_id' => $project->id,
                    'staff_id' => $sid,
                    'date' => $date,
                    'role' => AssignmentRole::isValid($m['role'] ?? null) ? $m['role'] : '',
                    'role2' => AssignmentRole::isValid($m['role2'] ?? null) ? $m['role2'] : null,
                    'note' => $note === '' ? null : mb_substr($note, 0, 100),
                    'patrol' => (is_numeric($patrolRaw) && (int) $patrolRaw >= 0) ? (int) $patrolRaw : null,
                    'remark' => $remark === '' ? null : mb_substr($remark, 0, 200),
                    'status' => $status,
                ] + AssignmentStamp::forCreate($status));
            }
            // まとめて消したぶんは Assignment の見張りを通らない＝Dを外したとき用に、ここで写しの合わせ直しを予約する。
            \App\Support\DirectorSync::queueRefresh($project->id);
        });

        return response()->json(['ok' => true, 'count' => count($members), 'date' => $date]);
    }

    /**
     * スタッフ名の一覧（経験回数の多い順）。NAME_POOL の単一ソース。
     * 拠点で絞るときは自拠点のスタッフだけ（$office が null なら全拠点）。
     *
     * @return list<string>
     */
    private function staffPool(?string $office = null): array
    {
        return OfficeScope::applyToPeople(Person::staff(), $office)
            ->orderByDesc('experience_count')
            ->pluck('name')
            ->all();
    }

    /**
     * 日別ボードの「名簿から追加…」プルダウンに出す人（社員＋スタッフ）。
     *
     * ⚠ 以前ここは凍結モック /ecs/data/people.js の ECS_PEOPLE をそのまま並べていた
     *   （2026-08-24 に発見）。画面には架空の名前が出るのに、選ぶと「その架空の人のID」で
     *   本物のアサインが保存される。ECSが自動で振る社員番号も E-001 形式なので、
     *   実在する別人のアサインが作られる＝人の取り違えが起きる状態だった。
     *
     * 並びは五十音順（ふりがな）。拠点で絞っているときはその拠点の人だけ。
     *
     * @return list<array<string, mixed>>
     */
    private function rosterPeople(?string $office = null): array
    {
        // 区分（新人/中堅/ベテラン）は画面のバッジ用のコードに直す。
        $lvCode = ['新人' => 'new', '中堅' => 'mid', 'ベテラン' => 'vet'];

        // ⚠ 社員は拠点で絞らない＝他拠点の社員も入れられる（新入社員が東京で研修に入るなど・2026-09-29 baba要望）。
        //   スタッフは今までどおり、いま見ている拠点の人だけ。
        //   （全拠点表示＝$office が空のときは、もともと全員）
        $query = Person::query();
        if ($office) {
            $query->where(fn ($w) => $w->where('role', 'employee')
                ->orWhere(fn ($s) => OfficeScope::applyToPeople($s, $office)));
        }

        return $query
            ->where('active', true)   // 退職した人は候補に出さない
            ->byKana()
            ->with('roleEligibilities')
            ->get()
            ->map(function (Person $p) use ($lvCode, $office) {
                // できるポジション → {D:true, OP:false, ...}（スタッフ名簿と同じ形）
                $can = $p->roleEligibilities->pluck('position')->all();
                $pos = [];
                foreach (AssignmentRole::POSITIONS as $k) {
                    $pos[$k] = in_array($k, $can, true);
                }

                $lv = $lvCode[$p->skill_level ?? ''] ?? '';
                // 拠点が空の人は東京あつかい（OfficeScope と同じ決まり）。
                $pOffice = ($p->office ?? '') !== '' ? $p->office : OfficeScope::DEFAULT_OFFICE;

                return [
                    // 他拠点の社員＝選ぶ画面で下にまとめて拠点名を添える。
                    'office' => $pOffice,
                    'otherOffice' => $office && $pOffice !== $office,
                    'id' => $p->id,
                    'name' => $p->name,
                    'role' => $p->role,                 // employee / staff
                    'lv' => $lv,                        // new / mid / vet（空＝入社日未入力）
                    'lvLabel' => $p->skill_level ?? '—',
                    'pos' => $pos,
                    // Dの経験があるコンテンツ（社員のとき D か FC かの既定を決めるのに使う）
                    'dexp' => $p->director_contents ?? [],
                    // 社員の追加で「イベプラを上・その中は歴順（入社日の古い順）」に並べる（2026-11-04 小沼さん）。
                    // イベプラかどうかは兼務も含める（D決めと同じ hasDepartment）。入社日が空＝未入力（イベプラの中で最後）。
                    'planner' => $p->role === 'employee' && $p->hasDepartment(Departments::PLANNER),
                    'hire' => $p->role === 'employee' ? (optional($p->hire_date)->format('Y-m-d') ?? '') : '',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * ボードの期間にあるキャンセル案件と、入っていた人（2026-10-21 baba OK）。
     *
     * 入っていた人は消さずに残してある（8cbafa5）＝別の案件へお引越ししてもらうときの参考に見せる。
     * ⚠ 見るだけ。カードにはしない＝人を足したり確定にしたりできないようにする。
     * ⚠ 出す場所は**その日の欄の中**（2026-10-21 baba「一番下だとわからないから同じ日に出して」）。画面のJSの render が off で振り分ける。
     * ⚠ 拠点・巻き取り・アサイン不要の絞り方は boardCases と同じにそろえる（キャンセルかどうかだけ逆）。
     *
     * @return list<array{id: mixed, date: string, name: string, client: string, members: list<string>}>
     */
    private function boardCancelled(Carbon $anchor, ?string $office = null): array
    {
        $projects = OfficeScope::hideTakenOver(
            OfficeScope::applyToProjects(Project::query(), $office),
            $office,
            true
        )
            ->where('is_cancelled', true)->needsAssign()
            ->whereNotNull('start_date')
            ->whereDate('start_date', '>=', $anchor->format('Y-m-d'))
            ->whereDate('start_date', '<=', $anchor->copy()->addDays(self::BOARD_DAYS)->format('Y-m-d'))
            ->orderBy('start_date')
            ->get()
            ->filter(fn (Project $p) => $p->status !== '下書き')
            ->values();

        if ($projects->isEmpty()) {
            return [];
        }

        $assignments = Assignment::whereIn('project_id', $projects->pluck('id'))
            ->where('status', '!=', 'キャンセル')
            ->get(['project_id', 'staff_id', 'role']);
        $names = Person::whereIn('id', $assignments->pluck('staff_id')->unique())->pluck('name', 'id');
        $byProject = $assignments->groupBy('project_id');
        $week = ['日', '月', '火', '水', '木', '金', '土'];

        return $projects->map(function (Project $p) use ($byProject, $names, $week, $anchor) {
            $members = ($byProject->get($p->id) ?? collect())
                ->unique('staff_id')
                ->map(fn ($a) => ($names[$a->staff_id] ?? $a->staff_id)
                    .'（'.(self::POS_LABELS[$a->role] ?? ($a->role ?: '—')).'）')
                ->values()->all();

            return [
                'id' => $p->id,
                'off' => $this->offDays($p->start_date, $anchor),   // どの日の欄に出すか（カードと同じ数え方）
                'date' => $p->start_date->format('n/j').'（'.$week[$p->start_date->dayOfWeek].'）',
                'name' => (string) $p->project_name,
                'client' => (string) ($p->client ?? ''),
                'members' => $members,
            ];
        })->all();
    }

    /**
     * ボード用の案件データ（割当メンバー込み）を DB から組み立てる。
     * Blade の前処理済みの形（id/off/name/.../assigned）に合わせて返す。
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function boardCases(Carbon $anchor, ?string $office = null): Collection
    {
        // ボード対象＝完了/下書きでなく、開催日があり、基準日〜BOARD_DAYS日先の案件。
        // 拠点で絞るときは「登録拠点がその拠点」＋「その拠点に共有された案件」（案件一覧と同じ）。
        // ⚠ ただし**ほかの拠点に巻き取られた案件は出さない**（2026-09-16 baba要望）。
        //   巻き取り＝相手の拠点が運営する＝こちらは人を入れないので、並んでいると邪魔になる。
        //   ⚠ 消すのはこの画面（と公開ボード）だけ。案件一覧には残す＝「解除」の入口が要るため。
        //   ⚠ 「登録した拠点からも人を出す」印が付いた巻き取りは、登録した拠点にも出す（2026-09-30 baba要望）。
        $projects = OfficeScope::hideTakenOver(
            OfficeScope::applyToProjects(Project::query(), $office),
            $office,
            true
        )
            ->notCancelled()   // キャンセルになった案件は並べない（2026-08-26）
            // 「アサイン不要」でも、もう人（D・SD・アサイン）が入っている案件・ヘルプや巻き取りで受け取った案件は並べる（2026-12-17 小沼さん）。
            ->needsAssignOrStaffed($office)
            // ⚠ 2026-10-09：並べる期間（基準日〜BOARD_DAYS日先）だけをDBから読む（過去の取込で何千件にもなるため）。
            //   下の filter と同じ範囲＝表示は変わらない。
            ->whereNotNull('start_date')
            ->whereDate('start_date', '>=', $anchor->format('Y-m-d'))
            ->whereDate('start_date', '<=', $anchor->copy()->addDays(self::BOARD_DAYS)->format('Y-m-d'))
            ->orderBy('start_date')
            ->get()
            ->filter(fn (Project $p) => $p->start_date && ! in_array($p->status, ['完了', '下書き'], true))
            ->map(fn (Project $p) => [$p, $this->offDays($p->start_date, $anchor)])
            ->filter(fn (array $pair) => $pair[1] >= 0 && $pair[1] <= self::BOARD_DAYS)
            ->values();

        if ($projects->isEmpty()) {
            return collect();
        }

        $projectIds = $projects->map(fn (array $pair) => $pair[0]->id);

        // 日付が変わった案件の印（7日間・2026-10-26）。正本＝App\Support\DateChange。
        $dateChanges = DateChange::forProjects($projectIds->all());
        // リピート案件の「前回」（誰がアサインされたか）。正本＝App\Support\RepeatHistory。
        $repeatPrev = RepeatHistory::forProjects($projects->map(fn (array $pair) => $pair[0]));

        // この案件群の割当（キャンセル以外）。
        // ⚠ date も引く。アサインは「案件×人×日」で1行なので、2日以上の案件では
        //   同じ人の行が日数ぶんある。下で人ごとに1行へまとめるのに使う（2026-09-07）。
        $assignments = Assignment::whereIn('project_id', $projectIds)
            ->where('status', '!=', 'キャンセル')
            ->get(['project_id', 'staff_id', 'date', 'role', 'role2', 'status', 'note', 'patrol', 'remark']);

        // この案件群への応募（applications）＝希望者カラムの元。note＝本人が応募時に書いた一言。
        $apps = Application::whereIn('project_id', $projectIds)->get(['project_id', 'staff_id', 'note']);

        // 派遣依頼（2026-09-03）。⚠ それまで「＋派遣」は画面の中だけで、読み込み直すと消えていた。
        //   一覧は /dispatch-list。ここではメンバー欄に出すために読む。
        // ⚠ 2026-09-16、読み方と見せ方を App\Support\DispatchRows に集めた
        //   （アサイン表・案件別アサイン・ピックアップにも同じものを出すため）。
        $dispatchesByProject = DispatchRows::forProjects($projectIds);
        // アサイン表で手で作った枠（project_slots）。必要ポジションの空き枠を数えるときに「埋まった分」に入れる
        // （アサイン表と同じ数え方にするため・2026-11-12）。
        $slotsByProject = AssignSlots::forProjects($projectIds);

        // 拠点間の関わり（ヘルプ／巻き取り）。2026-09-18 baba要望
        // 「他拠点からの巻き取りとかヘルプのときはそれもわかるようにしてほしい」。
        // ⚠ 案件は複製しない作りなので、札を出さないと自拠点の案件と見分けが付かない。
        $sharesByProject = ProjectShare::whereIn('project_id', $projectIds)->get()->groupBy('project_id');

        // 関係する人（名前・区分・できる役割）をまとめて引く。
        $people = $this->peopleWithPos(
            $assignments->pluck('staff_id')->merge($apps->pluck('staff_id'))->unique()->all()
        );

        $assignedByProject = $assignments->groupBy('project_id');
        $appsByProject = $apps->groupBy('project_id');

        // コンテンツ台帳（ID → 名前）。未登録の判定と、LINEのコピー文のコンテンツ名に使う。
        // ⚠ ここで1回だけ引く。案件ごとに引くと案件の数だけ問い合わせが増える。
        $contentMaster = Content::pluck('content_name', 'id')->all();
        $validContentIds = array_keys($contentMaster);

        // 前泊の前日・後泊の翌日が×の人（2026-10-14・FBシート No.23）。正本＝App\Support\StayDayCheck。
        $stayNg = StayDayCheck::map($projects->map(fn ($pair) => $pair[0])->all());

        // 連日イベント・リハ日つきの案件（2026-10-16 baba要望＝日別ボードでも複数日程と分かるように）。
        // ⚠ 日の一覧の正本＝ProjectSeries::daysFor（ボードの期間の外の日も入る）。
        $groupDays = collect(ProjectSeries::daysFor($projects->map(fn ($pair) => $pair[0])->all()))
            ->filter(fn ($rows) => count($rows) > 1)->all();

        return $projects->map(function (array $pair) use ($assignedByProject, $appsByProject, $people, $validContentIds, $contentMaster, $dispatchesByProject, $slotsByProject, $sharesByProject, $office, $stayNg, $groupDays, $repeatPrev, $dateChanges) {
            // ⚠ $repeatPrev と $dateChanges は、ここ（use）に書き忘れると**エラーにならずに空になる**。
            //   実際に 2026-10-26〜11-16 のあいだ、日別ボードに「🔁 前回」「📅 日付が変わりました」が出ていなかった。
            [$p, $off] = $pair;

            // ひもづくコンテンツがマスタに1つも無い＝「コンテンツ未登録」（案件名で代用表示＋印を出す）。
            $cids = is_array($p->content_ids) ? $p->content_ids : [];
            $contentMissing = empty($cids) || empty(array_intersect($cids, $validContentIds));

            // 割当メンバー（assignments → 表示用 {name, lv, pos, type}）。
            //
            // ⚠⚠ 人ごとに1行にまとめる（2026-09-07 baba報告「自動アサインを押すと重複する」）。
            //   アサインは「案件×人×日」で1行なので、**2日以上の案件では同じ人の行が日数ぶん**ある。
            //   まとめずに並べていたため、カードのメンバー欄に同じ人が2回・3回出て、
            //   充足数（filled）も水増しされていた。
            //   ⚠ 残す1行の決め方＝**その案件の開催日（カードの日）の行を優先**、次に「確定」を優先。
            //     日によって役割が違うときは、開催日の役割が出る（カードはその日のものなので）。
            //   ⚠ 希望者（applicants）側は前から unique('staff_id') 済み。ここだけ抜けていた。
            // 拠点ごとの必要人数（2026-10-09・正本＝App\Support\OfficeCounts）。
            // 見ている拠点の数が入っていれば、必要人数も「埋まった数」もその拠点の分だけで数える（A案）。
            $shares = $sharesByProject->get($p->id, collect());
            $splitCounts = OfficeCounts::of($p, $shares);
            $splitNeed = OfficeCounts::needFor($p, $office, $shares);

            $assigned = self::onePerPerson($assignedByProject->get($p->id) ?? collect(), $p)
                ->map(function ($a) use ($people, $splitNeed, $office) {
                    $person = $people->get($a->staff_id);

                    return [
                        'name' => $person->name ?? $a->staff_id,
                        'id' => $a->staff_id,          // ポジション編集の保存に使う（案件×人）
                        // 拠点ごとに人数を分けた案件で、見ている拠点の人か（false＝数に入れない・カードでは薄く出す）。
                        // 🧪お試しスタッフも false＝行は出すが人数に数えない（画面の filledOf も here で数える・2026-12-17 小沼さん）。
                        'here' => ! \App\Support\TrialStaff::isTrial((string) $a->staff_id)
                            && ($splitNeed === null || OfficeCounts::personIs($person, (string) $office)),
                        'office' => (string) (($person->office ?? '') ?: OfficeScope::DEFAULT_OFFICE),
                        'lv' => '-',   // 経験レベルは希望者カラム用。メンバー行では未表示。
                        'pos' => self::POS_LABELS[$a->role] ?? ($a->role ?: '—'),
                        'roleCode' => $a->role ?: '',  // 保存用の役割コード（プルダウンの初期選択）
                        'roleCode2' => $a->role2 ?: '', // 兼任（サブ役割）
                        'note' => $a->note ?? '',      // 担当メモ（軍師/サポ 等）
                        'patrol' => $a->patrol,        // 巡回数（数値／null）
                        'remark' => $a->remark ?? '',  // 備考（一言・自由記入）
                        'status' => $a->status,        // 仮/確定（保存時に維持する）
                        'type' => ($person && $person->role === 'employee') ? 'emp' : 'staff',
                    ];
                })
                ->values()
                ->all();

            // 応募者（applications → 希望者カラム用 {name, lv, pos}）。cal は画面側で当日の稼働可と突合。
            // 見ている拠点の応募者だけ（2026-11-02 小沼さん「ヘルプで複数拠点に募集しても、自拠点の箇所には自拠点だけ」）。
            // ⚠ すでにこの案件に入っている人は他拠点でも残す（エントリー一覧と同じ決まり・正本 OfficeScope::personIn）。
            // ＋東北の案件を東北で見ているときは、東京のスタッフの応募も出す（2026-11-20・正本 StaffOfficeReach::applicantShown）。
            $memberIds = ($assignedByProject->get($p->id) ?? collect())->pluck('staff_id')->all();
            $applicants = ($appsByProject->get($p->id) ?? collect())
                ->unique('staff_id')
                ->filter(fn ($a) => in_array($a->staff_id, $memberIds, true) || StaffOfficeReach::applicantShown($people->get($a->staff_id), $office, $p))
                ->values()
                ->map(function ($a) use ($people) {
                    $sid = $a->staff_id;
                    $person = $people->get($sid);

                    return [
                        'id' => $sid,                                   // DB保存に使う（希望者→メンバー化）
                        'name' => $person->name ?? $sid,
                        'lv' => $this->lvCode(optional($person)->skill_level),
                        'pos' => $this->primaryPos($person),
                        'roleCode' => $this->primaryPosCode($person),   // 担当役割の初期値
                        'roles' => $this->posCodes($person),            // できる役割ぜんぶ（自動アサインが使う）
                        // 社員かどうか（2026-09-03 baba要望）。
                        // ⚠ 社員は「基本イベントには出ない」ので、希望者カラムでは**たたんで**出す。
                        //   スタッフと混ざって並ぶと、声を掛ける相手を探すのに邪魔になる。
                        'emp' => (optional($person)->role === 'employee'),
                        // MCとして入れる上限の規模（2026-09-09）。空＝制限なし。判定の正本＝App\Support\RoleScale。
                        'mcMax' => (string) (optional($person)->mc_max_scale ?? ''),
                        // 本人が応募時に書いた一言。アサインする人に見えないと意味がないので渡す（2026-08-21 baba）。
                        'note' => (string) ($a->note ?? ''),
                    ];
                })->all();

            // tags（「連勤/設営/前泊/日目」を含めると Blade 側で色分けされる）。
            $tags = [];
            if (($p->date_type ?? '本番') !== '本番') {
                $tags[] = $p->date_type;
            }
            // ⚠ ここに判定を書かない。正本＝App\Support\Lodging::hasPreStay。
            //   文字を探すだけだと「前後泊あり」が前泊なし扱いになる（2026-09-18 に直した）。
            if (Lodging::hasPreStay($p->lodging)) {
                $tags[] = '前泊';
            }
            // 前回があるときは「🔁 前回 ◯/◯」の札が出るので、ここでは足さない（同じことを2つ並べない）。
            if ($p->is_repeat && ! isset($repeatPrev[(string) $p->id])) {
                $tags[] = 'リピート';
            }

            $state = $this->boardState($p);
            $salesOwners = is_array($p->sales_owners) ? $p->sales_owners : [];

            // 「自分の案件」印＝営業担当かディレクターが自分かどうか。
            // ⚠ 以前は in_array('baba', ...) と名前を直書きしていたため、誰がログインしても
            //   baba さんの案件だけに印が付いていた（2026-08-24 修正）。
            $myName = trim((string) (Auth::user()->name ?? ''));
            $mine = $myName !== ''
                && (in_array($myName, $salesOwners, true) || ($p->director_id ?? '') === (Auth::id() ?? '~'));

            return [
                'id' => $p->id,
                'off' => $off,
                'name' => $p->project_name,
                'contentMissing' => $contentMissing,
                'client' => $p->client ?? '',
                'note' => $p->note ?? '',   // 案件の備考（見落とし防止でカードに出す）
                'cat' => $p->site_category ?: '通常',
                'need' => $splitNeed ?? ($p->required_count ?? 0),
                // 拠点ごとの必要人数（2026-10-09）。split＝{拠点: 人数}／splitOffices＝直せる拠点（2つ以上のときだけ欄を出す）。
                // ⚠ 派遣は登録した拠点の分として数える（dispatchHere）。画面のJSの filledOf も同じ決まり。
                'split' => (object) $splitCounts,
                'splitOffices' => OfficeCounts::offices($p, $shares),
                'splitOn' => $splitNeed !== null,
                'dispatchHere' => $splitNeed === null || OfficeCounts::dispatchCountsFor($p, (string) $office),
                'needTotal' => $p->required_count ?? 0,
                // IKUSAの添え書き（2026-09-18）。正本＝App\Support\Headcount::ikusaNote
                'needIkusaNote' => Headcount::ikusaNote($p->ikusa_count_min, $p->ikusa_count),
                // 派遣10名＝10名と数える（依頼中＋確定・2026-09-29）。⚠ 画面のJSは filledOf で同じ足し算をしている。
                'filled' => count(array_filter($assigned, fn ($m) => $m['here']))
                    + (($splitNeed === null || OfficeCounts::dispatchCountsFor($p, (string) $office))
                        ? DispatchRows::liveCount($dispatchesByProject[$p->id] ?? []) : 0),
                // お客様（参加者）の人数とチーム数（2026-09-07 baba要望）。
                // ⚠ スタッフの運営人数（need）とは**別のもの**。取り違えると当日の規模を読み違える。
                // ⚠ 「未定」は空欄で保存される（案件登録の「人数は未定」チェック）ので、
                //    0 と 未入力 を区別して渡す（0名と未定は意味が違う）。
                'guest' => $p->guest_count !== null ? (int) $p->guest_count : null,
                'guestType' => (string) ($p->guest_count_type ?? ''),   // 確定／募集
                'teams' => $p->team_count !== null ? (int) $p->team_count : null,
                'teamsTbd' => (bool) $p->team_tentative,                 // チーム数は仮（未定）
                'state' => $state,
                // ⚠ ボタンの出し分けはこの2つで行う（state ではなく）。
                //   stat＝案件の進み具合だけ／pubOn＝スタッフに公開して募集中かどうか。
                //   別のことなので別々に持つ（2026-08-28 baba指摘）。
                'stat' => $this->boardStatus($p),
                'dateChange' => $dateChanges[(string) $p->id] ?? null,   // 日付が変わった印（旧→新・7日間）
                'repeatPrev' => $repeatPrev[(string) $p->id] ?? null,    // リピートの前回（日付・案件名・人）
                'pubOn' => OfficePublish::isPublishedFor($p, $office),   // ⚠ 公開は拠点ごと（2026-09-30）＝この拠点のスタッフに公開しているか（正本＝OfficePublish）
                // スタッフ募集を続けているか。⚠ 「公開しているか」とは別。
                //   確定にすると締まる（正本＝RecruitStatus::closeOnConfirmed）。
                //   これを渡していなかったので、募集を止めた案件でも「募集中 あと◯名」と出ていた。
                'recruit' => (bool) $p->is_recruiting,
                // 確度（Aヨミ/Bヨミ/Cヨミ）。⚠ 確度が低い案件は無くなることがあるので、
                //   アサインを詰める前に気づけるようカードにも出す（2026-08-28 baba要望）。
                'yomi' => (string) ($p->yomi ?? ''),
                // 実施形態（リアル／リアルロング／オンライン 等）。2026-09-01 baba要望。
                // アサインを詰めるときに、現地かオンラインかで声を掛ける人が変わるため。
                // ⚠ バッジの色分けはサーバー側で決める。正本＝App\Support\ProjectFormats::badgeCode
                //   （画面ごとに判定を書くと、片方だけ直して食い違う）。
                'format' => (string) ($p->format ?? ''),
                'fmtCls' => \App\Support\ProjectFormats::badgeCode($p->format),
                // 同じイベントの全部の日（本番＋リハ日など）。1日だけの案件は null。
                'groupDays' => $groupDays[ProjectSeries::rootId($p)] ?? null,
                // ⚠ スタッフの画面で使っている必要人数（未入力なら既定の人数）。正本＝RecruitStatus。
                //   これで「締切（満員）／募集中」を判定する＝社員とスタッフで言うことを合わせる。
                //   運営人数を増やせば、その場でまた「募集中」に戻る（公開し直さなくてよい）。
                'needStaff' => $splitNeed ?? RecruitStatus::need($p->required_count),
                // 運営人数の表示用（「6〜8」の形）と、IKUSAの添え書き（2026-09-18 baba要望）。
                // ⚠ 添え書きの文言は App\Support\Headcount::ikusaNote が正本（画面ごとに書かない）。
                'needLabel' => Headcount::label($p->required_count_min, $p->required_count),
                // 運営人数が仮（取込で空だったので仮で入れた数）。画面で「仮」と出す（2026-12-03 小沼さん「あたかも正になってるのやめて」）。
                'needTentative' => (bool) $p->count_tentative,
                'needIkusaNote' => Headcount::ikusaNote($p->ikusa_count_min, $p->ikusa_count),
                'mine' => $mine,
                // 拠点間の関わりの札（例：「名古屋からヘルプ」「名古屋に巻き取り」）。2026-09-18 baba要望。
                // ⚠ 文言は App\Support\ShareTags が正本（画面で文字をつなげない）。
                'shareTags' => ShareTags::forProject($p->office, $shares, $office),
                // 営業担当（2026-09-18 baba要望）。LINEグループを作るとき営業担当も招待するので、
                // 誰を呼ぶのかカードで分かるようにする。⚠ 複数なら「・」でつなぐ。
                'sales' => implode('・', array_filter(array_map('trim', $salesOwners))),
                'meet' => $p->start_time ?? '—',
                'leave' => $p->end_time ?? '—',
                'enter' => $p->event_enter_time ?? '—',
                'evStart' => $p->event_start_time ?? '—',
                'evEnd' => $p->event_end_time ?? '—',
                'place' => $p->location ?? '',
                'placeShort' => $p->location ?? '',
                'meetPlace' => $p->assembly_type ?? '',
                'tags' => $tags,
                // 前泊の前日・後泊の翌日が×の人＝{本人ID: '前日10/24が×（前泊）'}。
                // 希望者に札を出し、⚡自動アサインでは選ばない（2026-10-14・FBシート No.23）。
                // ⚠ JSの詰め替え（cases.push）にも stayNg を足すこと（詰め替え漏れの事故が何度もある）。
                'stayNg' => (object) ($stayNg[$p->id] ?? []),
                'pos' => [],   // ポジション充足ランプは次段（まずメンバー実データを優先）。
                // 必要ポジション（コンテンツ×規模）。⚠ 自動アサインがこれを見て枠を作る。
                //   正本＝App\Support\PositionTemplate（アサイン画面・月まとめと同じもの）。
                //   ⚠ ここを渡し忘れると、また「MCが2人」「謎解きなのに軍師」が起きる。
                'template' => PositionTemplate::of($p),
                // 必要ポジションの空き枠（役割コードの並び・2026-11-12 小沼さん「アサイン表の空き枠を日別ボードにも」）。
                // ⚠ 判定はサーバーだけ（正本＝AssignSlots::autoSlots・アサイン表と同じ入力）。画面で数え直さない。
                //   メンバーを足す・外すと画面が /assign/auto-slots から取り直す。
                'autoSlots' => self::autoSlotRoles($p, $assigned, $dispatchesByProject[$p->id] ?? [], $slotsByProject[$p->id] ?? []),
                // アサイン表で書いた枠（「○○さんに声かけ中」など・2026-12-03 小沼さん）。ここから人を入れられる。
                'memoSlots' => self::memoSlots($slotsByProject[$p->id] ?? []),
                // 案件規模（MCの規模別の判定に使う。空のときの扱いは App\Support\ProjectScale が正本）。
                'scale' => (string) ($p->scale ?? ''),
                'archived' => false,
                'draft' => false,
                // LINEグループを作るときにコピーする3つの文章（2026-09-16 baba要望）。
                // ⚠ 文章はサーバーで組み立てて、できあがった文字だけ渡す。
                //   正本＝App\Support\LineGroupText。画面のJSで組み立てない
                //   （画面ごとに書くと片方だけ直して食い違う／BladeのJSは置換で壊れやすい）。
                'lineIcon' => LineGroupText::icon($p, $contentMaster),
                'lineName' => LineGroupText::groupName($p, $contentMaster),
                'lineText' => LineGroupText::summary($p, $assigned, $contentMaster),
                // 再募集の文章（1件ぶん・2026-09-28 baba要望）。番号と「あと◯名」は画面が付ける。
                // ⚠ 正本＝App\Support\RecruitAgainText。画面のJSで組み立てない。
                'recruitText' => RecruitAgainText::block($p, $contentMaster),
                // 準備チェック。日別ボードのLINE枠に出すのは「LINE作成（箱）」「LINE招待」の2つだけ（2026-12-15）。
                // 概要送付・ダブチェはアサイン表へ移した（値はここでも持っておく）。
                // ⚠ 案件一覧と**同じ列**を見て、同じ入口（POST /projects/cells）へ保存する。
                //   画面ごとに別の場所へ保存すると「片方は押されているのに片方は押されていない」になる。
                'lineMade' => (bool) $p->prep_line_created,   // 画面の名前は「LINE招待」
                'lineBox' => (bool) $p->prep_line_box,        // 「LINE作成」＝箱を作った
                'lineSent' => (bool) $p->prep_line_sent,
                'lineDouble' => (bool) $p->prep_line_double_check,
                'assigned' => $assigned,
                'applicants' => $applicants,   // 希望者カラムの元（応募者）
                // 派遣依頼（2026-09-03）。メンバー欄に紫で出す。キャンセルも印つきで残す
                // （頼んだ事実が消えると経緯が追えない）。一覧は /dispatch-list。
                'dispatches' => $dispatchesByProject[$p->id] ?? [],
            ];
        })->values();
    }

    /**
     * ボードの各日（off）の「稼働可/希望スタッフ一覧」を shift_preferences から作る。
     * 返り値＝ off(整数) => [{name, lv, pos}, ...]。希望者カラムの「終日〇」と稼働可人数に使う。
     *
     * ⚠ 出さない人が2種類ある（2026-09-03）。どちらも**黙って消える**と
     *   「終日〇を出したのに希望者に出てこない」になるので、
     *   拠点ちがいのぶんだけは人数を数えて画面に伝える（boardAvailHidden）。
     *   ・退職・無効にした人 …… 出さない（baba決定 2026-09-03）
     *   ・拠点がちがう人 …… 出さない（拠点ごとに分けて見る方針のまま・baba決定 2026-09-03）
     *
     * @return array<int, array<int, array<string, string>>>
     */
    private function boardAvail(Carbon $anchor, ?string $office = null): array
    {
        return $this->boardAvailAll($anchor, $office)['byDay'];
    }

    /**
     * 「拠点がちがうので出していない人」の日ごとの人数。
     * ⚠ これを画面に出さないと、なぜ出てこないのか誰にも分からない。
     *
     * @return array<int, int>
     */
    private function boardAvailHidden(Carbon $anchor, ?string $office = null): array
    {
        return $this->boardAvailAll($anchor, $office)['hidden'];
    }

    /**
     * 稼働可/希望の一覧と、拠点ちがいで隠した人数を、いっぺんに作る。
     * ⚠ 同じ問い合わせを2回しないよう、1回だけ作って覚えておく。
     *
     * @return array{byDay: array<int, array<int, array<string, mixed>>>, hidden: array<int, int>}
     */
    private function boardAvailAll(Carbon $anchor, ?string $office = null): array
    {
        $key = $anchor->format('Y-m-d').'|'.($office ?? '');
        if (isset($this->availCache[$key])) {
            return $this->availCache[$key];
        }

        $end = $anchor->copy()->addDays(self::BOARD_DAYS);

        // ⚠ shift_preferences.date は「2026-09-13 00:00:00」の形（時刻つき）で入っている。
        //   終わりを '2026-09-13' のまま渡すと、その日は 00:00:00 より後がすべて範囲外になり、
        //   **ボードの最終日の「〇」が丸ごと落ちる**（本人は入力したのに希望者に出ない）。
        //   ShiftWish と同じく 00:00:00〜23:59:59 で挟む（2026-09-15 に直した）。
        $prefs = ShiftPreference::whereBetween('date', [
            $anchor->format('Y-m-d').' 00:00:00',
            $end->format('Y-m-d').' 23:59:59',
        ])
            ->whereIn('availability', ['稼働可', '希望'])
            ->get(['staff_id', 'date']);

        if ($prefs->isEmpty()) {
            return $this->availCache[$key] = ['byDay' => [], 'hidden' => []];
        }

        $people = $this->peopleWithPos($prefs->pluck('staff_id')->unique()->all());

        // 拠点で絞るときに「出してよい人」の一覧。
        // ⚠ 社員もスタッフも同じ決まりで絞る。以前はスタッフだけを対象にしていたため、
        //   拠点で絞って見ると社員が丸ごと消え、全拠点で見ると出る＝見る人で違う状態だった。
        $allowed = $office
            ? array_flip(OfficeScope::applyToPeople(Person::query(), $office)->pluck('id')->all())
            : null;

        $out = [];
        $hidden = [];
        foreach ($prefs as $pref) {
            $off = $this->offDays($pref->date, $anchor);
            $person = $people->get($pref->staff_id);

            // 退職・無効にした人は候補に出さない（2026-09-03 baba決定）。
            // 「＋スタッフを追加」の一覧では前から除かれているので、そちらに合わせる。
            if ($person && $person->active === false) {
                continue;
            }

            if ($allowed !== null && ! isset($allowed[$pref->staff_id])) {
                $hidden[$off] = ($hidden[$off] ?? 0) + 1;
                continue;
            }

            $out[$off][] = [
                'id' => $pref->staff_id,                        // DB保存に使う（希望者→メンバー化）
                'name' => $person->name ?? $pref->staff_id,
                'lv' => $this->lvCode(optional($person)->skill_level),
                'pos' => $this->primaryPos($person),
                'roleCode' => $this->primaryPosCode($person),
                'roles' => $this->posCodes($person),   // できる役割ぜんぶ（自動アサインが使う）
                // 社員かどうか（2026-09-03 baba要望）。⚠ 社員の出勤可能日もこの同じ表
                //   （shift_preferences）に入るので、印を付けないとスタッフと見分けられない。
                'emp' => (optional($person)->role === 'employee'),
                // MCとして入れる上限の規模（2026-09-09）。空＝制限なし。
                'mcMax' => (string) (optional($person)->mc_max_scale ?? ''),
            ];
        }

        return $this->availCache[$key] = ['byDay' => $out, 'hidden' => $hidden];
    }

    /**
     * ボード期間（今日〜BOARD_DAYS日先）の「名前 → アサイン件数」を assignments から数える。
     * 月20件上限バッジ（capBadge）の表示に使う。キャンセルは除く。
     *
     * @return array<string, int>
     */
    private function boardMonthCount(Carbon $anchor): array
    {
        $end = $anchor->copy()->addDays(self::BOARD_DAYS);

        $rows = Assignment::real()->whereBetween('date', [$anchor->format('Y-m-d'), $end->format('Y-m-d')])   // 🧪お試しは数えない（12/17）
            ->where('status', '!=', 'キャンセル')->onLiveProject()   // キャンセル案件は上限に数えない（2026-10-21）
            ->get(['staff_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $names = Person::whereIn('id', $rows->pluck('staff_id')->unique()->all())
            ->pluck('name', 'id');

        $out = [];
        foreach ($rows as $r) {
            $name = $names[$r->staff_id] ?? $r->staff_id;
            $out[$name] = ($out[$name] ?? 0) + 1;
        }

        return $out;
    }

    /**
     * エントリー一覧に並べる案件（画面とCSVで同じものを使う＝並ぶ案件がずれないように）。
     * ⚠ 2026-10-09：3か月より前は読まない（範囲の正本＝RecentWindow）。
     *
     * @return Collection<int, Project>
     */
    private function entriesProjects(?string $office): Collection
    {
        return RecentWindow::apply(OfficeScope::applyToProjects(Project::query(), $office))
            ->notCancelled()->needsAssign()   // キャンセルになった案件は並べない（2026-08-26）
            ->orderBy('start_date')
            ->get()
            ->filter(fn (Project $p) => ! in_array($p->status, ['完了', '下書き'], true))
            ->values();
    }

    /**
     * エントリー一覧をCSVで落とす（GET /entries/export.csv・2026-10-21 baba要望）。1行＝「案件 × エントリーした人」。
     *
     * ⚠ 出す案件と人は画面と同じ決まり：案件＝entriesProjects()／人＝見ている拠点のスタッフ（全拠点なら全員）。
     *   ただし、すでにその案件に入っている人は他拠点でも出す（画面と同じ）。
     * ⚠ Excelで開いたときに文字化けしないよう BOM を付ける（他のCSV出力と同じ）。
     */
    public function entriesCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $office = OfficeScope::filter($request);
        $projects = $this->entriesProjects($office)->keyBy('id');
        $ids = $projects->keys()->all();

        $apps = $ids ? Application::whereIn('project_id', $ids)->orderBy('created_at')
            ->get(['project_id', 'staff_id', 'intent', 'note', 'created_at']) : collect();
        $asg = $ids ? Assignment::whereIn('project_id', $ids)->where('status', '!=', 'キャンセル')
            ->get(['project_id', 'staff_id', 'status', 'role'])
            ->groupBy('project_id')->map(fn ($rows) => $rows->keyBy('staff_id')) : collect();
        $people = Person::whereIn('id', $apps->pluck('staff_id')->unique()->all())
            ->get(['id', 'name', 'office', 'role'])->keyBy('id');
        $contentNames = Content::pluck('content_name', 'id');
        $week = ['日', '月', '火', '水', '木', '金', '土'];

        $rows = [];
        foreach ($apps as $a) {
            $p = $projects->get($a->project_id);
            $person = $people->get($a->staff_id);
            $mine = $asg->get($a->project_id)?->get($a->staff_id);
            if (! $p || (! $mine && ! StaffOfficeReach::applicantShown($person, $office, $p))) {
                continue;   // 画面と同じ＝他拠点のスタッフの応募は出さない（入っている人は出す）
            }
            $d = $p->start_date;
            $rows[] = [
                $d ? $d->format('Y-m-d') : '',
                $d ? $week[$d->dayOfWeek] : '',
                (string) ($p->date_type ?: '本番'),
                $p->id,
                ProjectContentName::of($p, $contentNames, (string) $p->project_name),
                (string) ($p->client ?? ''),
                (string) ($p->office ?? ''),
                (string) ($p->scale ?? ''),
                (string) ($p->start_time ?? ''),
                $a->staff_id,
                (string) ($person->name ?? $a->staff_id),
                (string) ($person->office ?? ''),
                (string) ($a->intent ?? ''),
                (string) ($a->note ?? ''),
                optional($a->created_at)->format('Y-m-d H:i'),
                $mine ? (string) $mine->status : '未',
                $mine ? AssignmentRole::label((string) $mine->role) : '',
            ];
        }
        usort($rows, fn ($x, $y) => [$x[0], $x[3], $x[14]] <=> [$y[0], $y[3], $y[14]]);

        $head = ['開催日', '曜日', '日程種別', '案件ID', 'コンテンツ', '顧客', '登録拠点', '規模', '集合',
            'スタッフ番号', '氏名', '本人の拠点', 'エントリー', '本人のコメント', 'エントリーした日時', 'アサイン', 'ポジション'];
        $name = 'ecs_entries_'.Carbon::today()->format('Ymd').($office ? '_'.$office : '').'.csv';

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head);
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * エントリー一覧用の案件データ（応募者込み）を DB から組み立てる。
     * /assign（日別ボードの期間）と違い、募集対象を月ごとに広く出すため完了/下書きのみ除外する。
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function entriesCases(?string $office = null): Collection
    {
        $today = Carbon::today();

        // ⚠ 2026-10-07 baba要望で変更：**応募者も、見ている拠点のスタッフだけ**を出す。
        //   他拠点にヘルプを頼んで向こうのスタッフにも公開すると、その拠点のスタッフの応募がこちらの一覧に混ざっていた。
        //   向こうのスタッフは、向こうの拠点で見たときに出る（案件はヘルプで向こうの一覧にも出ている）。
        //   ※ すでにこの案件に入っている人は、他拠点でも出す（誰が入っているか分からなくなるため）。
        //   ※ 全拠点で見ているときは全員出す。拠点の見分けの正本＝OfficeScope::personIn。
        //   ※ 例外（2026-11-20）：東北の案件を東北で見ているときは、東京のスタッフの応募も出す
        //     （東北の案件は東京のスタッフにも募集を出すため・正本 StaffOfficeReach::applicantShown）。
        $projects = $this->entriesProjects($office);

        if ($projects->isEmpty()) {
            return collect();
        }

        $projectIds = $projects->pluck('id');
        // リピートの「前回」（前回入った人に印を出す・2026-11-16 小沼さん）。正本＝RepeatHistory。
        // ⚠ 名前つきで引く（D・MCを出すため・2026-11-25 小沼さん）。エントリー一覧は社員・管理者の画面。
        $repeatPrev = RepeatHistory::forProjects($projects);

        // 応募（applications）＝この案件に「エントリーする」を出した人。note＝本人が応募時に書いた一言。
        $apps = Application::whereIn('project_id', $projectIds)->get(['project_id', 'staff_id', 'note']);
        // 確定/仮アサイン（assignments・キャンセル除く）＝アサイン済みかの判定に使う。status・remark(担当メモ)も取る。
        $assignedRows = Assignment::whereIn('project_id', $projectIds)
            ->where('status', '!=', 'キャンセル')
            ->get(['project_id', 'staff_id', 'status', 'remark']);

        $people = $this->peopleWithPos(
            $apps->pluck('staff_id')->merge($assignedRows->pluck('staff_id'))->unique()->all()
        );

        // その人が、その案件の日に「終日〇」を出しているか（2026-09-03 baba要望）。
        // ⚠ エントリー（応募）と稼働希望カレンダーは**別の入力**。両方見ないと
        //   「手は挙げてくれたが、その日はNGにしている」人に気づけない。
        //   出し方の正本＝App\Support\ShiftWish（エントリー新着 /entry-feed と同じもの）。
        $wishByKey = ShiftWish::forDays(
            $apps->pluck('staff_id')->unique()->all(),
            $projects->pluck('start_date')->filter()->map(fn ($d) => $d->format('Y-m-d'))->all()
        );

        // ── 「その日に終日〇を出しているだけの人」も候補として出す（2026-09-07 baba要望）──
        // ⚠ エントリー（案件に手を挙げた）と、稼働希望カレンダーの〇（その日は働けます）は**別の入力**。
        //   これまでは前者しか出していなかったので、「カレンダーで〇にしてくれている人」が
        //   案件ごとの一覧に一切出てこず、声を掛ける相手を探せなかった。
        // ⚠ どちらの入力から来た人かは必ず区別して渡す（src）。混ぜると
        //   「エントリーしてくれた人」と「その日空いているだけの人」が見分けられなくなる。
        //     src='entry' … その案件にエントリーした人
        //     src='cal'   … その日に終日〇を出しているだけ（この案件には応募していない）
        // ⚠ 出す人の決まりは「📅 空いている人」カレンダー（wishCalendar）と同じにそろえる。
        //   ずれると同じ画面の中で言うことが違ってしまう。
        $dates = $projects->pluck('start_date')->filter()
            ->map(fn ($d) => $d->format('Y-m-d'))->unique()->values();
        $okByDay = $dates->isEmpty()
            ? []
            : ShiftWish::okStaffByDay((string) $dates->min(), (string) $dates->max());

        // その〇を出した人のうち、画面に出してよい人（スタッフ・在籍中・拠点）。
        $calIds = collect($okByDay)->flatten()->unique()->values()->all();
        $calPeople = $calIds
            ? OfficeScope::applyToPeople(Person::staff(), $office)
                ->whereIn('id', $calIds)
                ->where(fn ($q) => $q->where('active', true)->orWhereNull('active'))
                ->with('roleEligibilities:staff_id,position')
                ->get()
                ->keyBy('id')
            : collect();

        $appsByProject = $apps->groupBy('project_id');
        // 案件×人 → 本人の応募メモ（applications.note）。
        $noteByProject = $apps->groupBy('project_id')->map(fn ($rows) => $rows->pluck('note', 'staff_id')->all());
        $assignedByProject = $assignedRows->groupBy('project_id')
            ->map(fn ($rows) => $rows->pluck('staff_id')->unique()->all());
        // 案件×人 → アサイン状態（'確定'/'仮'）。同じ人に複数行あれば確定を優先。
        $statusByProject = $assignedRows->groupBy('project_id')->map(function ($rows) {
            $map = [];
            foreach ($rows as $r) {
                if (! isset($map[$r->staff_id]) || $r->status === '確定') {
                    $map[$r->staff_id] = $r->status;
                }
            }

            return $map;
        });
        // 案件×人 → 担当メモ（assignments.remark）。アサイン画面等と同じ備考＝同期して表示・編集する。
        $remarkByProject = $assignedRows->groupBy('project_id')->map(function ($rows) {
            $map = [];
            foreach ($rows as $r) {
                if ($r->remark !== null && $r->remark !== '') {
                    $map[$r->staff_id] = $r->remark;
                }
            }

            return $map;
        });

        // 派遣で埋まっている人数（依頼中＋確定・派遣10名＝10名）。正本＝DispatchRows（2026-09-29）。
        $dispatched = DispatchRows::liveCountsFor($projects->pluck('id'));

        // 連日イベント（2026-10-16 baba要望）＝「全日エントリーなのか1日だけなのか」を人ごとに出す。
        // ⚠ 数え方の正本＝ProjectSeries（画面で数え直さない）。一覧に出ていない日のエントリーも数える。
        // ⚠ 「全日」は**リハ日・前日設営・予備日も含めた全部の日**で数える（daysFor・スタッフ画面と同じ）。
        //   本番だけで数えると、リハに来ない人まで「全日」に見える（2026-10-16 baba）。
        //   「◯日目／全◯日」の見出しだけは本番で数える（groupFor・positionOf）。
        $seriesGroups = ProjectSeries::groupFor($projects);
        $groupDays = collect(ProjectSeries::daysFor($projects))->filter(fn ($rows) => count($rows) > 1)->all();
        $seriesIds = collect($groupDays)->flatten(1)->pluck('id')->all();
        // [staff_id => [project_id => true]]
        $seriesApps = [];
        if ($seriesIds) {
            foreach (Application::whereIn('project_id', $seriesIds)->get(['project_id', 'staff_id']) as $a) {
                $seriesApps[$a->staff_id][$a->project_id] = true;
            }
        }

        return $projects->map(function (Project $p) use ($today, $appsByProject, $assignedByProject, $statusByProject, $noteByProject, $remarkByProject, $people, $wishByKey, $okByDay, $calPeople, $dispatched, $office, $seriesGroups, $seriesApps, $groupDays, $repeatPrev) {
            $series = ProjectSeries::positionOf($p, $seriesGroups);
            $prev = $repeatPrev[(string) $p->id] ?? null;
            $prevIds = array_flip($prev['staffIds'] ?? []);
            // このお客様の案件に過去何回入ったか（前回に入っていない人も含む・2026-11-25 小沼さん）。人のID => 回数
            $prevCounts = $prev['staffCounts'] ?? [];
            // 同じイベントの全部の日（本番＋リハ日など）。1日だけの案件は空。
            $days = $groupDays[ProjectSeries::rootId($p)] ?? [];
            // その人がエントリーしている日（"11/5" の形・開催日順）。同じイベントに他の日が無ければ null。
            $seriesOn = fn (string $sid) => $days
                ? array_values(array_map(
                    fn ($d) => $d['md'],
                    array_filter($days, fn ($d) => isset($seriesApps[$sid][$d['id']]))
                ))
                : null;
            $assignedIds = $assignedByProject->get($p->id, []);
            $assignedStatus = $statusByProject->get($p->id, []);   // [staff_id => '確定'|'仮']
            $entryNotes = $noteByProject->get($p->id, []);         // [staff_id => 本人の応募メモ]
            $remarks = $remarkByProject->get($p->id, []);          // [staff_id => 担当メモ(remark)]
            $off = $this->offDays($p->start_date ?? $today, $today);

            // 応募者リスト（applications → 表示用 {no, name, lv, pos, assigned, status, entryNote, remark}）。
            $entrants = ($appsByProject->get($p->id) ?? collect())
                ->pluck('staff_id')->unique()
                // 見ている拠点のスタッフだけ（すでにこの案件に入っている人は他拠点でも残す）。
                ->filter(fn ($sid) => in_array($sid, $assignedIds, true)
                    || StaffOfficeReach::applicantShown($people->get($sid), $office, $p))
                ->values()
                ->map(function ($sid, $i) use ($people, $assignedIds, $assignedStatus, $entryNotes, $remarks, $wishByKey, $p, $seriesOn, $prevIds, $prevCounts) {
                    $person = $people->get($sid);

                    return [
                        'no' => $i + 1,
                        'prev' => isset($prevIds[(string) $sid]),   // 前回の案件に入った人
                        'prevCount' => (int) ($prevCounts[(string) $sid] ?? 0),   // このお客様の案件に過去何回入ったか

                        // その日の稼働希望（'ok'＝終日〇／'ng'＝NG・希望休／null＝出していない）。
                        'wish' => ShiftWish::of($wishByKey, $sid, $p->start_date?->format('Y-m-d')),
                        'id' => $sid,                              // スタッフID（エントリー一覧からのアサイン保存に使う）
                        'name' => $person->name ?? $sid,
                        'lv' => $this->lvCode($person?->skill_level),
                        'pos' => $this->primaryPos($person),       // 表示用ラベル
                        'roleCode' => $this->primaryPosCode($person), // 保存用の役割コード（D/OP/…）
                        'roles' => $this->posCodes($person),           // できる役割ぜんぶ（自動アサインが使う）
                        'assigned' => in_array($sid, $assignedIds, true),
                        'status' => $assignedStatus[$sid] ?? null,   // '確定'/'仮'/null（未アサイン）
                        'entryNote' => $entryNotes[$sid] ?? '',      // 本人が応募時に書いた一言（読むだけ）
                        'remark' => $remarks[$sid] ?? '',            // 担当メモ＝アサインの備考(remark)と同期
                        // どこから来た人か（2026-09-07 baba要望）。'entry'＝この案件にエントリーした人。
                        'src' => 'entry',
                        // 連日イベントでエントリーしている日（全日なのか1日だけなのか）。
                        'seriesOn' => $seriesOn((string) $sid),
                    ];
                })->all();

            // その日に「終日〇」を出しているだけの人を足す（この案件には応募していない人）。
            // ⚠ 順番＝**エントリーした人が先、〇だけの人が後**。混ぜて並べると
            //   「手を挙げてくれた人」が埋もれる。声を掛ける優先度が違う。
            // ⚠ すでにこの案件のメンバーに入っている人も出す（誰が入っているか分かるように）。
            //   ただし二重には出さない（entrants に居る人は飛ばす）。
            $already = collect($entrants)->pluck('id')->flip();
            $day = $p->start_date?->format('Y-m-d');
            foreach (($day ? ($okByDay[$day] ?? []) : []) as $sid) {
                if (isset($already[$sid])) {
                    continue;
                }
                $person = $calPeople->get($sid);
                if (! $person) {
                    continue;   // 社員・退職者・他拠点（「📅 空いている人」と同じ決まり）
                }
                $already[$sid] = true;
                $entrants[] = [
                    'no' => count($entrants) + 1,
                    'prev' => isset($prevIds[(string) $sid]),    // 前回の案件に入った人
                    'prevCount' => (int) ($prevCounts[(string) $sid] ?? 0),
                    'wish' => 'ok',                              // ここに来る人は必ず終日〇
                    'id' => $sid,
                    'name' => $person->name ?? $sid,
                    'lv' => $this->lvCode($person->skill_level),
                    'pos' => $this->primaryPos($person),
                    'roleCode' => $this->primaryPosCode($person),
                    'assigned' => in_array($sid, $assignedIds, true),
                    'status' => $assignedStatus[$sid] ?? null,
                    'entryNote' => '',                            // 応募していないので本人メモは無い
                    'remark' => $remarks[$sid] ?? '',
                    // 'cal'＝カレンダーで終日〇を出しているだけ（この案件には応募していない）。
                    'src' => 'cal',
                    'seriesOn' => $seriesOn((string) $sid),
                ];
            }

            return [
                'id' => $p->id,
                'off' => $off,
                'name' => $p->project_name,
                'client' => $p->client ?? '',
                'cat' => $p->site_category ?: '通常',
                'need' => $p->required_count ?? 0,
                // IKUSAの添え書き（2026-09-18）。正本＝App\Support\Headcount::ikusaNote
                'needIkusaNote' => Headcount::ikusaNote($p->ikusa_count_min, $p->ikusa_count),
                // 🧪お試しスタッフは行には出すが人数に数えない（2026-12-17 小沼さん）。
                'filled' => count(array_filter($assignedIds, fn ($sid) => ! \App\Support\TrialStaff::isTrial((string) $sid))) + ($dispatched[$p->id] ?? 0),   // 派遣10名＝10名（2026-09-29）
                'status' => $p->status ?? '未着手',
                'dayType' => $p->date_type ?? '本番',
                // 連日イベント（◯日目／全◯日・本番だけで数える）。1日だけの案件は null。
                'series' => $series,
                // 同じイベントの全部の日（本番＋リハ日など）＝「全日エントリー」の数え方。無ければ null。
                'groupDays' => $days ?: null,
                // リピートの前回の開催日（"2025/12/5" など）。前回が無ければ null。
                'repeatPrev' => $prev['date'] ?? null,
                'repeatCount' => $prev['count'] ?? null,   // 今回が何回目のリピートか（前回が無ければ null）
                'repeatRoles' => RepeatHistory::roleText($prev),   // 前回のD・MC（prev）と、これまでのぶん（all）
                'state' => $this->boardState($p),
                'recruit' => (bool) $p->is_recruiting,
                'archived' => $off < 0,   // 過去の案件は出さない（画面の !archived フィルタで除外）
                'draft' => false,
                'entrants' => $entrants,
            ];
        })->values();
    }

    /**
     * ピックアップ用の案件データ（候補者＋現メンバー込み）を DB から組み立てる。
     * 候補者＝応募者（applications）∪ 現メンバー（assignments）。cal＝その日に稼働可/希望を出しているか。
     * メンバー（members）＝assignments のスタッフ名＝rosterの初期値。
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function pickupCases(?string $office = null): Collection
    {
        $today = Carbon::today();

        // 拠点で絞るのは「案件」と「応募者」。⚠ 現メンバーは他拠点の人でもそのまま出す
        //   （メンバーが消えると保存＝上書きで担当が外れてしまう）。
        // 応募者は見ている拠点の人だけ（2026-11-02 小沼さん「ヘルプで複数拠点に募集しても、自拠点の箇所には自拠点だけ」）。
        //   エントリー一覧（entriesCases）と同じ決まり＝正本 OfficeScope::personIn。
        // ⚠ 2026-10-09：3か月より前は読まない（範囲の正本＝RecentWindow）。
        $projects = RecentWindow::apply(OfficeScope::applyToProjects(Project::with('director:id,name'), $office))
            ->notCancelled()->needsAssign()   // キャンセルになった案件は並べない（2026-08-26）
            ->orderBy('start_date')
            ->get()
            ->filter(fn (Project $p) => ! in_array($p->status, ['完了', '下書き'], true));

        // ⚠ リハ・予備日の「↳ 本番：◯◯」は、つながる本番を一覧の中から探す（pickup.blade の getCase）。
        //   本番が3か月より前だと読まれず空になるので、つながる本番だけは古くても足す
        //   （過去なので画面ではアーカイブ扱いで隠れる＝並びは変わらない）。
        $missingParents = $projects->pluck('parent_project_id')->filter()->unique()
            ->diff($projects->pluck('id'))->values();
        if ($missingParents->isNotEmpty()) {
            $projects = $projects->concat(
                Project::with('director:id,name')->whereIn('id', $missingParents->all())->get()
                    ->filter(fn (Project $p) => ! in_array($p->status, ['完了', '下書き'], true))
            )->values();
        }

        if ($projects->isEmpty()) {
            return collect();
        }

        $projectIds = $projects->pluck('id');

        // ⚠ note＝本人がエントリーのときに書いた一言。人を選ぶ画面なのに届いていなかった
        //   （2026-08-28 baba指摘。/assign や /entries には出ていたが、この画面だけ抜けていた）。
        $apps = Application::whereIn('project_id', $projectIds)->get(['project_id', 'staff_id', 'note']);
        $assignedRows = Assignment::whereIn('project_id', $projectIds)
            ->where('status', '!=', 'キャンセル')
            ->get(['project_id', 'staff_id', 'role', 'role2', 'status', 'note', 'patrol', 'remark']);

        $staffIds = $apps->pluck('staff_id')->merge($assignedRows->pluck('staff_id'))->unique();
        $people = $this->peopleWithPos($staffIds->all());

        // 当日稼働可（shift_preferences の 稼働可/希望）を (staff_id|Y-m-d) のセットにしておく。
        $availSet = [];
        foreach (ShiftPreference::whereIn('staff_id', $staffIds->all())
            ->whereIn('availability', ['稼働可', '希望'])
            ->get(['staff_id', 'date']) as $pref) {
            $availSet[$pref->staff_id.'|'.$pref->date->format('Y-m-d')] = true;
        }

        $appsByProject = $apps->groupBy('project_id')->map(fn ($r) => $r->pluck('staff_id')->all());
        // 案件 → 人 → その人が書いた一言（エントリーのコメント）。
        $entryNoteByProject = $apps->groupBy('project_id')->map(fn ($r) => $r->pluck('note', 'staff_id')->all());
        $assignedByProject = $assignedRows->groupBy('project_id')
            ->map(fn ($r) => $r->pluck('staff_id')->unique()->all());
        // 案件×人 → 割当の詳細（役割・担当メモ・巡回・状態）。メンバー行の初期値に使う。
        $assignInfoByProject = $assignedRows->groupBy('project_id')->map(function ($rows) {
            $map = [];
            foreach ($rows as $r) {
                $map[$r->staff_id] = [
                    'roleCode' => $r->role ?: '',
                    'roleCode2' => $r->role2 ?: '',
                    'note' => $r->note ?? '',
                    'patrol' => $r->patrol,
                    'remark' => $r->remark ?? '',
                    'status' => $r->status,
                ];
            }

            return $map;
        });

        $contentNames = Content::pluck('content_name', 'id');

        // 派遣依頼（2026-09-16）。⚠ 派遣の方は名簿に入らないので assignments には出てこない
        //   ＝この画面にも出ておらず「派遣で埋めたのにメンバーが足りない」に見えていた。
        //   読み方と見せ方の正本＝App\Support\DispatchRows。
        $dispatchesByProject = DispatchRows::forProjects($projectIds);

        return $projects->map(function (Project $p) use ($today, $appsByProject, $entryNoteByProject, $assignedByProject, $assignInfoByProject, $availSet, $people, $contentNames, $dispatchesByProject, $office) {
            $assignedIds = $assignedByProject->get($p->id, []);
            // 応募者は見ている拠点の人だけ（すでにこの案件に入っている人は他拠点でも残す）。
            $applicantIds = array_values(array_filter($appsByProject->get($p->id, []),
                fn ($sid) => in_array($sid, $assignedIds, true) || StaffOfficeReach::applicantShown($people->get($sid), $office, $p)));
            $entryNotes = $entryNoteByProject->get($p->id, []);
            $assignInfo = $assignInfoByProject->get($p->id, []);
            $off = $this->offDays($p->start_date ?? $today, $today);

            // 候補者プール＝応募者 ∪ 現メンバー（重複は除く）。
            $candIds = collect($applicantIds)->merge($assignedIds)->unique()->values();
            $dateStr = $p->start_date ? $p->start_date->format('Y-m-d') : null;

            $entrants = $candIds->map(function ($sid) use ($people, $availSet, $dateStr, $entryNotes, $applicantIds) {
                $person = $people->get($sid);

                return [
                    'id' => $sid,                                  // 保存用（案件×人）
                    // 本人がエントリーしているか（2026-12-10 小沼さん「複数エントリーの人に色」）。
                    // 候補者プールにはエントリーせずに入れたメンバーも混ざるので、色はこれで数える。
                    'applied' => in_array($sid, $applicantIds, true),
                    'name' => $person->name ?? $sid,
                    'pos' => $this->primaryPos($person),
                    'roleCode' => $this->primaryPosCode($person),  // 担当役割の初期値
                    'cal' => $dateStr ? isset($availSet[$sid.'|'.$dateStr]) : false,
                    // 本人がエントリーのときに書いた一言（アサインの判断材料）。
                    'note' => trim((string) ($entryNotes[$sid] ?? '')),
                ];
            })->all();

            // メンバー（assignments）＝rosterの初期値。名前だけでなく id・担当・巡回も持たせる（DB保存に使う）。
            $members = collect($assignedIds)
                ->map(function ($sid) use ($people, $assignInfo) {
                    $info = $assignInfo[$sid] ?? [];

                    return [
                        'id' => $sid,
                        'name' => optional($people->get($sid))->name ?? $sid,
                        'roleCode' => $info['roleCode'] ?? '',
                        'roleCode2' => $info['roleCode2'] ?? '',
                        'pos' => self::POS_LABELS[$info['roleCode'] ?? ''] ?? ($info['roleCode'] ?? ''),
                        'note' => $info['note'] ?? '',
                        'patrol' => $info['patrol'] ?? null,
                        'remark' => $info['remark'] ?? '',
                        'status' => $info['status'] ?? '仮',
                    ];
                })
                ->values()->all();

            // 見出し＝コンテンツ名。複数選んであれば「A・B」と全部つなぐ（正本＝ProjectContentName）。
            $content = ProjectContentName::of($p, $contentNames);

            return [
                'id' => $p->id,
                'off' => $off,
                'date' => $dateStr,          // 保存に使う開催日（null＝日付未設定で保存不可）
                'content' => $content,
                'name' => $p->project_name,
                'client' => $p->client ?? '',
                'note' => $p->note ?? '',    // 案件の備考（見落とし防止でカードに出す）
                'fmt' => $this->fmtCode($p->format),
                'dayType' => $p->date_type ?? '本番',
                'parentId' => $p->parent_project_id,
                'need' => $p->required_count ?? 0,
                // IKUSAの添え書き（2026-09-18）。正本＝App\Support\Headcount::ikusaNote
                'needIkusaNote' => Headcount::ikusaNote($p->ikusa_count_min, $p->ikusa_count),
                // 🧪お試しスタッフは行には出すが人数に数えない（2026-12-17 小沼さん）。
                'filled' => count(array_filter($assignedIds, fn ($sid) => ! \App\Support\TrialStaff::isTrial((string) $sid))) + DispatchRows::liveCount($dispatchesByProject[$p->id] ?? []),   // 派遣10名＝10名（2026-09-29）
                'meet' => $p->start_time ?? '—',
                'leave' => $p->end_time ?? '—',
                'place' => $p->location ?? '',
                'dir' => optional($p->director)->name ?? '未定',
                'guests' => $p->guest_count ?? '—',
                'teams' => $p->team_count ?? '—',
                'archived' => $off < 0,   // 過去の案件はピックアップ対象から外す
                'draft' => false,
                'entrants' => $entrants,
                'members' => $members,
                // 派遣（2026-09-16）。メンバー欄の下に「派遣会社＋人数＋状況」を出す。
                // ⚠ この画面の保存は「いま画面にいるメンバーで上書き」だが、派遣は別の表なので巻き込まれない。
                'dispatches' => $dispatchesByProject[$p->id] ?? [],
            ];
        })->values();
    }

    /**
     * 担当メモ入力の候補（datalist用・全体）＝必要人数リストで使われている備考の一覧。
     * 例：['軍師', 'サポ', '全体サポ']。ピックアップは案件をまたいで編集するため全体から候補を出す。
     *
     * @return list<string>
     */
    private function allNoteOptions(): array
    {
        return ContentRoleRequirement::whereNotNull('note')
            ->where('note', '!=', '')
            ->orderBy('sort_order')
            ->pluck('note')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * 実施形態の文字列 → コード（real/long/online）。メンバー決め画面の絞り込みに使う。
     *
     * ⚠ ここに判定を書かない。正本＝App\Support\ProjectFormats::countCode
     *   （public/ecs/data/cases.js の ECS_fmtCode と同じ規則）。
     * ⚠ 実施形態が未設定の案件は絞り込みから外す（空を返す）＝勝手に「リアル」と決めない。
     *   ARENA場所貸し・体験会は正本どおり「リアル」に入る（2026-08-31 修正。それまでは
     *   どの絞り込みを選んでも一覧から消えていた）。
     */
    private function fmtCode(?string $format): string
    {
        return trim((string) $format) === ''
            ? ''
            : \App\Support\ProjectFormats::countCode($format);
    }

    /** 指定IDの people をポジション可否込みで引き、id でキー付けして返す。 */
    private function peopleWithPos(array $ids): Collection
    {
        return Person::whereIn('id', $ids)
            ->with('roleEligibilities:staff_id,position')
            ->get()
            ->keyBy('id');
    }

    /**
     * 案件のDB状態 → ボードの4状態（todo/adj/fix/pub）。
     *
     * ⚠ 絞り込みと色分けのために残しているが、**これは2つのことを1つにまとめてしまっている**。
     *   ボタンの出し分けには使わないこと（下の boardStatus / staff_published を使う）。
     *   理由は boardStatus のコメント。
     */
    private function boardState(Project $p): string
    {
        if ($p->staff_published) {
            return 'pub';
        }

        return $this->boardStatus($p);
    }

    /**
     * 案件の進み具合だけ（todo＝未着手 / adj＝調整中 / fix＝確定）。公開は見ない。
     *
     * ⚠ 【なぜ分けるか（2026-08-28 baba指摘）】
     * 「スタッフに公開」は**募集をかける操作**で、メンバーのアサインとは別のこと。
     * ところが以前は「公開ずみなら pub」で他をぜんぶ隠していたため、
     * **募集をかけた瞬間に「✓ 確定にする」（＝メンバーを確定にする）ボタンが消えて**いた。
     * 実際の流れは 公開して募集 → エントリーが集まる → アサイン → **そこで確定**、
     * なので、いちばん必要なときにボタンが無い状態だった。
     * 公開（募集中かどうか）と、案件の進み具合は**別々に持つ**。
     */
    private function boardStatus(Project $p): string
    {
        if ($p->status === '確定') {
            return 'fix';
        }
        if ($p->status === '未着手' || $p->status === null) {
            return 'todo';
        }

        return 'adj';
    }

    /** 区分（新人/中堅/ベテラン） → 画面のキー（new/mid/vet）。不明は mid。 */
    private function lvCode(?string $skillLevel): string
    {
        return match ($skillLevel) {
            'ベテラン' => 'vet',
            '新人' => 'new',
            default => 'mid',   // 中堅・null（入社日未登録）
        };
    }

    /**
     * その人の主ポジションを画面表示用ラベルで返す。
     * できる役割のうち優先順（D→…→CK）で最上位のものを「主ポジション」とする。
     * （positions はDB上アルファベット順で入っているため、単純な先頭だと全員CKになってしまう）。無ければ 'FC'。
     */
    private function primaryPos(?Person $person): string
    {
        if (! $person) {
            return 'FC';
        }
        $have = $person->roleEligibilities->pluck('position')->all();
        if (empty($have)) {
            return 'FC';
        }
        foreach (self::POS_PRIORITY as $key) {
            if (in_array($key, $have, true)) {
                return self::POS_LABELS[$key] ?? $key;
            }
        }

        return self::POS_LABELS[$have[0]] ?? $have[0];
    }

    /**
     * その人の主ポジションを「役割コード（D/OP/MC/…）」で返す。primaryPos の表示ラベルではなく
     * assignments.role にそのまま入れられるコードが欲しい場面（エントリー一覧からのアサイン保存）で使う。
     * できる役割が無ければ 'FC'。
     */
    /**
     * その人が「できる役割」の一覧（役割コード）。自動アサインでポジション枠に入れるときに使う。
     *
     * ⚠ 主ポジション（primaryPosCode）は1つだけだが、実際は複数できる人がいる。
     *   1つしか渡さないと「MCもできるのに、MCの枠に入れられない」が起きる（2026-09-07）。
     *
     * @return array<int, string>
     */
    private function posCodes(?Person $person): array
    {
        if (! $person || ! $person->relationLoaded('roleEligibilities')) {
            return [];
        }

        return $person->roleEligibilities->pluck('position')->unique()->values()->all();
    }

    private function primaryPosCode(?Person $person): string
    {
        if (! $person) {
            return 'FC';
        }
        $have = $person->roleEligibilities->pluck('position')->all();
        if (empty($have)) {
            return 'FC';
        }
        foreach (self::POS_PRIORITY as $key) {
            if (in_array($key, $have, true)) {
                return $key;
            }
        }

        return $have[0];
    }

    /** 開催日が今日から何日後か（過去はマイナス）。タイムゾーンに左右されない日数差。 */
    private function offDays(Carbon $start, Carbon $today): int
    {
        return intdiv(
            $start->copy()->startOfDay()->timestamp - $today->copy()->startOfDay()->timestamp,
            86400
        );
    }
}
