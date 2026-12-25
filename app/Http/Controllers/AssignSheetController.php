<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\ContentDifficulty;
use App\Models\ContentRoleRequirement;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectShare;
use App\Models\ProjectSlot;
use App\Support\AssignmentRole;
use App\Support\AssignSlots;
use App\Support\Departments;
use App\Support\DispatchRows;
use App\Support\Headcount;
use App\Support\OfficeScope;
use App\Support\PositionTemplate;
use App\Support\ProjectAccess;
use App\Support\ProjectContentName;
use App\Support\ProjectScale;
use App\Support\ShiftWish;
use App\Support\WorkSpan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * アサイン表（/assign-sheet）。
 *
 * ねらい：これまで別々だった「案件一覧」と「スタッフアサイン」を1画面にまとめ、
 * 現場で使っている “東京アサイン表”（Excel雛型）と同じ「1案件＝縦カード」を横に並べて、
 * 案件情報と割り当てメンバー（名前＋ポジション）を一緒に見られるようにする。
 *
 * データ元：案件＝projects／メンバー＝assignments（既存の実データ）。
 * v1は「見るだけ」（月を選んで表示・並べ替え・絞り込み）。この画面から直接のアサイン変更はしない。
 */
class AssignSheetController extends Controller
{
    /** 役割コード → 表示ラベル（P列）。assignments.role の値に対応（AssignBoardController と揃える）。 */
    private const POS_LABELS = [
        'D' => 'D', 'SD' => 'SD', 'MC' => 'MC', 'OP' => 'OP',
        'FC' => 'FC', 'CK' => 'CK', 'RP' => '受付', 'SP' => '軍師・サポーター',
    ];

    /** メンバーを並べる優先順（Excelの並び＝D→SD→MC→OP→…に合わせる）。 */
    // メンバーの並び順＝上から D → (SD) → MC → OP → FC → CK → 軍師/サポ(SP/GUN) → 受付(RP/UKE)。
    private const POS_PRIORITY = ['D', 'SD', 'MC', 'OP', 'FC', 'CK', 'SP', 'GUN', 'RP', 'UKE'];

    /** 曜日（日本語）。0=日 〜 6=土。 */
    private const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    /** 種別キー → 表示ラベル（日付ヘッダーの色分け）。実施形態(format)から判定する。 */
    private const TYPE_LABELS = [
        'real'   => 'リアル',
        'long'   => 'リアルロング',
        'online' => 'オンライン',
        'basho'  => '場所貸し',
        'tokyo'  => '他拠点⇒東',
        'tohoku' => '東北',
        'help'   => 'ヘルプのみ',
        'taiken' => '体験会',
        'other'  => '',
    ];

