<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\Content;
use App\Models\ContentRoleRequirement;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectSlot;
use App\Models\ShiftPreference;
use App\Support\AssignmentRole;
use App\Support\AssignRate;
use App\Support\AssignmentScorer;
use App\Support\CrossOfficeHelp;
use App\Support\DispatchRows;
use App\Support\PositionTemplate;
use App\Support\AssignmentStamp;
use App\Support\Headcount;
use App\Support\NgPairs;
use App\Support\OfficeScope;
use App\Support\ProjectAccess;
use App\Support\ProjectContentName;
use App\Support\ProjectSeries;
use App\Support\StaffOfficeReach;
use App\Support\StayDayCheck;
use App\Support\TrialStaff;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 手動アサインのDB保存（A-2）。案件一覧 →「アサイン」→ この画面。
 *
 * 既存のモック（/assign 日別ボード・/assign-detail 案件詳細）とは別に、
 * 「本物の案件 × 本物のスタッフ（people）× 日付」を assignments テーブルへ保存する
 * “本物の道”を1本通す。ここが埋まると稼働状況・マイページ・スタッフ画面が
 * 同じ assignments を見て本物のデータでつながる。
 */
class AssignmentController extends Controller
{
    // 月間アサイン上限（過重労働防止・一律20件／設計書11章F）。超えても保存はできる＝警告のみ。
    private const MONTH_CAP = 20;

    // 「できる役割」バッジに出すコード＝D・MC・OP・軍師(SP/GUN)のみ（FC/CK/受付は全員できる等で非表示）。
    private const CAN_SHOWN = ['D', 'SD', 'MC', 'OP', 'SP', 'GUN'];

    // ※ 役割コード／ラベルの正本は App\Support\AssignmentRole（別表記を作らないため一本化）。

    /** アサイン画面（案件1件＋スタッフ名簿＋保存済みアサインを渡す）。 */
    public function show(Request $request)
    {
        $id = (string) $request->query('project', '');
        $project = Project::with('director:id,name')->find($id);
        if (! $project) {
            return redirect('/projects')
                ->with('status', 'アサインする案件が見つかりませんでした。案件一覧から選び直してください。');
        }

        // 見出しコンテンツ名。複数選んであれば「A・B」と全部つなぐ（正本＝ProjectContentName）。
        $contentName = ProjectContentName::of($project);

        // この案件の日付（複数日案件は本番/予備日/リハで別レコード＝1案件1日）。
        $date = $project->start_date; // Carbon|null

        // すでに保存済みのアサイン（staff_id => ['role'=>, 'status'=>, 'note'=>, 'patrol'=>, 'remark'=>]）。再表示で選択済みにする。
        $existing = Assignment::where('project_id', $project->id)
            ->get()
            ->keyBy('staff_id')
            ->map(fn ($a) => [
                'role' => $a->role,
                'role2' => $a->role2 ?? '',      // 兼任（サブ役割）
                'status' => $a->status,
                'note' => $a->note ?? '',
                'patrol' => $a->patrol,
                'remark' => $a->remark ?? '',   // 人ごとの一言（自由記入）
            ])
            ->all();

        // この案件に「エントリーする」を押した人（applications）。スタッフID => 本人の一言。
        // 稼働希望（下の $wish）とは別物。エントリー＝この案件を名指しで希望している人なので、
        // アサインするときに一番の手がかりになる（2026-08-21 baba指摘：この画面に出ていなかった）。
        $entries = Application::where('project_id', $project->id)
            ->pluck('note', 'staff_id')
            ->all();

        // この案件の日について、各スタッフが出した稼働希望（希望/稼働可/NG/未定）。
        // shift_preferences にまだ入力が無ければ空配列＝全員「—」表示（画面は従来どおり動く）。
        $wish = [];
        if ($date) {
            $wish = ShiftPreference::whereDate('date', $date->format('Y-m-d'))
                ->pluck('availability', 'staff_id')
                ->all();
        }

        // ── 警告用の集計（設計どおり「警告」であってハード制約にはしない）──
        // ① 同日・他案件にすでに割り当て済みの人（staff_id => [案件名,...]）＝ダブルブッキング検知
        $sameDay = [];
        // ② 今月のアサイン件数（staff_id => 件数）＝月20件上限の見える化
        $monthCount = [];
        // ※下の「頭脳（AssignmentScorer）」にも渡すので、スタッフ名簿を作る前に用意しておく。
        if ($date) {
            $ymd = $date->format('Y-m-d');

            $otherRows = Assignment::where('date', $ymd)
                ->where('project_id', '!=', $project->id)
                ->where('status', '!=', 'キャンセル')
                ->onLiveProject()   // キャンセルになった案件は「もう入っている」にしない（2026-10-21）
                ->get(['project_id', 'staff_id']);
            $otherNames = Project::whereIn('id', $otherRows->pluck('project_id')->unique())
                ->pluck('project_name', 'id');
            foreach ($otherRows as $r) {
                $sameDay[$r->staff_id][] = $otherNames[$r->project_id] ?? $r->project_id;
            }

            $monthCount = Assignment::whereBetween('date', [
                $date->copy()->startOfMonth()->format('Y-m-d'),
                $date->copy()->endOfMonth()->format('Y-m-d'),
            ])
                ->where('status', '!=', 'キャンセル')
                ->onLiveProject()
                ->selectRaw('staff_id, count(*) as c')
                ->groupBy('staff_id')
                ->pluck('c', 'staff_id')
                ->all();
        }

        // ── 自動アサインの「頭脳」に渡す材料（C-5）──
        // リピート継続：このお客様の前回の案件に入った人（加点）。
        // 正本＝RepeatHistory（「リピート案件」のチェックが無くても前回があれば効く・2026-11-16 小沼さん）。
        // 回数も渡す（2026-11-25 上乗せ制＝入った回数ぶん点を足す）。
        $repeatInfo = \App\Support\RepeatHistory::forProjects([$project], false)[(string) $project->id] ?? [];
        $repeatStaffIds = $repeatInfo['staffIds'] ?? [];
        // コンテンツ経験の一致判定に使う「この案件のコンテンツ名」。
        $contentIds = is_array($project->content_ids) ? array_filter($project->content_ids) : [];
        $contentNames = $contentIds
            ? Content::whereIn('id', $contentIds)->pluck('content_name')->all()
            : [];
        // NGペアの判定（両方向・id で比べる）。正本＝App\Support\NgPairs（2026-10-07）。
        $ngPairs = NgPairs::load();

        // 連日イベント（同じ案件を何日かに分けて開催）の「ほかの日」にエントリーしている人。
        // 2026-09-15 baba「複数出れる方を優先します」（FBシート No.16）。
        // ⚠ まとまりの見分け方の正本＝App\Support\ProjectSeries。ここで数え直さない。
        $siblingIds = ProjectSeries::siblingIds($project);
        $seriesEntryIds = $siblingIds
            ? Application::whereIn('project_id', $siblingIds)->pluck('staff_id')->unique()->all()
            : [];

        // 前泊の前日・後泊の翌日が×の人（2026-10-14・FBシート No.23）。正本＝App\Support\StayDayCheck。
        $stayNg = StayDayCheck::map([$project], Person::staff()->pluck('id')->all())[$project->id] ?? [];

        $scorer = (new AssignmentScorer(
            $project, $date, $wish, $sameDay, $monthCount, $repeatStaffIds, $contentNames, self::MONTH_CAP,
            $seriesEntryIds
        ))->setRepeatCounts($repeatInfo['staffCounts'] ?? [])->setProjectMembers(array_keys($existing), $ngPairs)->setStayNg($stayNg)
            // アサイン率（その月に出られると示した日のうち入れた日の割合）が低い人を上へ（2026-11-11 小沼さん）。正本＝AssignRate
            ->setAssignRate($assignRate = $date ? AssignRate::forMonth($date) : []);

        // ── 候補スタッフを拠点で絞る（全拠点運用・2026-08-05 baba確定＝アサイン画面は第1弾）──
        // 管理者以上はスイッチで選んだ拠点（未選択＝全拠点）、一般社員は自拠点固定。null＝絞らない。
        // 理由＝ヘルプは「案件を自拠点に持ってきて自拠点のスタッフを入れる」運用なので、候補は自拠点で足りる。
        // ⚠ すでにこの案件へアサインされている人は、拠点が違っても必ず残す
        //    （保存は「チェックが入っている人で上書き」なので、候補から消えると保存時に外れてしまう）。
        $officeScope = OfficeScope::filter($request);
        $assignedIds = array_keys($existing);

        // スタッフ名簿。区分・できる役割・NG・この日の希望＋「おすすめ度（点数・理由）」も一緒に。
        // 並びは「おすすめ順（点数の高い順）」。NG該当（この日NG・NGペア同席）は末尾へ回す。
        // ＋東北の案件を東北で見ているときは、エントリーした東京のスタッフも名簿に出す（2026-11-20 小沼さん決定）。
        //   東北の案件は東京のスタッフにも募集を出すので、その応募者を東北の担当が候補にできるように。
        //   出してよいかの判定はエントリー一覧と同じ正本（StaffOfficeReach::applicantShown）。
        $reachEntrantIds = $entries
            ? Person::whereIn('id', array_keys($entries))->get(['id', 'office'])
                ->filter(fn (Person $x) => StaffOfficeReach::applicantShown($x, $officeScope, $project))
                ->pluck('id')->all()
            : [];
        $staff = OfficeScope::applyToPeople(Person::staff(), $officeScope, array_merge($assignedIds, $reachEntrantIds))
            // 退職した人は候補に出さない。この案件に入っている人は残す（2026-10-16 baba決定・正本＝Person::inService）。
            ->inService($assignedIds)
            ->with(['roleEligibilities', 'ngRelations'])
            ->orderByDesc('experience_count')
            ->get()
            ->map(function (Person $p) use ($wish, $entries, $scorer, $ngPairs, $assignRate) {
                $can = $p->roleEligibilities->pluck('position')->all();
                // 「できる役割」バッジは D・MC・OP・軍師 だけ表示（FC・CK等は全員できるので出さない／baba 2026-07-17）。
                $canShown = array_values(array_filter($can, fn ($k) => in_array($k, self::CAN_SHOWN, true)));
                // OPはオンライン/リアルの区別（B案）を付ける。未設定は「OP（音響）」のまま。
                $posLabels = array_map(function ($k) use ($p) {
                    if ($k === 'OP') {
                        $fl = $this->opFlavor($p);

                        return $fl !== '' ? ('OP'.$fl) : AssignmentRole::label('OP');
                    }

                    return AssignmentRole::label($k);
                }, $canShown);
                $eval = $scorer->evaluate($p);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'level' => $p->skill_level ?? '—',
                    'exp' => $p->experience_count ?? 0,
                    'exclusive' => (bool) $p->is_exclusive,
                    // 臨時スタッフ（インターン・知り合いの助っ人など・2026-08-25 baba）。
                    'spot' => (bool) $p->is_spot,
                    'posLabels' => $posLabels,
                    'posCodes' => $can,   // 自動仮置きで「この役割ができる人か」を判定するため
                    // NGの相手の氏名（両方向＝相手の側にだけ書いてあっても入る・名簿の氏名にそろえてある）。
                    // ⚠ 画面の「選んだ人どうしのNG」と「✨自動で仮置き」は、この氏名と data-name を比べる。
                    'ng' => $ngPairs->partnerNames((string) $p->id),
                    'wish' => $wish[$p->id] ?? null,
                    // この案件にエントリーしたか（＋本人の一言）。
                    'entry' => array_key_exists($p->id, $entries),
                    'entryNote' => (string) ($entries[$p->id] ?? ''),
                    // ⚠ この案件に「入れてよい候補」か（2026-09-15・FBシート No.17/18）。
                    //   ＝エントリーした人 または その日を希望・稼働可にした人。
                    //   月まとめ自動アサインの candidatesFor() と同じ考え方にそろえてある。
                    //   絞り込みのチェックボックスも、✨自動で仮置きも、**この1つの印だけ**を見る。
                    //   （以前は絞り込みが稼働可しか見ておらずエントリーした人が消え、
                    //     自動で仮置きは隠れている行まで拾って、応募も稼働可でもない人を入れていた）
                    'eligible' => array_key_exists($p->id, $entries)
                        || in_array($wish[$p->id] ?? null, ['希望', '稼働可'], true),
                    // アサイン率（例 10%（1/10日））。その月に出られる日も入れた日も無い人は空＝「—」。
                    'assignRate' => isset($assignRate[$p->id]) ? AssignRate::label($assignRate[$p->id]) : '',
                    'assignRatePct' => isset($assignRate[$p->id]) ? (int) round($assignRate[$p->id]['rate'] * 100) : null,
                    'score' => $eval['score'],
                    'reasons' => $eval['reasons'],
                    'warnings' => $eval['warnings'],
                    'blocked' => $eval['blocked'],
                    'blockReason' => $eval['blockReason'],
                ];
            })
            ->sortByDesc('score')
            ->sortBy(fn ($s) => $s['blocked'] ? 1 : 0)   // NG該当は末尾（PHP8の安定ソートで点数順は保たれる）
            ->values();