    public function index(Request $request)
    {
        // 拠点の表示範囲（全拠点運用・設計書19.2）。管理者以上はスイッチで選んだ拠点、
        // 社員も選べる（見るだけ・2026-12-25 説明会）。null＝全拠点。
        $officeScope = OfficeScope::filterView($request);

        // ログイン中の拠点と、共有を操作できるか（＝アサイン担当＝管理者以上）。
        $myOffice = Auth::user()->office ?: '東京';
        $canManageShare = OfficeScope::canSeeAll();

        // 対象になり得る案件＝完了/下書き以外で、開催日がある案件。
        // 拠点で絞るときは「登録拠点がその拠点」＋「その拠点に共有（ヘルプ/巻き取り）された案件」も含める。
        // ⚠ 2026-10-09：中身を読むのは**選んだ月だけ**（過去のアサイン表の取込で何千件にもなるため）。
        //   月の選択肢は開催日だけ読んで作る＝過去の月も選べるまま。
        $base = fn () => OfficeScope::applyToProjects(Project::query(), $officeScope)
            ->notCancelled()   // キャンセルになった案件は並べない（2026-08-26）
            ->whereNotNull('start_date')
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['完了', '下書き']));

        // 月の選択肢（案件のある年月だけ）。value='2026-07' / label='2026年7月'。
        $months = $base()->pluck('start_date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m'))
            ->unique()
            ->sort()
            ->values()
            ->map(fn (string $ym) => [
                'value' => $ym,
                'label' => Carbon::createFromFormat('Y-m-d', $ym . '-01')->format('Y') . '年'
                    . (int) substr($ym, 5, 2) . '月',
            ]);

        // 表示する月を決める。?month=YYYY-MM が選択肢にあればそれ、無ければ「今月以降で最初の月」。
        $monthValues = $months->pluck('value')->all();
        $requested = (string) $request->query('month', '');
        $current = Carbon::now()->format('Y-m');
        // ⚠ 月を指定せずに開いたとき（左メニューから・開き直し）は、このログインで最後に見ていた月に戻す
        //   （2026-12-17 小沼さん「画面更新したらアサイン表が今月に戻っちゃう」）。覚えるのはログイン中だけ（セッション）。
        $remembered = (string) $request->session()->get('assign_sheet_month', '');
        if (in_array($requested, $monthValues, true)) {
            $selectedMonth = $requested;
            $request->session()->put('assign_sheet_month', $requested);
        } elseif ($requested === '' && in_array($remembered, $monthValues, true)) {
            $selectedMonth = $remembered;
        } else {
            $selectedMonth = collect($monthValues)->first(fn ($m) => $m >= $current)
                ?? (end($monthValues) ?: $current);
        }

        // 選んだ月の案件だけに絞る。
        $monthFrom = Carbon::createFromFormat('Y-m-d', $selectedMonth.'-01')->startOfDay();
        $monthProjects = $base()->with(['director:id,name,department', 'goodsOwner:id,name'])
            ->whereDate('start_date', '>=', $monthFrom->format('Y-m-d'))
            ->whereDate('start_date', '<=', $monthFrom->copy()->endOfMonth()->format('Y-m-d'))
            ->orderBy('start_date')
            ->get()
            // 同じ日は「集合がはやい順」（2026-11-27 小沼さん）。
            // 集合が空・読めない案件はその日のいちばん後ろ。集合も同じなら登録した順（id）。
            // ⚠ 時刻は自由記述なので文字のまま比べない（「9:00」が「10:00」より後ろになる）。
            //   分数への読み替えは App\Support\WorkSpan が正本。
            ->sortBy(fn ($p) => [
                Carbon::parse($p->start_date)->format('Y-m-d'),
                WorkSpan::startMinutes($p->start_time) ?? PHP_INT_MAX,
                $p->id,
            ])
            ->values();

        // ?only=案件ID＝その案件のカード1枚だけ作る（保存したあとの描き直し用・2026-12-17 小沼さん「保存したら重い」）。
        // ⚠ 月まるごと作り直すと、案件が多い月ほど待たされて「保存できたか分からない」になっていた。
        //   カードの番号（No.）は月の中の並び順のまま出す（$noOffset）。この月に無ければ0枚＝画面側が月まるごとに戻す。
        $noOffset = 0;
        $onlyId = trim((string) $request->query('only', ''));   // 案件IDは「P-2026-0723」の形（数字ではない）
        if ($onlyId !== '') {
            $idx = $monthProjects->search(fn (Project $p) => (string) $p->id === $onlyId);
            $monthProjects = $idx === false ? collect() : collect([$monthProjects[$idx]]);
            $noOffset = $idx === false ? 0 : $idx;
        }

        // メンバー（assignments・キャンセル除く）をまとめて引く。
        $projectIds = $monthProjects->pluck('id');
        $assignments = $projectIds->isEmpty()
            ? collect()
            : Assignment::whereIn('project_id', $projectIds)
                ->where('status', '!=', 'キャンセル')
                ->get(['project_id', 'staff_id', 'role', 'role2', 'status', 'note', 'patrol', 'remark']);

        // 関係する人の名前・区分・拠点をまとめて引く（毎回引かない）。拠点はヘルプ表示に使う。
        $people = Person::whereIn('id', $assignments->pluck('staff_id')->unique()->all())
            ->get(['id', 'name', 'role', 'office', 'department'])
            ->keyBy('id');

        $membersByProject = $assignments->groupBy('project_id');

        // 本人メモ（エントリーのときに本人が書いたひとこと）。名前の横に 💬 で出す（2026-11-25 FB No.31）。
        // メモが書いてある分だけ読む。「案件ID|人のID」=> メモ
        $entryNotes = $projectIds->isEmpty()
            ? collect()
            : \App\Models\Application::whereIn('project_id', $projectIds)
                ->whereNotNull('note')->where('note', '!=', '')
                ->get(['project_id', 'staff_id', 'note'])
                ->mapWithKeys(fn ($a) => [$a->project_id.'|'.$a->staff_id => (string) $a->note]);

        // 名前の欄の「希望者」（2026-12-10 小沼さん「アサイン表でもスタッフを選べるように」）。
        // 決まり＝エントリーした人 または その日を〇にした人（案件別アサイン・月まとめ自動アサインと同じ。[[ecs-candidate-gate]]）。
        // 候補の上に並べるだけ＝ほかのスタッフも下に出る（選べなくはしない・小沼さん 12/10「両方」）。
        $wishIdsByProject = $this->wishIdsByProject($monthProjects);

        // 派遣依頼（2026-09-16）。メンバー欄の下に「派遣会社＋人数＋状況（依頼中など）」を出す。
        // ⚠ 名簿（people）には入らない人たちなので、assignments からは絶対に出てこない。
        //   読み方と見せ方の正本＝App\Support\DispatchRows。
        $dispatchesByProject = DispatchRows::forProjects($projectIds);
        // まだ人が決まっていない枠（2026-09-28）。ここで1回だけ読む（案件の数だけ問い合わせない）。
        $slotsByProject = AssignSlots::forProjects($projectIds);

        // この月の案件の「拠点間共有」（ヘルプ/巻き取り）をまとめて引く。案件ごとにまとめる。
        $sharesByProject = $projectIds->isEmpty()
            ? collect()
            : ProjectShare::whereIn('project_id', $projectIds->all())->get()->groupBy('project_id');

        // コンテンツID → 名前（見出し用）。
        $contentNames = Content::pluck('content_name', 'id');

        // ポジション別の「担当内訳」（備考／巡回）の元データをまとめて引く（必要アサイン人数リスト由来）。
        // 案件ごとに content_ids × 規模 で絞れるよう、月内の全コンテンツ分を一括で取っておく（毎回引かない）。
        $allContentIds = $monthProjects
            ->flatMap(fn (Project $p) => is_array($p->content_ids) ? $p->content_ids : [])
            ->filter()->unique()->values();
        $reqByContent = $allContentIds->isEmpty()
            ? collect()
            : ContentRoleRequirement::whereIn('content_id', $allContentIds->all())
                ->where('count', '>', 0)
                ->orderBy('sort_order')
                ->get(['content_id', 'scale', 'position', 'count', 'note', 'patrol'])
                ->groupBy('content_id');

        // コンテンツの種別＝新人ページの難易度表の「種類（リアル／オンライン）」と「分類」（2026-11-11 小沼さん：検索で使いたい）。
        // 台帳につながっている行だけ。content_id => ['リアル', '謎解き脱出', …]
        // 必修・推奨のコンテンツには「新人」「新人必修」「新人推奨」も付ける＝「新人」で探すと新人が経験したほうがいい案件だけ残る（2026-11-11 小沼さん）。
        $contentTags = ContentDifficulty::whereNotNull('content_id')->get(['content_id', 'kind', 'category', 'must', 'recommend'])
            ->groupBy('content_id')
            ->map(fn ($rows) => $rows->flatMap(fn ($r) => [$r->kind, $r->category,
                $r->must ? '新人必修' : null, $r->recommend ? '新人推奨' : null])->filter()->unique()->values()->all());

        $cards = $monthProjects->map(function (Project $p, int $i) use ($contentTags, $membersByProject, $dispatchesByProject, $slotsByProject, $people, $contentNames, $reqByContent, $sharesByProject, $myOffice, $officeScope, $canManageShare, $entryNotes, $wishIdsByProject, $noOffset) {
            // メンバー行（assignments → {name, pos, status, type}）。Dが先頭に来るよう優先順で並べる。
            $members = ($membersByProject->get($p->id) ?? collect())
                ->map(function ($a) use ($people, $entryNotes) {
                    $person = $people->get($a->staff_id);

                    return [
                        'entryNote' => $entryNotes[$a->project_id.'|'.$a->staff_id] ?? '',   // 本人メモ（読むだけ）
                        'name' => $person->name ?? $a->staff_id,
                        'staffId' => $a->staff_id,
                        'roleCode' => $a->role ?: '',
                        'pos' => self::POS_LABELS[$a->role] ?? ($a->role ?: '—'),
                        // 兼任（サブ役割）＝1人で2役（D兼OP等）。他のアサイン画面と同じ assignments.role2（2026-12-10 小沼さん）。
                        'roleCode2' => $a->role2 ?: '',
                        'note' => $a->note ?? '',   // 担当メモ（軍師/サポ 等）
                        'patrol' => $a->patrol,     // 巡回数（数値/null）
                        'remark' => $a->remark ?? '',   // 備考（一言・自由記述）。他のアサイン画面と同じ欄（2026-08-21 baba）
                        'status' => $a->status,   // 仮/確定
                        'type' => ($person && $person->role === 'employee') ? 'emp' : 'staff',
                        'office' => $person->office ?? '',   // 本人の拠点（ヘルプ表示に使う）
                        // 社員の名前の色＝部署（2026-10-19 baba）。スタッフは空＝色なし。正本＝Departments。
                        'dept' => ($person && $person->role === 'employee') ? Departments::code($person->department) : '',
                    ];
                })
                ->sortBy(fn ($m) => $this->posRank($m['roleCode']))
                ->values();

            // 案件にディレクター(director_id)が居るのに D の割当行が無いときは、D行として補う（Excelでは必ずDが並ぶため）。
            $hasDirectorRow = $members->contains(fn ($m) => $m['staffId'] === $p->director_id);
            if ($p->director_id && $p->director && ! $hasDirectorRow) {
                $members->prepend([
                    'name' => $p->director->name,
                    'staffId' => $p->director_id,
                    'roleCode' => 'D',
                    'pos' => 'D',
                    'roleCode2' => '',
                    'note' => '',
                    'patrol' => null,
                    'remark' => '',
                    'status' => null,
                    'type' => 'emp',
                    'office' => '',
                    'dept' => Departments::code($p->director->department),
                    // 補った行＝アサインの行が無い（案件側の写しだけ）。アサイン表では入れ替え・外すを出さない
                    // （外す相手のアサインが無いので保存できない）。D決めの画面で直す。
                    'mirrorOnly' => true,
                ]);
            }

            // 見出しコンテンツ名。複数選んであれば「A・B」と全部つなぐ。
            // ⚠ ここに判定を書かない。正本＝App\Support\ProjectContentName。
            //   以前はこの画面だけ「／」でつなぎ、台帳に無い単発コンテンツを落としていた。
            $content = ProjectContentName::of($p, $contentNames);

            $sales = is_array($p->sales_owners) ? implode('・', $p->sales_owners) : '';

            // 拠点間共有（全拠点運用・設計書19.2）。この案件に関わっている他拠点と種別。
            $p->setRelation('shares', $sharesByProject->get($p->id) ?? collect());
            $shareRows = $p->shares
                ->map(fn ($s) => ['office' => $s->office, 'kind' => $s->kind])
                ->values();
            $myShare = $shareRows->firstWhere('office', $myOffice);
            $ownerOffice = $p->office ?? '';
            // よその拠点が巻き取った案件で、こちらから人を出す印（ヘルプ＝origin_helps）が無い
            // ＝こちらは人を出さない（2026-12-03 小沼さん「ヘルプがない場合はDの枠と黄色い枠は出ないように」）。
            // ⚠ 判定の考え方は OfficeScope::hideTakenOver（日別ボードから外す条件）と同じ。
            $noStaffing = ($sharesByProject->get($p->id) ?? collect())->contains(
                fn ($s) => $s->kind === '巻き取り' && $s->office !== $myOffice
                    && ! ($s->origin_helps && (($ownerOffice ?: OfficeScope::DEFAULT_OFFICE) === $myOffice))
            );

            // いま見ている拠点が「ヘルプで人を出すだけ」の案件か（2026-12-25 🐞#22）。
            // 見出しは「ヘルプのみ」の色にし、Dは相手の拠点が決めるので「D未定」の枠は出さない（人を出す黄色い枠は残す）。
            // ⚠ 全拠点で見ているとき（$officeScope＝null）と、自分の拠点の案件（東京から見た東北も）は、いつもどおり。
            $viewShares = $officeScope === null ? collect() : $p->shares->whereIn('office', OfficeScope::members($officeScope));
            $helpOnly = $viewShares->isNotEmpty() && ! $viewShares->contains('kind', '巻き取り')
                && ! OfficeScope::covers($officeScope, $ownerOffice);
            // 見出しの色＝ヘルプのみ → 東北 → 実施形態 の順（東北の専用色は baba 2026-07-24）。
            $typeKey = $helpOnly ? 'help' : (($ownerOffice === '東北') ? 'tohoku' : $this->classifyType($p->format));

            return [
                'id'          => $p->id,
                'no'          => $noOffset + $i + 1,
                'wishIds'     => $wishIdsByProject[$p->id] ?? [],   // 名前の欄の候補の上に出す希望者（スタッフ）
                'projectName' => $this->clean($p->project_name),   // 編集用の生の案件名（見出しはコンテンツ名優先で出す）
                // ---- 拠点まわり ----
                'office'        => $ownerOffice,                              // 登録拠点（依頼元）
                'gearOffice'    => \App\Support\GearCalendars::officeOf($p),   // 車・音響の選択肢を引く拠点（巻き取りがあれば巻き取った拠点・🐞#24）
                'sharedOffices' => $shareRows->all(),                         // 関わっている他拠点＋種別
                'isOwn'         => $ownerOffice === $myOffice,                // 自拠点が登録拠点か
                // 直せるか。⚠ 決まりは ProjectAccess::canEdit と同じ（1件ずつDBを読まないよう、読みこみずみの共有で見る）。
                'canEdit'       => $canManageShare || OfficeScope::covers($myOffice, $p->office)
                    || $p->shares->whereIn('office', OfficeScope::members($myOffice))->isNotEmpty(),
                'sharedToMe'    => (bool) $myShare,                           // 自拠点にコピー済みか
                'myKind'        => $myShare['kind'] ?? 'ヘルプ',              // 自拠点の関わり方（種別）
                'canCopy'       => $canManageShare && $ownerOffice !== '' && $ownerOffice !== $myOffice && ! $myShare,
                'date'        => $this->fmtDate($p->start_date),
                'dayType'     => $p->date_type ?? '本番',
                'category'    => $p->category ?? '',
                // ヨミ（Aヨミ・Bヨミ・Cヨミ・確定）。日付の下の札に出す（2026-11-12 小沼さん）。
                'yomi'        => $this->clean($p->yomi),
                // 巻き取りの札の文字（空＝巻き取りなし）。自拠点の案件なら「大阪が巻き取り」、
                // 他拠点の案件を自拠点が巻き取ったなら「大阪から巻き取り」。
                // ⚠ 文字の正本＝App\Support\TakeoverTag（D決めの画面と同じ言い方にそろえる）。
                'takeoverTag' => \App\Support\TakeoverTag::of($shareRows, $ownerOffice, $myOffice),
                'lodging'     => $this->clean($p->lodging),
                'content'     => $content,
                // 検索用：難易度表の種類・分類（例「リアル|謎解き脱出」）。画面には出さず data-search にだけ入れる。
                'contentTags' => implode('|', array_unique(array_merge(...array_map(fn ($cid) => $contentTags[$cid] ?? [], array_values(array_filter(is_array($p->content_ids) ? $p->content_ids : [])))))),
                'scale'       => $this->clean($p->scale),
                'sales'       => $sales,
                'onlineTool'  => $this->clean($p->online_tool),
                'broadcast'   => $this->clean($p->broadcast),
                'client'      => $this->clean($p->client),
                'agency'      => $this->clean($p->agency),
                'operationPlace' => $this->clean($p->operation_place),
                'isMulti'     => (bool) $p->is_multi,
                'meet'        => $this->clean($p->start_time),
                'leave'       => $this->clean($p->end_time),
                'enter'       => $this->clean($p->event_enter_time),
                'evStart'     => $this->clean($p->event_start_time),
                'evEnd'       => $this->clean($p->event_end_time),
                'guests'      => $p->guest_count !== null ? (string) $p->guest_count : '',
                'teams'       => $p->team_count !== null ? (string) $p->team_count : '',
                // 「6〜8」のような範囲もそのまま出す（2026-08-25 baba）。
                'need'        => Headcount::label($p->required_count_min, $p->required_count),
                'format'      => $this->clean($p->format),
                'typeKey'     => $typeKey,   // 日付ヘッダーの色
                'typeLabel'   => self::TYPE_LABELS[$typeKey] ?? '',
                'staffRole'   => $this->clean($p->staff_role),
                'lineSent'    => (bool) $p->prep_line_sent,
                'lineDouble'  => (bool) $p->prep_line_double_check,   // ダブチェ（2026-12-15 日別ボードから移した）
                'handover'    => (bool) $p->prep_handover,
                'script'      => (bool) $p->prep_script,
                // リンクにするので、http(s) で始まるURLだけ渡す（javascript: などを押させない・案件一覧と同じ・2026-12-25）
                'opsSheet'    => preg_match('#^\s*https?://#i', (string) $p->ops_sheet_url) ? $this->clean($p->ops_sheet_url) : '',
                'audio'       => $this->clean($p->audio_equipment),
                'logo'        => $this->clean($p->pub_logo),
                'camera'      => $this->clean($p->pub_camera),
                'article'     => $this->clean($p->pub_article),
                'video'       => $this->clean($p->pub_video),
                'location'    => $this->clean($p->location),
                'assembly'    => $this->clean($p->assembly_type),
                'alcohol'     => $p->alcohol === null ? '' : ($p->alcohol ? '有' : '無'),
                'goods'       => $p->goodsOwner->name ?? '',
                'goodsId'     => (string) ($p->goods_owner_id ?? ''),
                'catering'    => $this->clean($p->catering),
                'transport'   => $this->clean($p->transport),
                'note'        => $this->clean($p->note),
                // 集合〜解散の拘束時間（2026-09-28 baba要望）。読めない書き方なら空＝推測で埋めない。
                // ⚠ 計算の正本＝App\Support\WorkSpan（画面で引き算しない）。
                'span'        => WorkSpan::label($p->start_time, $p->end_time),
                // メンバーのブロックの行数（2026-09-28 baba指定）。大型＝30行・それ以外＝15行。
                // ⚠ 規模が空の案件は小型あつかい（＝15行）。正本＝App\Support\ProjectScale。
                'blockRows'   => ProjectScale::of($p->scale) === '大型' ? 30 : 15,
                'need_i'      => (int) ($p->required_count ?? 0),
                // 運営人数が仮（取込で空だったので仮で入れた数・count_tentative）。画面で「仮」と出し、黄色・不足にしない。
                'countTentative' => (bool) $p->count_tentative,
                // 運営人数のうちIKUSAが出す人数の添え書き（2026-09-18 baba要望）。
                // ⚠ 文言は App\Support\Headcount::ikusaNote が正本（画面ごとに書かない）。
                'needIkusaNote' => Headcount::ikusaNote($p->ikusa_count_min, $p->ikusa_count),
                // 派遣10名＝10名と数える（依頼中＋確定・2026-09-29 baba決定）。正本＝DispatchRows::liveCount。
                'filled'      => $members->count() + DispatchRows::liveCount($dispatchesByProject[$p->id] ?? []),
                'members'     => $members->all(),
                // 派遣（2026-09-16）。メンバーとは別の行で出す＝人ではなく「会社への依頼」だから。
                'dispatches'  => $dispatchesByProject[$p->id] ?? [],
                // ブロックに並べる行（アサイン済み・派遣・空き枠をポジション順に並べてNOを振ったもの）。
                // ⚠ 並べ方の正本＝App\Support\AssignSlots::rows（画面で並べ直さない）。
                // ＋必要ポジションの空き枠（自動・保存しない・2026-11-11 小沼さん）。正本＝AssignSlots::autoSlots / PositionTemplate。
                // Dが決まっていない案件は、1番に「D未定」の枠を自動で出す（2026-11-30 小沼さん「日別ボードみたいにD枠があって選べるように」）。
                // ⚠ 運営人数の行を1つ使う＝ほかの自動の空き枠の数にも入れる（運営人数を超えて空きを出さないため）。
                // 人を出さない巻き取り案件か（D未定・自動の空き・黄色い枠を出さない）。
                'noStaffing'  => $noStaffing,
                'blockLines'  => (function () use ($p, $members, $dispatchesByProject, $slotsByProject, $noStaffing, $helpOnly) {
                    if ($noStaffing) {
                        // 入っている人・派遣・手で書いた枠だけ（自動の「D未定」「空き」は出さない）。
                        return AssignSlots::rows($members->all(), $dispatchesByProject[$p->id] ?? [], $slotsByProject[$p->id] ?? []);
                    }
                    $mine = $slotsByProject[$p->id] ?? [];
                    $slots = array_merge($mine, AssignSlots::directorAutoSlot($members->all(), $mine));

                    return AssignSlots::rows(
                        $members->all(),
                        $dispatchesByProject[$p->id] ?? [],
                        // ヘルプで人を出すだけの案件は「D未定」を並べない。Dの1人ぶんは数えたまま（空き枠を1つ多く出さない）。
                        array_merge($helpOnly ? $mine : $slots, AssignSlots::autoSlots(
                            PositionTemplate::of($p), $members->all(), $dispatchesByProject[$p->id] ?? [], $slots,
                            (int) ($p->required_count ?? 0)   // 運営人数を超えて空きを出さない
                        ))
                    );
                })(),
                // Dがまだ決まっていない（人がアサインされていない）＝「D枠を作る」ボタンを出す。
                'dUndecided'  => AssignSlots::directorUndecided($members->all()),
            ];
        })->values();

        // 役割プルダウンの選択肢（正本）と、担当メモ候補（この月のコンテンツで使われる備考）。編集UIで使う。
        $noteOptions = $reqByContent
            ->flatten(1)
            ->pluck('note')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('assign_sheet', [
            'cards'         => $cards,
            'months'        => $months,
            'selectedMonth' => $selectedMonth,
            'roleOptions'   => AssignmentRole::assignLabels(),   // SDも選べる（2026-09-30 baba要望）
            'noteOptions'   => $noteOptions,
            // 「名前」の欄から入れられる社員（2026-09-28 baba要望）。
            // ⚠ 社員だけ。スタッフは日別ボード・案件別アサインから入れる（希望や上限を見ながら決める場所なので）。
            // ⚠ 名簿から選ばせる＝自由入力にすると出勤数・重複チェックにつながらない。
            // ⚠ 退職した人は出さない（列は `active`。日別ボードの rosterPeople と同じ決まり）。
            // ⚠ 2026-09-28 baba要望＝**他拠点の社員も選べる**（新入社員が東京で研修に入るなど）。
            //   拠点ごとのまとまりで出し、いま見ている拠点をいちばん上にする。
            //   入れた人には、メンバー欄に「○○ヘルプ」が付く（今までどおり）。
            'employeeGroups' => $this->employeeGroups($officeScope),
            // 名前の欄（空き行・入れ替え）で選べるスタッフ（2026-12-10 小沼さん）。並びは社員と同じ＝いま見ている拠点が上。
            // ⚠ 上の「社員だけ」の決まりはメンバーの名前の欄では解いた。物品担当・D枠は今までどおり社員だけ。
            'staffGroups' => $this->employeeGroups($officeScope, 'staff'),
            // 拠点バッジは「全拠点」表示のときだけ出す（単体拠点なら自明なので出さない・baba 2026-07-29）。
            'showOfficeBadge' => $officeScope === null,
        ]);
    }

    /**
     * アサイン表のカードから、案件の1項目だけを保存する（時間・人数・備考）。
     * 公開ボードの時間保存と同じ「入れると保存」方式。送られてきた field だけを更新する。
     */
    /** 数字で保存する項目（空→null）。 */
    private const INT_FIELDS = ['guest_count', 'team_count'];

    /**
     * 運営人数だけは「6〜8人」の範囲で入れられる（2026-08-25 baba）。
     * 多いほうを required_count（＝計算に使う数字）、少ないほうを required_count_min に入れる。
     */
    private const RANGE_FIELD = 'required_count';

    /** はい/いいえ（真偽）で保存する項目（空→null＝未設定）。 */
    private const BOOL_FIELDS = ['is_multi', 'alcohol', 'prep_line_sent', 'prep_line_double_check', 'prep_handover', 'prep_script'];

    /** 文字で保存する項目。 */
    private const TEXT_FIELDS = [
        'project_name', 'scale', 'client', 'agency', 'operation_place',
        'online_tool', 'broadcast', 'staff_role', 'audio_equipment', 'location',
        'assembly_type', 'catering', 'transport',
        'pub_logo', 'pub_camera', 'pub_article', 'pub_video', 'note',
        'start_time', 'end_time', 'event_enter_time', 'event_start_time', 'event_end_time',
    ];

    public function updateProject(Request $request)
    {
        $allowed = array_merge(self::TEXT_FIELDS, self::INT_FIELDS, self::BOOL_FIELDS,
            [self::RANGE_FIELD, 'sales_owner', 'goods_owner_id', 'format', 'yomi']);

        $data = $request->validate([
            'project_id' => ['required', 'string'],
            'field' => ['required', 'string', 'in:' . implode(',', $allowed)],
            'value' => ['nullable', 'string'],
        ]);

        $project = Project::find($data['project_id']);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません。'], 404);
        }
        // 拠点チェック（保存の入口で必ず通す）＝他拠点の案件をURL直打ちで書き換えられないようにする。
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }

        $field = $data['field'];
        $value = trim((string) ($data['value'] ?? ''));

        if ($field === 'format') {
            // 実施形態（2026-12-09 小沼さん要望「アサイン表でロング→リアルロングにすぐ変えたい」）。
            // 選べるのは正本 ProjectFormats::ALL だけ（案件登録と同じ）＝手当の計算がずれる書き方を入れさせない。
            if ($value !== '' && ! in_array($value, \App\Support\ProjectFormats::ALL, true)) {
                return response()->json(['ok' => false, 'message' => '実施形態は一覧から選んでください。'], 422);
            }
            $project->format = $value === '' ? null : $value;
        } elseif ($field === 'yomi') {
            // 確度（2026-12-25 小沼さん「Aヨミとかも選べるようにしてほしい」）。案件登録と同じ4つだけ・空にはしない。
            if (! in_array($value, \App\Support\ProjectYomi::ALL, true)) {
                return response()->json(['ok' => false, 'message' => '確度は一覧から選んでください。'], 422);
            }
            $project->yomi = $value;
        } elseif ($field === 'sales_owner') {
            // 営業担当（2026-11-09 小沼さん要望）。案件登録と同じく名前で持つ（一覧に無い人もそのまま打てる）。
            // 2人以上は「・」区切りで入れる＝表示（implode('・')）と同じ形に戻す。
            $names = collect(preg_split('/[・、,，]/u', $value))->map(fn ($n) => trim($n))->filter()->values()->all();
            $project->sales_owners = $names === [] ? null : $names;
        } elseif ($field === 'goods_owner_id') {
            // 物品担当（2026-11-09 小沼さん要望）。案件一覧の詳細パネルと同じく、名簿にいる社員だけ。
            if ($value !== '' && ! Person::employees()->whereKey($value)->exists()) {
                return response()->json(['ok' => false, 'message' => '社員の名簿にいない人は物品担当にできません。'], 422);
            }
            $project->goods_owner_id = $value === '' ? null : $value;
        } elseif ($field === self::RANGE_FIELD) {
            // 運営人数だけは「6〜8人」の範囲で入れられる（2026-08-25 baba）。
            // ⚠ 数字だけ抜き出すと「6〜8」が「68」になるので、必ず Headcount を通す。
            $range = Headcount::parse($value);
            $project->required_count = $range['max'];
            $project->required_count_min = $range['min'];
            // 人がここで数字を入れた＝もう仮ではない（AssignPublishController と同じ考え方・2026-12-03）。
            $project->count_tentative = false;
        } elseif (in_array($field, self::INT_FIELDS, true)) {
            $project->{$field} = ($value === '') ? null : (int) $value;
        } elseif (in_array($field, self::BOOL_FIELDS, true)) {
            // '有'/'1'/'true'＝はい、'無'/'0'/'false'＝いいえ、空＝未設定(null)。
            $project->{$field} = match ($value) {
                '有', '1', 'true'  => true,
                '無', '0', 'false' => false,
                default            => null,
            };
        } elseif ($field === 'client' || $field === 'agency') {
            // 会社名は様なしで保存（正本 ClientName・2026-12-10）。ここだけ通っておらず「〇〇様」で残り、
            // リピート判定（会社名の完全一致）で別のお客様になっていた。
            $project->{$field} = \App\Support\ClientName::normalize($value);
        } else {
            $project->{$field} = ($value === '') ? null : $value;
        }
        $project->save();

        return response()->json(['ok' => true]);
    }

    /**
     * まだ人が決まっていない「枠」を足す・直す・消す（2026-09-28 baba要望）。
     *
     * 現場のアサイン表では、人を決める前に「ここはOP」「IKUSAマスト」「派遣でOK」と
     * 枠だけ先に書いている。それをこの画面でもできるようにする入口。
     *
     * ⚠ ここに staff_id は来ない。人を入れるのは今までどおり /entries/assign（assignments が正本）。
     * ⚠ 全部空にしたら枠ごと消す＝空っぽの行が残り続けないように。
     */
    public function saveSlot(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string'],
            'slot_id' => ['nullable', 'integer'],         // 既にある枠を直すとき
            // delete＝枠ごと消す（2026-11-11 小沼さん「イベプラをアサイン表で消せるように」）。
            'field' => ['required', 'string', 'in:role,note,patrol,remark,placeholder,delete'],
            'value' => ['nullable', 'string'],
            // 自動の空き枠（「FC 空き」「D未定」）に備考を書いたとき、その役割の枠として作る（2026-12-03 小沼さん
            // 「名前は決まってないけど先に備考に入れたい（この人に声をかけてる・当日この役をやってもらう）」）。
            // ⚠ 新しく枠を作るときだけ使う。
            'role' => ['nullable', 'string'],
        ]);

        $project = Project::find($data['project_id']);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません。'], 404);
        }
        // 拠点チェック（保存の入口で必ず通す）＝他拠点の案件をURL直打ちで書き換えられないようにする。
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }

        $field = $data['field'];
        $value = trim((string) ($data['value'] ?? ''));

        // 役割と印は、決まった言葉しか受け付けない（画面から自由な文字が入らないように）。
        if ($field === 'role' && $value !== '' && ! AssignmentRole::isValid($value)) {
            return response()->json(['ok' => false, 'message' => '知らないポジションです。'], 422);
        }
        if ($field === 'placeholder' && $value !== '' && ! AssignSlots::isPlaceholder($value)) {
            return response()->json(['ok' => false, 'message' => '知らない印です。'], 422);
        }

        // ⚠ 送られてこないキーは validate の結果に入らない（?? null が要る）。
        $slotId = $data['slot_id'] ?? null;
        $slot = $slotId
            ? ProjectSlot::where('project_id', $project->id)->find($slotId)
            : null;

        if ($field === 'delete') {
            $slot?->delete();

            return response()->json(['ok' => true, 'slot_id' => null]);
        }

        if (! $slot) {
            if ($value === '') {
                return response()->json(['ok' => true, 'slot_id' => null]);   // 空のまま何も作らない
            }
            $slot = new ProjectSlot([
                'project_id' => $project->id,
                // 並び順＝いまある枠の次。⚠ 画面のNOではない（NOは並べ直して振る）。
                'no' => (int) ProjectSlot::where('project_id', $project->id)->max('no') + 1,
                'created_by' => Auth::id(),
            ]);
            $baseRole = trim((string) ($data['role'] ?? ''));
            if ($field !== 'role' && $baseRole !== '' && AssignmentRole::isValid($baseRole)) {
                $slot->role = $baseRole;
            } elseif (! in_array($field, ['role', 'placeholder'], true)) {
                // ポジションを選ばずに備考などを書いたら、いったん FC（2026-12-03 小沼さん「何もなければいったんFCで」）。
                // ⚠ 枠の役割に入れる＝アサイン表・日別ボードの両方で同じ FC に見える（画面ごとに補わない）。あとで P を選べば変わる。
                $slot->role = 'FC';
            }
        }

        $slot->{$field} = $field === 'patrol'
            ? ($value === '' ? null : (int) $value)
            : ($value === '' ? null : $value);
        $slot->save();

        // 中身が全部空になったら枠ごと消す（空っぽの行が残らないように）。
        $empty = ($slot->role ?? '') === '' && ($slot->note ?? '') === ''
            && $slot->patrol === null && ($slot->remark ?? '') === ''
            && ($slot->placeholder ?? '') === '';
        if ($empty) {
            $slot->delete();

            return response()->json(['ok' => true, 'slot_id' => null]);
        }

        return response()->json(['ok' => true, 'slot_id' => $slot->id]);
    }

    /**
     * 「D枠を作る（イベプラ未定）」（2026-09-28 baba要望）。
     *
     * Dは必ず要るので、まだ決まっていない案件では**枠だけ先に立てて**おき、
     * あとで D決めの画面から人を入れる。押すと役割Dの枠を1つ作り、「イベプラ」の印を付ける。
     * ⚠ すでにD枠があるときは作らない（二重に並ばないように）。
     */
    public function addDirectorSlot(Request $request)
    {
        $data = $request->validate(['project_id' => ['required', 'string']]);

        $project = Project::find($data['project_id']);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません。'], 404);
        }
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }

        $slot = ProjectSlot::firstOrCreate(
            ['project_id' => $project->id, 'role' => 'D'],
            [
                'no' => (int) ProjectSlot::where('project_id', $project->id)->max('no') + 1,
                'placeholder' => AssignSlots::EVENT_PLANNER,
                'created_by' => Auth::id(),
            ]
        );

        return response()->json(['ok' => true, 'slot_id' => $slot->id]);
    }

    /**
     * 他拠点の案件を「自拠点にコピー」する（全拠点運用・設計書19.2(3)）。
     * 案件は複製せず、project_shares に「自拠点が関わっている（ヘルプ/巻き取り）」を1行足すだけ。
     * これで自拠点のアサイン表にこの案件が出て、自拠点スタッフをアサインできるようになる。
     * 実行できるのはアサイン担当＝管理者以上（ルートで tier:manager）。
     */
    public function shareToOffice(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string'],
            'kind' => ['nullable', 'in:ヘルプ,巻き取り'],
        ]);

        $office = Auth::user()->office ?: '東京';
        $project = Project::find($data['project_id']);
        if (! $project) {
            return back()->with('status', '案件が見つかりませんでした。');
        }

        // 自拠点の案件はコピー不要（そのまま自拠点のアサイン表に出ている）。
        if (($project->office ?? '') === $office) {
            return back()->with('status', 'これは自拠点の案件です。コピーは不要です。');
        }

        $kind = $data['kind'] ?? 'ヘルプ';

        // 同じ案件×同じ拠点は1行（updateOrCreate）。種別の変更もここで反映。
        ProjectShare::updateOrCreate(
            ['project_id' => $project->id, 'office' => $office],
            ['kind' => $kind, 'created_by' => Auth::id()]
        );

        return back()->with('status', "「{$project->project_name}」を自拠点（{$office}）に{$kind}でコピーしました。");
    }

    /** 自拠点へのコピーを解除する（project_shares から自拠点の行を消す）。tier:manager。 */
    public function removeShare(Request $request)
    {
        $data = $request->validate(['project_id' => ['required', 'string']]);

        $office = Auth::user()->office ?: '東京';
        ProjectShare::where('project_id', $data['project_id'])
            ->where('office', $office)
            ->get()->each->delete();   // 1件ずつ消す＝カレンダーと知らせ（ProjectChangeNotice）に届く

        return back()->with('status', '自拠点へのコピーを解除しました。');
    }

    /**
     * 案件の「担当内訳」を短い1行テキストにする（例：「OP 巡回×2　SP 軍師×1」）。
     *
     * 元データは content_role_requirements の note（備考）・patrol（巡回）。役割×備考でまとめる。
     * 備考も巡回も無い枠（Dなど指定なし）は出さない＝ポジション枠の数字で足りるため。
     * 考え方はアサイン画面（/project-assign）の「担当の内訳」と同じ。カードが狭いので短くまとめる。
     */
    private function roleDetailText(Project $p, Collection $reqByContent): string
    {
        $contentIds = is_array($p->content_ids) ? array_filter($p->content_ids) : [];
        $scale = \App\Support\PositionTemplate::scaleOf($p);   // 参加人数で決める（2026-12-07 小沼さん）
        if (empty($contentIds) || ! $scale) {
            return '';
        }

        // 役割 → 「備考|巡回」キー → 件数 を集計（同じ備考は合算）。
        $agg = [];
        foreach ($contentIds as $cid) {
            foreach ($reqByContent->get($cid, collect()) as $r) {
                if ((string) $r->scale !== (string) $scale || ! AssignmentRole::isValid($r->position)) {
                    continue;
                }
                $note = trim((string) ($r->note ?? ''));
                $patrol = $r->patrol;
                if ($note === '' && $patrol === null) {
                    continue;   // 指定なしの枠は内訳に出さない（枠の数字で十分）
                }
                $key = $note . '|' . ($patrol ?? '');
                if (! isset($agg[$r->position][$key])) {
                    $agg[$r->position][$key] = ['note' => $note, 'patrol' => $patrol, 'count' => 0];
                }
                $agg[$r->position][$key]['count'] += (int) $r->count;
            }
        }

        // 役割コードの並び順（LABELS の定義順＝D→SD→OP→…）にそろえて短い文にする。
        $parts = [];
        foreach (array_keys(AssignmentRole::LABELS) as $code) {
            if (empty($agg[$code])) {
                continue;
            }
            $items = [];
            foreach ($agg[$code] as $it) {
                $label = $it['note'] !== '' ? $it['note'] : '指定なし';
                if ($it['patrol'] !== null) {
                    $label .= '（巡回' . $it['patrol'] . '）';
                }
                $items[] = $label . '×' . $it['count'];
            }
            $parts[] = $code . ' ' . implode('・', $items);
        }

        return implode('　', $parts);
    }

    /** 開催日を「7/10（金）」の形にする。null は空。 */
    private function fmtDate(?Carbon $d): string
    {
        if (! $d) {
            return '';
        }

        return (int) $d->format('n') . '/' . (int) $d->format('j') . '（' . self::WEEKDAYS[(int) $d->format('w')] . '）';
    }

    /** 役割コードの並び順（小さいほど上）。未知の役割は末尾。 */
    private function posRank(string $code): int
    {
        $i = array_search($code, self::POS_PRIORITY, true);

        return $i === false ? 99 : $i;
    }

    /**
     * 実施形態(format)から日付ヘッダーの色分けキーを決める。
     * 例：「イベント東(リアルロング)」→long／「ARENA場所貸し」→basho／「イベント他拠点→東(巻き取り)」→tokyo。
     * どれにも当てはまらない（体験会・東→他拠点・ヘルプのみ・未設定）は other（既定色）。
     */
    private function classifyType(?string $format): string
    {
        return \App\Support\ProjectFormats::typeCode($format);
    }

    /** 実体のない記号（—/ー/-）は空欄にそろえる。表示のノイズを消す。 */
    /**
     * 「＋社員」に並べる社員を拠点ごとにまとめる。いま見ている拠点がいちばん上、あとは拠点名の順。
     * 拠点が空の社員は東京あつかい（OfficeScope の決まりと同じ）。
     *
     * @return array<int, array{office: string, people: array<int, array{id: string, name: string}>}>
     */
    private function employeeGroups(?string $officeScope, string $role = 'employee'): array
    {
        $groups = [];
        Person::where('role', $role)->where('active', true)->byKana()->get(['id', 'name', 'office', 'department', 'departments', 'hire_date'])
            ->each(function ($e) use (&$groups) {
                $off = trim((string) $e->office) !== '' ? trim((string) $e->office) : OfficeScope::DEFAULT_OFFICE;
                // planner・hire＝D枠の候補を「イベプラが上・その中は歴順」に並べるため（日別ボードの＋社員と同じ・2026-11-30）。
                $groups[$off][] = ['id' => $e->id, 'name' => $e->name,
                    'planner' => $e->hasDepartment(\App\Support\Departments::PLANNER),
                    'hire' => optional($e->hire_date)->format('Y-m-d') ?? ''];
            });

        uksort($groups, function ($a, $b) use ($officeScope) {
            if ($a === $officeScope) {
                return -1;
            }
            if ($b === $officeScope) {
                return 1;
            }

            return strcmp($a, $b);
        });

        return collect($groups)->map(fn ($people, $office) => ['office' => $office, 'people' => $people])->values()->all();
    }

    /**
     * 案件ID → 希望者（スタッフ）のIDの並び。エントリーした人が先、その日を〇にした人があと。
     * ⚠ その日をNG・希望休にした人は〇の側からは出さない（ShiftWish の 'ok' だけ）。
     *
     * @return array<int|string, list<string>>
     */
    private function wishIdsByProject(Collection $projects): array
    {
        if ($projects->isEmpty()) {
            return [];
        }
        $apps = \App\Models\Application::whereIn('project_id', $projects->pluck('id'))
            ->get(['project_id', 'staff_id'])
            ->groupBy('project_id')
            ->map(fn ($g) => $g->pluck('staff_id')->all());
        $staffIds = Person::where('role', 'staff')->where('active', true)->notTrial()->pluck('id')->all();   // 🧪お試しは数えない（12/17）
        $days = $projects->map(fn ($p) => optional($p->start_date)->format('Y-m-d'))->filter()->unique()->values()->all();
        $wish = ShiftWish::forDays($staffIds, $days);
        $okByDay = [];
        foreach ($wish as $key => $code) {
            if ($code === 'ok') {
                [$sid, $day] = explode('|', $key, 2);
                $okByDay[$day][] = (string) $sid;
            }
        }
        $out = [];
        foreach ($projects as $p) {
            $day = optional($p->start_date)->format('Y-m-d');
            $ids = array_merge($apps[$p->id] ?? [], $okByDay[$day] ?? []);
            $out[$p->id] = array_values(array_unique(array_map('strval', $ids)));
        }

        return $out;
    }

    private function clean(?string $v): string
    {
        $s = trim((string) $v);

        return in_array($s, ['—', 'ー', '-', '（未定）'], true) ? '' : $s;
    }
}