        // ── ポジション雛型（コンテンツ×規模 → 必要ポジション人数）──
        // マスタ（content_role_requirements）に人数が登録されていれば、D×1・MC×2… の「枠」を出す。
        // 未登録なら空配列＝画面は従来どおり（全スタッフ一覧＋役割セレクト）で使える。
        $roleReq = $this->positionTemplate($project);
        // 備考（担当）・巡回つきの内訳（必要アサイン人数リスト由来）。枠の下に見せる。
        $roleDetail = $this->positionDetail($project);
        // 担当メモ入力の候補（datalist用）＝このコンテンツ×規模で使われる備考の一覧（軍師／サポ 等）。
        $noteOptions = $this->noteOptions($project);

        // すでに役割つきで入っている人数を役割ごとに数える（枠の初期「現在◯」＝サーバ側の目安）。
        // 画面側でチェック／役割を動かすとJSで即時に上書きされる。
        $roleAssigned = [];
        foreach ($existing as $info) {
            $r = $info['role'] ?? '';
            if ($r !== '' && ($info['status'] ?? '') !== 'キャンセル') {
                $roleAssigned[$r] = ($roleAssigned[$r] ?? 0) + 1;
            }
        }

        // この案件に入っている社員（D/SD/FC など・2026-12-07 小沼さん「社員も表示してほしい」）。
        // 下の一覧はスタッフだけなので、社員は見出しに「見るだけ」で並べる。
        // ⚠ 保存は社員の行を消さない（save() の案A）ので、ここに出しても保存で外れることはない。
        $employeeRows = [];
        $employeePatrol = 0;   // 社員の巡回数の合計（下の「巡回 合計」に足す・2026-12-07）
        $nonStaffIds = array_diff(array_keys($existing), $staff->pluck('id')->map(fn ($v) => (string) $v)->all());
        if ($nonStaffIds) {
            $emps = Person::employees()->whereIn('id', $nonStaffIds)->pluck('name', 'id');
            foreach ($existing as $sid => $info) {
                if (! isset($emps[$sid]) || ($info['status'] ?? '') === 'キャンセル') {
                    continue;
                }
                $roles = array_filter([$info['role'] ?? '', $info['role2'] ?? '']);
                $employeePatrol += \App\Support\PatrolCount::of($info['patrol'] ?? null, $info['note'] ?? '');
                $employeeRows[] = [
                    'name' => $emps[$sid],
                    'role' => implode('兼', $roles),   // 「D」「SD兼OP」のように短い記号のまま（アサイン表のコピーと同じ）
                    'kari' => ($info['status'] ?? '') === '仮',
                ];
            }
        }

        return view('assignment', [
            'project' => $project,
            'employeeRows' => $employeeRows,
            'employeePatrol' => $employeePatrol,
            'contentName' => $contentName,
            'date' => $date,
            'staff' => $staff,
            'existing' => $existing,
            'roleLabels' => AssignmentRole::positionLabels(),
            'roleReq' => $roleReq,
            'roleDetail' => $roleDetail,
            // 枠が出せないとき（ポジション別人数が未登録）に見せる目標人数。
            // 案件の運営人数が未入力なら既定5名（スタッフ画面の表示と同じ考え方・2026-08-20 baba）。
            // 計算に使う数（範囲なら多いほう）。未入力のときは5名として扱う（今までどおり）。
            'needTotal' => ((int) ($project->required_count ?? 0)) > 0 ? (int) $project->required_count : 5,
            'needIsDefault' => ((int) ($project->required_count ?? 0)) <= 0,
            // 画面に出す文字。「6〜8」のような範囲はそのまま見せる（2026-08-25 baba）。
            'needLabel' => Headcount::label($project->required_count_min, $project->required_count),
            // そのうちIKUSAが出す人数の添え書き（2026-09-18 baba要望）。
            // ⚠ 文言は App\Support\Headcount::ikusaNote が正本（画面ごとに書かない）。
            'needIkusaNote' => Headcount::ikusaNote($project->ikusa_count_min, $project->ikusa_count),
            'noteOptions' => $noteOptions,
            'roleAssigned' => $roleAssigned,
            'sameDay' => $sameDay,
            'monthCount' => $monthCount,
            'monthCap' => self::MONTH_CAP,
            'officeScope' => $officeScope,   // 今絞っている拠点（null＝全拠点）。画面の注記に使う。
            // 臨時スタッフ（インターン・知り合いの助っ人など）を、この画面から足せるようにした
            // （2026-08-25 baba）。⚠ 名簿への登録は管理者以上なので、ボタンもその人にだけ出す。
            'canAddSpot' => in_array(optional(Auth::user())->permission, ['manager', 'admin'], true),
            // 足した直後は、その人にチェックを入れた状態で開く
            // （足しただけで保存を押すと消えてしまうため）。
            'addedId' => (string) request()->query('added', ''),
            // 派遣依頼（2026-09-16 baba要望）。この画面は名簿から人を選ぶ画面なので、
            // 派遣は下の一覧には出てこない＝「何名は派遣で埋めたか」が分からなかった。
            // ⚠ ここは見るだけ。頼む・直すのは日別ボードの「＋派遣」と「派遣一覧」。
            'dispatches' => $dispatchRows = DispatchRows::forProject($project->id),
            // 派遣で埋まっている人数（依頼中＋確定・派遣10名＝10名・2026-09-29）。選ぶ人数はこれを引いて数える。
            'dspLive' => $dspLive = DispatchRows::liveCount($dispatchRows),
            // 必要人数のうち、この画面で選ばなくてよい人数の内訳（派遣・社員。2026-12-07 社員も人数に入れる）。
            'needOutNote' => implode('・', array_filter([
                $dspLive > 0 ? '派遣 '.$dspLive.'名' : '',
                count($employeeRows) > 0 ? '社員 '.count($employeeRows).'名' : '',
            ])),
        ]);
    }

    /**
     * この案件の「必要ポジション人数（雛型）」を返す＝[役割コード => 人数]。
     *
     * 元データは content_role_requirements（コンテンツ×規模×ポジション×人数）。
     * 案件が複数コンテンツ（projects.content_ids は配列）なら、同じ規模の行を役割ごとに合計する。
     * コンテンツ未指定・規模未設定・人数未登録のときは空配列（＝枠を出さず従来どおり）。
     */
    private function positionTemplate(Project $project): array
    {
        // ⚠ 中身は App\Support\PositionTemplate が正本（2026-09-07 に外へ出した）。
        //   月まとめ自動アサインでも同じ計算を使うので、ここに書き戻さないこと。
        return PositionTemplate::of($project);
    }

    /**
     * 必要ポジションの「担当内訳」＝[役割コード => ['label'=>, 'items'=>[['note'=>,'patrol'=>,'count'=>], ...]]]。
     * content_role_requirements の note（備考）・patrol（巡回）を、役割×備考でまとめる。
     * 備考のあるものだけ返す（D/MC/OP のような指定なしの枠は「ポジション枠」の数字で足りるため）。
     */
    private function positionDetail(Project $project): array
    {
        $contentIds = is_array($project->content_ids) ? array_filter($project->content_ids) : [];
        $scale = PositionTemplate::scaleOf($project);   // 参加人数で決める（2026-12-07）
        if (empty($contentIds) || ! $scale) {
            return [];
        }

        $rows = ContentRoleRequirement::whereIn('content_id', $contentIds)
            ->where('scale', $scale)
            ->where('count', '>', 0)
            ->orderBy('sort_order')
            ->get(['position', 'count', 'note', 'patrol']);

        // 役割 → 「備考|巡回」キー → 件数 を集計。
        $agg = [];
        foreach ($rows as $r) {
            if (! AssignmentRole::isValid($r->position)) {
                continue;
            }
            $note = trim((string) ($r->note ?? ''));
            $patrol = $r->patrol;
            if ($note === '' && $patrol === null) {
                continue;   // 指定なしの枠は内訳に出さない（枠の数字で十分）
            }
            $key = $note.'|'.($patrol ?? '');
            if (! isset($agg[$r->position][$key])) {
                $agg[$r->position][$key] = ['note' => $note, 'patrol' => $patrol, 'count' => 0];
            }
            $agg[$r->position][$key]['count'] += (int) $r->count;
        }

        // 表示順は AssignmentRole の定義順。
        $out = [];
        foreach (array_keys(AssignmentRole::LABELS) as $code) {
            if (empty($agg[$code])) {
                continue;
            }
            $out[] = [
                'label' => AssignmentRole::label($code),
                'items' => array_values($agg[$code]),
            ];
        }

        return $out;
    }

    /**
     * 担当メモ入力の候補（datalist用）＝このコンテンツ×規模で使われている備考の一覧。
     * 例：['軍師', 'サポ', '全体サポ']。自由入力もできるが、よく使う語をワンタップで選べるようにする。
     *
     * @return list<string>
     */
    private function noteOptions(Project $project): array
    {
        $contentIds = is_array($project->content_ids) ? array_filter($project->content_ids) : [];
        $scale = PositionTemplate::scaleOf($project);   // 参加人数で決める（2026-12-07）
        if (empty($contentIds) || ! $scale) {
            return [];
        }

        return ContentRoleRequirement::whereIn('content_id', $contentIds)
            ->where('scale', $scale)
            ->whereNotNull('note')
            ->where('note', '!=', '')
            ->orderBy('sort_order')
            ->pluck('note')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** アサインを保存（いま選ばれている人で、その案件×その日を上書き）。 */
    public function save(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string'],
            'status' => ['required', 'in:仮,確定'],
            'staff_ids' => ['nullable', 'array'],
            'staff_ids.*' => ['string'],
            'role' => ['nullable', 'array'],
            'role2' => ['nullable', 'array'],         // 兼任＝サブ役割（staff_id => 役割コード）
            'note' => ['nullable', 'array'],          // 担当メモ（staff_id => 軍師/サポ 等）
            'patrol' => ['nullable', 'array'],         // 巡回数（staff_id => 数値）
            'remark' => ['nullable', 'array'],         // 備考（staff_id => 一言・自由記入）
        ]);

        $project = Project::find($data['project_id']);
        if (! $project) {
            return redirect('/projects')->with('status', 'アサインする案件が見つかりませんでした。');
        }
        // 拠点チェック（他拠点の案件をURL直打ちで書き換えられないようにする）。
        ProjectAccess::authorize($project);
        if (! $project->start_date) {
            return redirect('/project-assign?project='.urlencode($project->id))
                ->with('status', '⚠ この案件は開催日が未設定です。先に案件登録で日付を入れてからアサインしてください。');
        }

        $date = $project->start_date->format('Y-m-d');
        $staffIds = $data['staff_ids'] ?? [];
        $roles = $data['role'] ?? [];
        $roles2 = $data['role2'] ?? [];
        $notes = $data['note'] ?? [];
        $patrols = $data['patrol'] ?? [];
        $remarks = $data['remark'] ?? [];
        $now = Carbon::now();

        // 「いま選ばれている人」で、その案件×その日 を上書き保存する（外した人は削除）。
        DB::transaction(function () use ($project, $date, $staffIds, $roles, $roles2, $notes, $patrols, $remarks, $data) {
            // date は 'date' キャストで時刻付き保存になり得るため、日付部分だけで照合する
            // （quickToggle と同じ考え方。where('date',$date) だと空振りして再登録が unique 制約で 500 になる）。
            //
            // ⚠ 消すのは「この画面が扱う人」の行だけにする（案A・baba 2026-08-06 確定）。
            //    この画面の一覧に出るのはスタッフ（people.role='staff'）だけなので、
            //    社員の行（D/SD/FC＝D決め画面で決めたもの）まで消すと、チェックの付け直しで
            //    復活できず「アサインを保存したらDが消える」事故になっていた。
            //    ＝スタッフの行（＋今回送られてきた人の行）だけを消してから作り直す。
            Assignment::where('project_id', $project->id)
                ->whereDate('date', $date)
                ->where(function ($q) use ($staffIds) {
                    $q->whereIn('staff_id', Person::staff()->select('id'));
                    if ($staffIds) {
                        $q->orWhereIn('staff_id', $staffIds);
                    }
                })
                ->delete();

            foreach ($staffIds as $sid) {
                Assignment::create([
                    'project_id' => $project->id,
                    'staff_id' => $sid,
                    'date' => $date,
                    // 正規の役割コード以外（空・別表記）は「役割なし（''）」に倒す＝表記ゆれを入れない
                    // 🧪お試しスタッフはD・SDにしない（2026-12-17 小沼さん）＝FCに倒す。
                    'role' => $this->trialSafeRole($sid, AssignmentRole::isValid($roles[$sid] ?? null) ? $roles[$sid] : ''),
                    'role2' => $this->trialSafeRole($sid, AssignmentRole::isValid($roles2[$sid] ?? null) ? $roles2[$sid] : null),  // 兼任（無効・空はnull）
                    'note' => $this->cleanNote($notes[$sid] ?? null),      // 担当メモ（軍師/サポ 等）
                    'patrol' => $this->cleanPatrol($patrols[$sid] ?? null), // 巡回数（数値・空はnull）
                    'remark' => $this->cleanRemark($remarks[$sid] ?? null), // 備考（一言・自由記入）
                    'status' => $data['status'],
                    // 誰が・いつ（＋確定なら確定の記録）は AssignmentStamp の1か所で付ける。
                ] + AssignmentStamp::forCreate($data['status']));
            }
            // まとめて消したぶんは Assignment の見張りを通らない＝Dを外したとき用に、ここで写しの合わせ直しを予約する。
            \App\Support\DirectorSync::queueRefresh($project->id);
        });

        $n = count($staffIds);

        return redirect('/project-assign?project='.urlencode($project->id))
            ->with('status', "「{$project->project_name}」に {$n}名を「{$data['status']}」で保存しました（{$date}）。");
    }

    /** 担当メモを整える（前後空白を除去。空文字は null）。 */
    private function cleanNote($v): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? null : mb_substr($s, 0, 100);   // 念のため長さ上限
    }

    /** 巡回数を整える（数値だけ。空・非数値・0未満は null）。 */
    private function cleanPatrol($v): ?int
    {
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return null;
        }
        $n = (int) $v;

        return $n < 0 ? null : $n;
    }

    /** OPのオンライン/リアル可を短い接尾辞にする（B案）。未設定は空文字。 */
    private function opFlavor(Person $p): string
    {
        if ($p->op_online && $p->op_real) {
            return '（オ/リ）';
        }
        if ($p->op_online) {
            return '（オンライン）';
        }
        if ($p->op_real) {
            return '（リアル）';
        }

        return '';
    }

    /** 備考（一言）を整える（前後空白を除去。空文字は null。長すぎは切り詰め）。 */
    private function cleanRemark($v): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? null : mb_substr($s, 0, 200);
    }

    /**
     * エントリー一覧からの1人ぶんアサイン切替（A案）。
     * 「月ごと」の表でセルをクリックしたときに呼ばれ、その案件×その人（×本番日）を
     * assignments に1行だけ追加（assign）／削除（unassign）する。
     * 上書き一括保存の save() とは違い、他の人のアサインには触らない（1セルだけ動かす）。
     */
    public function quickToggle(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string'],
            'staff_id' => ['required', 'string'],
            'action' => ['required', 'in:assign,unassign'],
            'role' => ['nullable', 'string'],
            'role2' => ['nullable', 'string'],      // 兼任＝サブ役割。送られたときだけ更新。
            'status' => ['nullable', 'in:仮,確定'],
            'note' => ['nullable', 'string'],       // 担当メモ（軍師/サポ 等）。送られたときだけ更新。
            'patrol' => ['nullable'],               // 巡回数（数値／空）。送られたときだけ更新。
            'remark' => ['nullable', 'string'],     // 備考（一言）。送られたときだけ更新。
            // 書いてある枠（project_slots）に入れたとき（2026-12-03 小沼さん「備考に書いたことを日別ボードにも出して、そこにアサインできる」）。
            // 枠の役割・担当・巡回・備考を人に引き継いで、枠は消す（同じ役の行が2つ並ばないように）。
            'slot_id' => ['nullable', 'integer'],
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
        $sid = $data['staff_id'];

        // 同じ案件×人×日は1行だけ（unique制約）。date は 'date' キャストで時刻付き保存になるため
        // 取りこぼし防止に whereDate（日付部分だけ）で照合する（D決めの500対策と同じ考え方）。
        $existing = Assignment::where('project_id', $project->id)
            ->where('staff_id', $sid)
            ->whereDate('date', $date)
            ->first();

        if ($data['action'] === 'assign') {
            // 書いてある枠から入れたとき：送られてこなかった項目は枠の中身を使う（送られた項目が先）。
            $slot = ! empty($data['slot_id'])
                ? ProjectSlot::where('project_id', $project->id)->find($data['slot_id'])
                : null;
            if ($slot) {
                if (! AssignmentRole::isValid($data['role'] ?? null)) {
                    // 枠にポジションが無ければいったん FC（2026-12-03 小沼さん）。
                    $data['role'] = AssignmentRole::isValid($slot->role) ? $slot->role : 'FC';
                }
                foreach (['note', 'patrol', 'remark'] as $k) {
                    $v = $slot->{$k};
                    if (! $request->has($k) && $v !== null && $v !== '') {
                        $data[$k] = (string) $v;
                        $request->merge([$k => (string) $v]);   // 下の「送られたときだけ更新」に乗せる
                    }
                }
            }
            $role = AssignmentRole::isValid($data['role'] ?? null) ? $data['role'] : '';
            $role = (string) $this->trialSafeRole($sid, $role);   // 🧪お試しスタッフはD・SDにしない（2026-12-17）
            $status = $data['status'] ?? '確定';
            // note/patrol/remark/role2 は「送られてきたキーだけ」更新する（役割だけ変える操作で担当・備考・兼任を消さないため）。
            $note = $this->cleanNote($data['note'] ?? null);
            $patrol = $this->cleanPatrol($data['patrol'] ?? null);
            $remark = $this->cleanRemark($data['remark'] ?? null);
            $role2 = $this->trialSafeRole($sid, AssignmentRole::isValid($data['role2'] ?? null) ? $data['role2'] : null);
            if ($existing) {
                $update = [
                    'status' => $status,
                    'role' => $role !== '' ? $role : $existing->role,
                ];
                if ($request->has('note')) {
                    $update['note'] = $note;
                }
                if ($request->has('patrol')) {
                    $update['patrol'] = $patrol;
                }
                if ($request->has('remark')) {
                    $update['remark'] = $remark;
                }
                if ($request->has('role2')) {
                    $update['role2'] = $role2;   // 兼任（空・無効は null＝解除）
                }
                // 仮→確定に上げた（または確定→仮に戻した）ときだけ確定の記録を動かす。
                $existing->update($update + AssignmentStamp::forUpdate($existing, $status));
            } else {
                Assignment::create([
                    'project_id' => $project->id,
                    'staff_id' => $sid,
                    'date' => $date,
                    'role' => $role,
                    'role2' => $role2,
                    'note' => $note,
                    'patrol' => $patrol,
                    'remark' => $remark,
                    'status' => $status,
                ] + AssignmentStamp::forCreate($status));
            }

            // ⚠ 他拠点の人を入れたら「ヘルプ」として記録する（2026-09-09 baba要望）。
            //   記録しないと、拠点別の集計から「手伝ってもらった事実」が抜ける。
            //   決まりの正本＝App\Support\CrossOfficeHelp（すでにある記録は上書きしない）。
            $helped = CrossOfficeHelp::record($project, Person::find($sid));

            // 枠は人に引き継いだので消す（「D決め」のイベプラ待ちの目印もここで消える）。
            $slot?->delete();

            return response()->json([
                'ok' => true, 'assigned' => true, 'status' => $status,
                // 画面でお知らせを出すため（新しくヘルプとして記録したときだけ true）。
                'help_recorded' => $helped,
                'note' => $existing ? $existing->fresh()->note : $note,
                'patrol' => $existing ? $existing->fresh()->patrol : $patrol,
                'remark' => $existing ? $existing->fresh()->remark : $remark,
                'role2' => $existing ? $existing->fresh()->role2 : $role2,
            ]);
        }

        // unassign：その行を消す（応募＝applications はそのまま＝また〇に戻る）。
        if ($existing) {
            $existing->delete();
        }

        return response()->json(['ok' => true, 'assigned' => false, 'status' => null]);
    }

    /**
     * スタッフのエントリーを社員が外す（POST /entries/withdraw）。2026-12-10 小沼さん
     * 「スタッフ側じゃなくてアサイン側でもエントリーをとりはずしできるように」。
     *
     * ・消すのは applications の1行（その人×その案件）だけ。スタッフ画面の「取り消す」と同じ結果。
     * ・アサイン（assignments）には触らない＝アサイン済みの人はメンバーのまま（外すのは別の操作）。
     * ・拠点の門は quickToggle と同じ（他拠点の案件はURL直打ちでも消せない）。
     * ・誰が外したかを記録に残す（「エントリーが消えた」と言われたときに追えるように）。
     */
    public function withdrawEntry(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string'],
            'staff_id' => ['required', 'string'],
        ]);

        $project = Project::find($data['project_id']);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません。'], 404);
        }
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }

        $deleted = Application::where('project_id', $project->id)
            ->where('staff_id', $data['staff_id'])
            ->delete();

        \Illuminate\Support\Facades\Log::info('entry withdrawn by employee', [
            'by' => Auth::id(),
            'staff_id' => $data['staff_id'],
            'project_id' => $project->id,
            'deleted' => $deleted,
        ]);

        return response()->json(['ok' => true, 'withdrawn' => $deleted > 0]);
    }

    /**
     * この案件のメンバーを全員「確定」にする（POST /projects/confirm-members）。2026-08-26 baba要望。
     *
     * 【なぜ要るか】
     * 「公開」と「その人が確定か」は別のもので、公開してもメンバーは自動で確定にならない。
     * ⚠ そのため「公開したのにスタッフの画面に出ない」（＝仮のままだった）が起きていた。
     * 日別ボードの「✓確定にする」「📣スタッフに公開」から呼んで、その場で全員を確定にする。
     *
     * ・対象＝その案件・その開催日の、キャンセル以外で「仮」のアサインだけ
     * ・すでに確定の人は触らない（確定した日時の記録を上書きしないため）
     * ・公開したあとで足した人は「仮」から始まる。日別ボードの公開ずみカードに出る
     *   「✓ 仮の◯名を確定にする」からもここを呼ぶ（2026-08-28。前は名前の横の「仮」を
     *   1人ずつ押すしかなかった）。1人だけ確定にしたいときは従来どおり名前の横の「仮」。
     */
    public function confirmMembers(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string'],
            // only=employee のときは**社員だけ**確定にする（2026-09-03 baba要望
            // 「日別ボードで社員をまとめて確定にするボタンが欲しい」）。
            // ⚠ 社員はスタッフ画面への公開に関係ないので、先に確定にしてしまいたい、が背景。
            //   省略したときは今までどおり全員（公開のときの動きを変えない）。
            'only' => ['nullable', 'in:employee,staff'],
        ]);

        $project = Project::find($data['project_id']);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません。'], 404);
        }
        // 拠点チェック（保存の入口で必ず通す）。
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }
        if (! $project->start_date) {
            return response()->json(['ok' => false, 'message' => 'この案件は開催日が未設定です。'], 422);
        }

        $date = $project->start_date->format('Y-m-d');
        $rows = Assignment::where('project_id', $project->id)
            ->whereDate('date', $date)
            ->where('status', '仮')
            ->get();

        // 社員だけ／スタッフだけに絞る（2026-09-03）。
        // ⚠ 名簿に無いIDは「スタッフ」として扱う＝社員だけ確定のときに巻き込まない。
        //   派遣は assignments に入らないのでここには来ない。
        $only = (string) ($data['only'] ?? '');
        if ($only !== '') {
            $roles = Person::whereIn('id', $rows->pluck('staff_id')->unique())->pluck('role', 'id');
            $rows = $rows->filter(fn ($r) => (string) ($roles[$r->staff_id] ?? 'staff') === $only)->values();
        }

        // ⚠ 1件ずつ save する（まとめて update すると保存イベントが動かず、
        //   確定の記録＝confirmed_at / confirmed_by が付かない）。
        foreach ($rows as $row) {
            $row->update(['status' => '確定'] + AssignmentStamp::forUpdate($row, '確定'));
        }

        return response()->json(['ok' => true, 'confirmed' => $rows->count()]);
    }
    /**
     * その月ぶんを、まとめて「確定」にする（2026-09-03 baba要望）。
     *
     * 【使う場面】D決めが終わってOKが出て、セールスにも共有した → その月ぶんを確定にする。
     *   ⚠ 案件を1つずつ開いて確定にしていくのが手間だった、が背景。
     *
     * ⚠ 既定は **社員だけ**（only=employee）。スタッフまで確定にすると、
     *   まだ声を掛けていない方の画面に案件が出てしまい、公開の段取りが崩れる。
     * ⚠ dry=1 のときは**書き込まず**、何名になるかと名前だけ返す
     *   （押す前に「誰が確定になるか」を人が読めるようにするため）。
     * ⚠ 拠点は必ず見る。他拠点の案件をURL直打ちで確定にできないようにする。
     */
    public function confirmMonth(Request $request)
    {
        $data = $request->validate([
            'ym' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'only' => ['nullable', 'in:employee,staff'],
            'office' => ['nullable', 'string', 'max:50'],
            'dry' => ['nullable', 'boolean'],
        ], [], ['ym' => '対象の月']);

        $only = (string) ($data['only'] ?? 'employee');
        $dry = (bool) ($data['dry'] ?? false);

        try {
            $start = Carbon::createFromFormat('Y-m-d', $data['ym'].'-01')->startOfMonth();
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => '対象の月が正しくありません。'], 422);
        }
        $end = $start->copy()->endOfMonth();

        // その月の「仮」のアサイン。⚠ 拠点で見てよい案件だけに絞る。
        $rows = Assignment::whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->where('status', '仮')
            ->get();

        if ($rows->isEmpty()) {
            return response()->json(['ok' => true, 'confirmed' => 0, 'names' => [], 'message' => 'この月に「仮」の担当はいません。']);
        }

        $projects = Project::whereIn('id', $rows->pluck('project_id')->unique())->get()->keyBy('id');
        $people = Person::whereIn('id', $rows->pluck('staff_id')->unique())->get()->keyBy('id');

        $rows = $rows->filter(function (Assignment $r) use ($projects, $people, $only) {
            $p = $projects->get($r->project_id);
            if (! $p || ! ProjectAccess::canEdit($p)) {
                return false;   // 他拠点の案件は触らない
            }
            // ⚠ 名簿に無いIDは「スタッフ」として扱う＝社員だけのときに巻き込まない。
            return (string) (optional($people->get($r->staff_id))->role ?? 'staff') === $only;
        })->values();

        $names = $rows->map(fn (Assignment $r) => optional($people->get($r->staff_id))->name ?? $r->staff_id)
            ->unique()->sort()->values()->all();

        if ($dry) {
            return response()->json(['ok' => true, 'confirmed' => $rows->count(), 'names' => $names, 'dry' => true]);
        }

        // ⚠ 1件ずつ save する（まとめて update すると保存イベントが動かず、
        //   確定の記録＝confirmed_at / confirmed_by が付かない）。
        foreach ($rows as $row) {
            $row->update(['status' => '確定'] + AssignmentStamp::forUpdate($row, '確定'));
        }

        return response()->json(['ok' => true, 'confirmed' => $rows->count(), 'names' => $names]);
    }

    /**
     * 🧪お試しスタッフ（社員がなりかわる子）はD・SDにしない（2026-12-17 小沼さん）＝FCに倒す。
     * D・SDになると、カレンダー招待やチャットワークの催促の宛先になってしまうため。ほかの人・ほかの役割はそのまま返す。
     */
    private function trialSafeRole(string $staffId, ?string $role): ?string
    {
        return TrialStaff::isTrial($staffId) && in_array($role, [AssignmentRole::D, AssignmentRole::SD], true)
            ? AssignmentRole::FC : $role;
    }
}
