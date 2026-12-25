<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\Office;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectHistory;
use App\Models\ProjectShare;
use App\Support\AssignMtg;
use App\Support\BoardBulkDelete;
use App\Support\ClockTime;
use App\Support\ClientName;
use App\Support\CsvText;
use App\Support\DirectorSync;
use App\Support\Headcount;
use App\Support\ImportContents;
use App\Support\GearCalendars;
use App\Support\OfficeOptions;
use App\Support\OfficeScope;
use App\Support\RecentWindow;
use App\Models\SfInboxItem;
use App\Support\SfInboxDraft;
use App\Support\ProjectAccess;
use App\Support\ProjectContentName;
use App\Support\ProjectFormats;
use App\Support\ProjectHistoryRecorder;
use App\Support\ProjectImportColumns;
use App\Support\ProjectSeries;
use App\Support\ShareTags;
use App\Support\RequiredCountEstimate;
use App\Support\SubDateProject;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 案件一覧（/projects）。
 *
 * これまで画面は public/ecs/data/cases.js（仮データ）をブラウザで読んでいた。
 * ここでは DB の projects テーブルを読み、cases.js と「同じ形」のデータ（ECS_CASES）
 * に詰め替えて Blade に渡す。表を組み立てる JavaScript はそのまま使えるので、
 * 見た目を変えずにデータの出どころだけ DB に切り替えられる。
 */
class ProjectController extends Controller
{
    /** 案件編集画面の下に出す編集履歴の件数（続きは /project-history で見る）。 */
    private const FORM_HISTORY_LIMIT = 20;

    /** 一覧で開く月（?ym=2026-10）。空・おかしい値なら今月。 */
    private function monthOf(Request $request): Carbon
    {
        $ym = (string) $request->query('ym', '');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) {
            return Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
        }

        return Carbon::today()->startOfMonth();
    }

    public function index(Request $request)
    {
        $today = Carbon::today();

        // コンテンツID → 名前（見出し用）。1回だけ引いて連想配列にしておく。
        $contentNames = Content::pluck('content_name', 'id');

        // 拠点の表示範囲（全拠点運用・設計書19.2）。管理者以上はスイッチで選んだ拠点、
        // 一般社員は自拠点固定。null＝全拠点（絞らない）。現状は全員東京なので実質全件。
        $officeScope = OfficeScope::filter($request);

        // ログイン中の拠点と、コピー/巻き取りを操作できるか（＝アサイン担当＝管理者以上）。
        $myOffice = Auth::user()->office ?: '東京';
        $canManageShare = OfficeScope::canSeeAll();

        // ディレクター・SD・物品担当の名前は people を一緒に読む（毎回引かないようにする）。
        // 拠点で絞るときは「登録拠点がその拠点」＋「その拠点に共有された案件」も含める（アサイン表と同じ）。
        // ⚠ 2026-10-09：**3か月より前の案件は読まない**（過去のアサイン表の取込で何千件にもなるため）。
        //   それより前は「🗂 過去案件」（/past-projects）で月ごとに見る。範囲の正本＝RecentWindow。
        // 2026-10-28：一覧は「1か月ずつ」見る（重いため）。?ym=2026-10 で月を選ぶ。無ければ今月。
        // 日付が空の案件は、今月を開いたときだけ出す（どの月にも出すと同じ案件が何度も並ぶため）。
        $month = $this->monthOf($request);
        $isThisMonth = $month->isSameMonth($today);
        // キーワード検索（2026-10-28）：?q= があれば、月に関係なく全期間から探す（案件名・クライアント名）。
        // 一致した案件だけを返す（新しい順に上限まで）。⚠ 検索語の % _ \ はそのまま探す。
        // 「〇〇株式会社様」と打っても見つかるよう、言葉の末尾の様・御中は落として探す（保存は様なし・2026-12-10）。
        $searchQ = ClientName::stripForSearch((string) $request->query('q', ''));
        $searchLimit = 200;
        $searchTruncated = false;
        $withRelations = Project::with(['director:id,name', 'subDirector:id,name', 'goodsOwner:id,name']);
        if ($searchQ !== '') {
            $like = '%'.addcslashes($searchQ, '%_\\').'%';
            $found = OfficeScope::applyToProjects($withRelations, $officeScope)
                ->where(fn ($w) => $w->where('project_name', 'like', $like)->orWhere('client', 'like', $like))
                ->orderByDesc('start_date')
                ->limit($searchLimit + 1)
                ->get();
            $searchTruncated = $found->count() > $searchLimit;
            $projects = $found->take($searchLimit)->reverse()->values();
        } else {
            $projects = OfficeScope::applyToProjects($withRelations, $officeScope)
                ->where(function ($q) use ($month, $isThisMonth) {
                    $q->whereBetween('start_date', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()->endOfDay()]);
                    if ($isThisMonth) {
                        $q->orWhereNull('start_date');
                    }
                })
                ->orderBy('start_date')
                ->get();
        }

        // この一覧に出る案件の「拠点間共有」（ヘルプ/巻き取り）をまとめて引く。
        $sharesByProject = $projects->isEmpty()
            ? collect()
            : ProjectShare::whereIn('project_id', $projects->pluck('id')->all())->get()->groupBy('project_id');

        // cases.js と同じ項目名に詰め替える（既存の表示JSをそのまま動かすため）。
        $cases = $projects->map(function (Project $p) use ($today, $contentNames, $sharesByProject, $myOffice, $canManageShare) {
            // off ＝ 今日から開催日まで何日後か（マイナス＝過去）。cases.js の off と同じ意味。
            $off = $p->start_date
                ? intdiv(
                    $p->start_date->copy()->startOfDay()->timestamp - $today->copy()->startOfDay()->timestamp,
                    86400
                )
                : 0;

            // 見出し＝登録されたコンテンツ名。複数選んであれば「A・B」と全部つなぐ。
            // ⚠ ここに判定を書かない。正本＝App\Support\ProjectContentName（画面ごとに書き分けない）。
            $content = ProjectContentName::of($p, $contentNames);

            // 実効アーカイブ状態＝アーカイブタブの振り分けに使う「本物の隠す/表示」判定。
            // is_archived が null なら「開催日<今日」で自動アーカイブ。true/false なら手動を優先。
            $autoArchived = $p->start_date
                ? $p->start_date->copy()->startOfDay()->lt($today)
                : false;
            $effectiveArchived = is_null($p->is_archived)
                ? $autoArchived
                : (bool) $p->is_archived;

            return [
                'id' => $p->id,
                'content' => $content,
                'name' => $p->project_name,
                'client' => $p->client ?? '',
                'place' => $p->location ?? '',
                'placeShort' => $p->location ?? '',
                'area' => $p->operation_place ?? '',   // 運営場所（エリア）。アサイン表書き出し用
                'meetPlace' => $p->assembly_type ?? '',      // 集合形式。アサイン表書き出し用
                // 運営人数。「6〜8」のような範囲もそのまま出せる形にして渡す（2026-08-25 baba）。
                'need' => Headcount::label($p->required_count_min, $p->required_count),
                // 運営人数のうちIKUSAが出す人数（2026-09-18 baba要望）。
                // ⚠ 添え書きの文言は App\Support\Headcount::ikusaNote が正本（画面ごとに書かない）。
                'needIkusa' => Headcount::label($p->ikusa_count_min, $p->ikusa_count),
                'needIkusaNote' => Headcount::ikusaNote($p->ikusa_count_min, $p->ikusa_count),
                'category' => $p->category ?? '',
                'toc' => (bool) $p->is_toc,     // toC（一般消費者向け）＝一覧の絞り込み用
                'yomi' => $p->yomi ?? '',
                'format' => $p->format ?? '',
                // 実施形態のバッジ色。判定はサーバー側の1か所で決める（正本＝ProjectFormats::badgeCode）。
                'fmtCls' => ProjectFormats::badgeCode($p->format),
                'scale' => $p->scale ?? '',
                // セールス担当（複数あれば先頭）。未保存なら「—」。
                'sales' => is_array($p->sales_owners) ? ($p->sales_owners[0] ?? '—') : '—',
                'dir' => $p->director->name ?? '未定',
                'goods' => $p->goodsOwner->name ?? '未定',
                'sd' => $p->subDirector->name ?? '未設定',   // SD担当（DB保存）。未登録なら「未設定」
                'sdName' => $p->subDirector->name ?? '',        // SDの名前（空＝未設定）
                // 詳細のプルダウンの現在値に使う社員ID（担当なしは null）。
                'director_id' => $p->director_id,
                'sd_id' => $p->sd_id,
                'goods_owner_id' => $p->goods_owner_id,
                'audio_equipment' => $p->audio_equipment ?? '',    // 音響（プルダウン初期値用）
                'meet' => $p->start_time ?? '—',
                'leave' => $p->end_time ?? '—',
                'enter' => $p->event_enter_time ?? '—',
                'evStart' => $p->event_start_time ?? '—',
                'evEnd' => $p->event_end_time ?? '—',
                'evTbd' => (bool) $p->event_time_tbd,   // 本番時間未定
                'guests' => $p->guest_count ?? '—',
                'teams' => $p->team_count ?? '—',
                'transport' => $p->transport ?? 'ー',
                'sound' => $p->audio_equipment ?? '',
                'lodging' => $p->lodging ?? '無',
                'dayType' => $p->date_type ?? '本番',
                'parentId' => $p->parent_project_id,
                'recruit' => (bool) $p->is_recruiting,
                'published' => (bool) $p->staff_published,   // スタッフ公開ボードで「公開する」を押したか
                'status' => $p->status ?? '未着手',
                'tentative' => (bool) $p->count_tentative,
                'noAssign' => (bool) $p->no_assign,    // アサイン不要（IKUSAは運営に入らない・2026-10-09）
                'repeat' => (bool) $p->is_repeat,      // 手で入れた「リピート案件」の印
                'lineSent' => (bool) $p->prep_line_sent,
                'lineMade' => (bool) $p->prep_line_created,   // 画面の名前は「LINE招待」
                'lineBox' => (bool) $p->prep_line_box,        // 「LINE作成」＝箱を作った（2026-12-15）
                'lineDouble' => (bool) $p->prep_line_double_check,
                'handover' => (bool) $p->prep_handover,
                'script' => (bool) $p->prep_script,
                'opSheet' => $p->ops_sheet_url ?? '',
                'note' => $p->note ?? '',
                // 開いた詳細で条件表示するための項目（第1弾）。
                'catering' => $p->catering ?? '',        // 「無し」以外のとき詳細に表示
                'cateringNote' => $p->catering_note ?? '', // ケータリングの内容・時間・食数などのメモ
                'agency' => $p->agency ?? '',          // 代理店ありのとき「企業名（代理店名）」表示
                'logo' => $p->pub_logo ?? '',        // 「−」以外のとき詳細に表示
                'camera' => $p->pub_camera ?? '',
                'article' => $p->pub_article ?? '',
                'video' => $p->pub_video ?? '',
                // cases.js では下書き・アーカイブは別フラグ。下書きは status から、
                // アーカイブは上で出した実効アーカイブ状態（自動＝開催日／手動＝is_archived）を渡す。
                'draft' => $p->status === '下書き',
                'archived' => $effectiveArchived,
                'is_archived' => $p->is_archived,   // 生の手動状態（null=自動／true/false=手動）。参考用
                // キャンセル（2026-08-26）。実施形態のバッジを「キャンセル」に差し替えて出し、
                // チェックボックスで一覧から隠せる。実施形態の値は消していない（戻せる）。
                'cancelled' => (bool) $p->is_cancelled,
                'off' => $off,
                // 登録日（今日から何日前か。マイナス＝過去に登録）。「登録順」で並べ替えるのに使う。
                // ⚠ 公開ボードの added と同じ作り方にそろえてある（画面によって並びが違うと混乱するため）。
                //   登録日が無い古いデータは 0（今日扱い）＝並びの中では新しいほうに来る。
                'added' => $p->created_at
                    ? intdiv($p->created_at->copy()->startOfDay()->timestamp - $today->copy()->startOfDay()->timestamp, 86400)
                    : 0,
                // ---- 拠点まわり（全拠点運用・設計書19.2）----
                'office' => $p->office ?? '',                          // 登録拠点
                // 車・音響の選択肢を引く拠点（巻き取りがあれば巻き取った拠点）。正本＝GearCalendars::officeOf（2026-12-25 🐞#24）
                'gearOffice' => GearCalendars::officeOf($p->setRelation('shares', $sharesByProject->get($p->id, collect()))),
                'sharedOffices' => $sharesByProject->get($p->id, collect())
                    ->map(fn ($s) => ['office' => $s->office, 'kind' => $s->kind])->values()->all(),
                // 他の拠点にお願いしている印（例：「名古屋巻き取り」）。
                // ⚠ 拠点バッジと違って、自拠点だけを見ているときも出す（2026-09-18 baba要望）。
                //   巻き取り＝相手の拠点が運営するのに、一覧ではふつうの案件と同じ見た目で並んでいて、
                //   自分でアサインする案件だと思ってしまうため。
                // ⚠ 自分の拠点ぶんは入れない（「自拠点にコピー済」の印で別に出している）。
                'shareTags' => $sharesByProject->get($p->id, collect())
                    ->filter(fn ($s) => $s->office !== $myOffice)
                    // ⚠ 文言は App\Support\ShareTags が正本（この画面は「名古屋巻き取り」の短い形）。
                    ->map(fn ($s) => ['label' => ShareTags::short($s->office, $s->kind), 'kind' => $s->kind])
                    ->values()->all(),
                'isOwn' => ($p->office ?? '') === $myOffice,
                // 他の拠点に巻き取ってもらっている（自拠点の案件）＝「自拠点からも人を出す」の印を付けられる（2026-09-30）。
                'takenOverBy' => optional($sharesByProject->get($p->id, collect())
                    ->first(fn ($s) => $s->kind === '巻き取り' && $s->office !== $myOffice))->office ?? '',
                'originHelps' => (bool) optional($sharesByProject->get($p->id, collect())
                    ->first(fn ($s) => $s->kind === '巻き取り' && $s->office !== $myOffice))->origin_helps,
                'sharedToMe' => (bool) $sharesByProject->get($p->id, collect())->firstWhere('office', $myOffice),
                'myKind' => optional($sharesByProject->get($p->id, collect())->firstWhere('office', $myOffice))->kind ?? 'ヘルプ',
                'canCopy' => $canManageShare && ($p->office ?? '') !== '' && ($p->office ?? '') !== $myOffice
                    && ! $sharesByProject->get($p->id, collect())->firstWhere('office', $myOffice),
            ];
        })->values();

        // リピート（常連）クライアント＝同じクライアント名で案件が2件以上あるお客様。
        // クライアント名（前後空白は落とす）→ true の連想にして渡す（一覧でバッジ＋履歴リンクに使う）。
        // ⚠ 一覧は3か月ぶんしか読まないので、リピートの判定は**過去も含めて**DBで数える
        //   （読んだ案件だけで数えると、昔からの常連にバッジが付かなくなる）。
        $repeatClients = OfficeScope::applyToProjects(Project::query(), $officeScope)
            ->whereNotNull('client')
            ->selectRaw('TRIM(client) AS c, COUNT(*) AS n')
            ->groupByRaw('TRIM(client)')
            ->havingRaw('COUNT(*) >= 2')
            ->pluck('c')
            ->filter(fn ($c) => (string) $c !== '')
            ->mapWithKeys(fn ($c) => [(string) $c => true])
            ->all();

        // 詳細のプルダウン（D／SD／物品担当）に出す「本物の社員一覧」。
        // これまでの見本配列（DIRECTORS/SDLIST 等）の代わりに、この一覧で選ばせる。
        // 並びは「見ている拠点のイベプラ」を先頭に、あとは氏名順（Dに立つのはほぼ自拠点のイベプラ）。
        // ⚠ 「アサインの候補に出さない」社員はプルダウンに出さない（2026-08-26 baba要望）。
        //   いま担当に入っている人（D/SD/物品）は対象外でも残す＝プルダウンから消えると
        //   その案件のセルが空に見えてしまうため。
        $assignedIds = $projects
            ->flatMap(fn (Project $p) => [$p->director_id, $p->sd_id, $p->goods_owner_id])
            ->filter()
            ->unique()
            ->values()
            ->all();

        $employees = Person::employees()
            ->inAssignPool($assignedIds)
            // 退職した人は外す。いま担当に入っている人は残す（2026-10-16 baba決定・正本＝Person::inService）。
            ->inService($assignedIds)
            ->plannersOfOfficeFirst($officeScope ?: $myOffice)
            ->get(['id', 'name', 'office', 'department'])
            ->map(fn (Person $e) => ['id' => $e->id, 'name' => $e->name])
            ->values();

        // 物品担当の候補（2026-11-30 小沼さん）。D・SDとちがい、**在籍の社員を全員**出す
        // ＝「アサインの候補に出さない」人も物品担当にはなる（Dに立たない人が物品を持つことがあるため）。
        // 画面では「名前を少し打つと候補が出る欄」にする。同じ名前の人がいるときだけ「名前（拠点）」で見分ける。
        // いま物品担当に入っている人は、退職していても残す（欄が空に見えないように）。
        $goodsIds = $projects->pluck('goods_owner_id')->filter()->unique()->values()->all();
        $goodsPeople = Person::employees()->inService($goodsIds)->byKana()->get(['id', 'name', 'office']);
        $goodsDup = $goodsPeople->countBy('name')->filter(fn ($n) => $n > 1)->keys()->all();
        $goodsEmployees = $goodsPeople->map(fn (Person $e) => [
            'id' => $e->id,
            'name' => in_array($e->name, $goodsDup, true)
                ? $e->name.'（'.(trim((string) $e->office) ?: \App\Support\OfficeScope::DEFAULT_OFFICE).'）'
                : $e->name,
        ])->values();

        // 月の切替（前月・翌月・表示中の月）。画面の上の「‹ 前月 ／ 年月 ／ 翌月 ›」に使う。
        // サイドバーの年月フォルダ用（2026-10-28）。案件のある月を、3か月前から先まで出す（それより前は「過去案件」）。
        // 押すとその月の一覧を開く。件数はこの画面と同じ拠点の絞り込みで数える。
        $ymTree = OfficeScope::applyToProjects(
            Project::query()->whereNotNull('start_date')
                ->whereDate('start_date', '>=', RecentWindow::from()->format('Y-m-d')),
            $officeScope
        )
            ->get(['start_date'])
            ->groupBy(fn (Project $p) => $p->start_date->format('Y-m'))
            ->map(fn ($group, string $ym) => [
                'key' => $ym,
                'year' => (int) substr($ym, 0, 4),
                'month' => (int) substr($ym, 5, 2),
                'count' => $group->count(),
            ])
            ->sortKeys()
            ->values()
            ->all();

        $monthNav = [
            'ym' => $month->format('Y-m'),
            'label' => $month->format('Y年n月'),
            'prev' => $month->copy()->subMonth()->format('Y-m'),
            'next' => $month->copy()->addMonth()->format('Y-m'),
            'isThisMonth' => $isThisMonth,
        ];

        return view('projects', [
            'monthNav' => $monthNav,
            'searchQ' => $searchQ,
            'searchTruncated' => $searchTruncated,
            'searchLimit' => $searchLimit,
            'ymTree' => $ymTree,
            'cases' => $cases,
            'repeatClients' => $repeatClients,
            'employees' => $employees,
            'goodsEmployees' => $goodsEmployees,
            // 拠点バッジは「全拠点」表示のときだけ出す（単体拠点なら自明・baba 2026-07-29）。
            'showOfficeBadge' => $officeScope === null,
            // コピー/巻き取り操作ができるか（アサイン担当＝管理者以上）。
            'canManageShare' => $canManageShare,
            // 絞り込みの「拠点」プルダウンの並び（拠点マスタの順）。全拠点表示のときだけ画面に出す。
            'officeOptions' => OfficeScope::options(),
            // 一覧の中で直せる「移動・車両」「音響機材」の選択肢。正本＝App\Support\OfficeOptions。
            // 案件ごとに登録拠点が違うので、全拠点ぶん渡して案件の拠点で引く（案件登録フォームと同じ渡し方）。
            // ※ 以前はこの画面だけ選択肢を直書きしていて、マスタ管理で拠点ごとに変えても反映されなかった。
            'officeOptionMap' => OfficeOptions::mapForAll(OfficeScope::options()),
            // 拠点が空・拠点マスタが未登録のときの受け皿。ここも直書きせず OfficeOptions から取る。
            'officeOptionDefaults' => OfficeOptions::DEFAULTS,
        ]);
    }

    /**
     * 案件登録／編集フォーム（GET /project-form）。
     * ?project=<案件ID> が来たら既存案件を DB から読み、各欄に埋める用のデータ（$editProject）を渡す。
     * 来なければ $editProject = null ＝ 新規登録フォームとして開く。
     * 流し込めるのは store() が実際に保存している項目だけ（ロゴ等のモック項目は対象外）。
     *
     * ?copy=<案件ID>（複製・先人の要件定義 #1）が来たときも中身の作り方は編集と同じ。
     * 違いは最後に「引き継がない項目」を落とすところだけ＝元の案件は一切変更しない（読むだけ）。
     * project_id を空で渡すので store() は新規作成になる（CSV取込の流し込みと同じ仕組み）。
     */
    public function form(Request $request)
    {
        $editProject = null;
        $projectId = $request->query('project');
        $copyId = $request->query('copy');
        $copyFrom = null;                       // 複製のとき、元になった案件の表示用の情報
        // 「本番案件から予備日・リハ日・前日設営を作る」ときの種別（2026-09-28）。?sub= で来る。
        $subType = (string) $request->query('sub', '');

        // 編集と複製で読む先は同じ。?project= が優先（両方来ることは想定しない）。
        $sourceId = $projectId ?: $copyId;

        // SFの受信箱の「✏ 編集」（?sf_item=・2026-12-04 小沼さん）。SFの値（前に直していればその値）を入れて開く。
        // ⚠ 保存（store）しても案件は作らない。直した内容を受信箱の商談にとっておくだけ。正本＝App\Support\SfInboxDraft。
        $sfDraft = null;
        $sfDraftProject = null;
        if (! $sourceId && $request->filled('sf_item')) {
            $sfItem = SfInboxItem::find((int) $request->query('sf_item'));
            abort_unless($sfItem !== null, 404);
            abort_unless(SfInboxDraft::canUse($sfItem, Auth::user()), 403, 'ほかの拠点の商談です。');
            $sfFrom = $request->query('from') === 'inbox' ? 'inbox' : 'mypage';
            if (! SfInboxDraft::isOpen($sfItem)) {
                return $sfFrom === 'inbox'
                    ? redirect('/sf-inbox')->with('error', 'この商談は取り込み待ちではないので登録できません（すでに登録ずみか、見送りになっています）。')
                    : redirect('/mypage')->with('sf_error', 'この商談は取り込み待ちではないので登録できません（すでに登録ずみか、見送りになっています）。');
            }
            $d = SfInboxDraft::formDraft($sfItem, (string) $request->query('office', ''), Auth::user());
            $sfDraftProject = $d['project'];
            $sfDraft = ['item_id' => $sfItem->id, 'from' => $sfFrom, 'name' => $d['sf_name'], 'warnings' => $d['has_edits'] ? [] : $d['warnings'],
                'series' => $d['series'], 'has_edits' => $d['has_edits']];
        }

        if ($sourceId || $sfDraftProject) {
            $p = $sfDraftProject ?? Project::find($sourceId);
            if ($p) {
                // タグ入力に戻す案件名（コンテンツ）。
                // 入力された名前をそのまま持っていればそれを使う（単発コンテンツもここに入っている）。
                // 持っていない古い案件は、これまでどおり content_ids から名前を復元する。
                $contentNames = [];
                if (is_array($p->content_names) && $p->content_names) {
                    $contentNames = array_values(array_filter($p->content_names));
                } elseif (is_array($p->content_ids) && $p->content_ids) {
                    $map = Content::whereIn('id', $p->content_ids)->pluck('content_name', 'id');
                    foreach ($p->content_ids as $cid) {
                        if (isset($map[$cid])) {
                            $contentNames[] = $map[$cid];
                        }
                    }
                }

                // そのうち台帳に無いもの＝単発コンテンツ。画面で「単発」の印を付けて表示し、
                // 保存し直しても台帳に登録されないようにする。
                $inMaster = $contentNames
                    ? Content::whereIn('content_name', $contentNames)->pluck('content_name')->all()
                    : [];
                $oneOffNames = array_values(array_diff($contentNames, $inMaster));

                $editProject = [
                    'id' => $p->id,
                    'content_names' => $contentNames,
                    'oneoff_content_names' => $oneOffNames,
                    'is_cancelled' => (bool) $p->is_cancelled,   // 編集画面からもキャンセルを切り替える（2026-11-11 小沼さん）
                    'category' => $p->category,
                    'is_toc' => (bool) $p->is_toc,
                    'yomi' => $p->yomi,
                    'yomi_expected' => $p->yomi_expected,
                    'scale' => $p->scale,
                    'is_recruiting' => (bool) $p->is_recruiting,
                    'is_multi' => (bool) $p->is_multi,
                    'date_type' => $p->date_type,
                    'parent_project_id' => $p->parent_project_id,
                    'sales_owner' => is_array($p->sales_owners) ? ($p->sales_owners[0] ?? '') : '',
                    'agency' => $p->agency,
                    'office' => $p->office,
                    // 他の拠点にお願いしている印（2026-08-28）。2026-12-03 FB No.34 でいくつでも持てるように＝shares。
                    'shareOffice' => optional($p->shares->first())->office ?? '',
                    'shareKind' => optional($p->shares->first())->kind ?? '',
                    'shares' => $p->shares->map(fn ($s) => ['office' => $s->office, 'kind' => $s->kind])->values()->all(),
                    'format' => $p->format,
                    'online_tool' => $p->online_tool,
                    'base_locations' => is_array($p->base_locations) ? $p->base_locations : [],
                    'broadcast' => $p->broadcast,
                    'operation_place' => $p->operation_place,
                    'arena_options' => $p->arena_options,   // {setup_prev:..,...} or null
                    'client' => $p->client,
                    'start_date' => optional($p->start_date)->format('Y-m-d'),
                    'start_time' => $p->start_time,
                    'end_time' => $p->end_time,
                    'staff_meet_time' => $p->staff_meet_time,    // 空＝社員と同じ
                    'staff_leave_time' => $p->staff_leave_time,
                    'event_enter_time' => $p->event_enter_time,
                    'event_start_time' => $p->event_start_time,
                    'event_end_time' => $p->event_end_time,
                    'event_time_tbd' => (bool) $p->event_time_tbd,
                    'location' => $p->location,
                    'is_outdoor' => $p->is_outdoor,   // true=屋外 / false=屋内 / null=未設定
                    'lodging' => $p->lodging,
                    // 前泊の集合時間。渡していなかったので、開き直すと空になり、もう一度保存すると消えていた（2026-12-21 見直しで発見）。
                    'stay_pre_meet_time' => $p->stay_pre_meet_time,
                    // 3択（自動/数える/数えない）は画面のラジオに合わせて文字で渡す。
                    'count_as_event' => $p->count_as_event === null ? 'auto' : ($p->count_as_event ? 'yes' : 'no'),
                    'assembly_type' => $p->assembly_type,
                    'assembly_detail' => $p->assembly_detail,
                    'staff_belongings' => $p->staff_belongings,
                    'staff_dresscode' => $p->staff_dresscode,
                    'staff_notes' => $p->staff_notes,
                    'staff_role' => $p->staff_role,
                    // 編集フォームには「6〜8」の形で戻す（入れたとおりに直せるように）。
                    'required_count' => Headcount::label($p->required_count_min, $p->required_count),
                    // 運営人数（IKUSA）も同じ形で戻す（「4〜6」と入れたらそのまま出す）。
                    'ikusa_count' => Headcount::label($p->ikusa_count_min, $p->ikusa_count),
                    'count_tentative' => (bool) $p->count_tentative,
                    'no_assign' => (bool) $p->no_assign,
                    'guest_count' => $p->guest_count,
                    'guest_count_type' => $p->guest_count_type,
                    'team_count' => $p->team_count,
                    'team_tentative' => (bool) $p->team_tentative,
                    'is_repeat' => (bool) $p->is_repeat,
                    'alcohol' => $p->alcohol,      // true=あり / false=なし / null=未設定
                    'catering' => $p->catering,
                    'audio_equipment' => $p->audio_equipment,
                    'transport' => $p->transport,
                    'pub_logo' => $p->pub_logo,
                    'pub_camera' => $p->pub_camera,
                    'pub_article' => $p->pub_article,
                    'pub_video' => $p->pub_video,
                    'ops_sheet_url' => $p->ops_sheet_url,
                    'note' => $p->note,
                    'status' => $p->status,
                ];

                // ── 複製のときだけ、新規登録として開き直す ──
                // 引き継がない項目（2026-08-18 baba 了承）：
                //   ・案件ID … 空にすると store() が新しい案件として発番する（元の案件は無傷）
                //   ・開催日 … 同じ日で二重に登録する事故を防ぐため、必ず入れ直してもらう
                //   ・運営シートURL … 元の案件のシートを指したままにしない
                // ※ ステータスは持ち回らなくてよい。新規は「下書き保存」か「確定」かで store() が決めるため。
                if ($sfDraft) {
                    // SFの下書き（IDは空）。複数日の商談・直しの連日イベントは「連日イベント」の行に入れておく。
                    $editProject['id'] = null;
                    $editProject['sf_series'] = $sfDraft['series'];
                } elseif (! $projectId) {
                    $copyFrom = [
                        'id' => $p->id,
                        'name' => $p->project_name ?: '（名称未定）',
                    ];
                    $editProject['id'] = null;
                    $editProject['start_date'] = '';
                    $editProject['ops_sheet_url'] = '';

                    // 本番案件から「予備日・リハ日・前日設営」を作る（2026-09-28 baba要望）。
                    // ?copy=<本番のID>&sub=予備日 で開く。案件の情報だけ引き継ぎ、時間と人数は空にする。
                    // ⚠ 何を空にするかは App\Support\SubDateProject が正本（ここに項目を並べない）。
                    if (SubDateProject::isType($subType)) {
                        $editProject = SubDateProject::apply($editProject, $subType, $p->id);
                        $copyFrom['subType'] = $subType;
                    }
                }
            }
        }

        // 「紐づく本番案件」の選択肢＝本物の本番案件（date_type=本番）。新規でも編集でも渡す。
        // 自分自身は除く（予備日が自分を親にしないように）。
        // ⚠ 3か月より前の本番は出さない（過去の取込で何千件にもなる）。ただし、いまつながっている本番は
        //   古くても必ず残す＝選択肢から消えると、保存したときにつながりが外れてしまう。
        $keepParentId = $projectId ? Project::whereKey($projectId)->value('parent_project_id') : null;
        $copyId = (string) $request->query('copy', '');
        $keepParentId = $keepParentId ?: ($copyId !== '' ? Project::whereKey($copyId)->value('parent_project_id') : null);
        $parentProjects = Project::where('date_type', '本番')
            ->when($projectId, fn ($q) => $q->where('id', '!=', $projectId))
            ->where(function ($q) use ($keepParentId) {
                RecentWindow::apply($q);
                if ($keepParentId) {
                    $q->orWhere('id', $keepParentId);
                }
            })
            ->orderBy('start_date')
            ->get()
            ->map(function (Project $p) {
                // ⚠ 企業名（お客様）も出す（2026-09-15・FBシート No.13 桑江さん）。
                //   案件名にはコンテンツ名が入っていることが多く、同じ日に同じコンテンツの案件が
                //   並ぶと、名前と日付だけではどれに紐づけるのか見分けられなかった。
                $client = trim((string) ($p->client ?? ''));

                return [
                    'id' => $p->id,
                    'label' => trim(($p->project_name ?: '（名称未定）')
                        .($client !== '' ? '／'.\App\Support\ClientName::withSama($client) : '')
                        .($p->start_date ? '（'.$p->start_date->format('n/j').'）' : '')),
                    // 探しやすくする材料（2026-10-16 baba「8月からの案件が残っていて分かりにくい」）。
                    // 画面は「今日以降」だけを並べ、上で入れた企業名と同じ案件を先頭にする。
                    'client' => $client,
                    'ymd' => $p->start_date ? $p->start_date->format('Y-m-d') : '',
                ];
            })
            ->values();

        // 営業担当プルダウン用：社員（role=employee）の名前一覧。
        // 並びは社歴順（入社日の古い人が上・未入力は末尾）＝baba要望 2026-08-24。
        // ⚠ 退職した人は候補に出さない（2026-10-16）。欄は手で打てるので、保存ずみの名前は消えない。
        $salesOwners = Person::employees()
            ->inService()
            ->bySeniority()
            ->pluck('name')
            ->filter()
            ->unique()
            ->values()
            ->all();

        // 登録拠点プルダウン用：拠点マスタ（有効なもの・並び順）。全拠点運用の土台（設計書19.2）。
        $offices = Office::where('active', true)->orderBy('sort_order')->pluck('name')->all();

        // 案件名（コンテンツ）の候補＝コンテンツ台帳（有効なもの）。
        // 以前は画面に12件ベタ書きで、台帳にあるコンテンツの多くが候補に出なかった（社内FBで指摘あり）。
        // 並びは「マスタ管理のコンテンツ台帳と同じ上からの順番」（並び順→ID順）。
        // ⚠ 以前はコンテンツ名の文字コード順だったため、台帳の見た目と並びが違っていた
        //   （baba指摘 2026-08-24。台帳の上＝CT-001 から出したい）。
        $contentOptions = Content::where('active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('content_name')
            ->filter()
            ->unique()
            ->values()
            ->all();

        // 拠点ごとの選択肢（集合形式・音響機材・移動車両・運営場所）。
        // 正本＝App\Support\OfficeOptions（マスタ管理で拠点ごとに書き換えられる）。
        // 画面には全拠点ぶん渡す＝「登録拠点」を選び直した瞬間にプルダウンの中身を入れ替えるため。
        // ※ 以前は画面に直書きで、東京にしか無い「大住」「広宣」「IKUSAカー」が
        //   他拠点でも出ていた（2026-08-21 baba）。
        $officeOptionMap = OfficeOptions::mapForAll(OfficeScope::options());

        // 既定の拠点＝編集ならその案件の拠点／新規ならログイン中の社員の拠点（無ければ東京）。
        $defaultOffice = $editProject['office']
            ?? (Auth::user()->office ?? '東京');

        // 編集で開いたときだけ、この案件の変更履歴（先-1）を新しい順に少しだけ添える。
        // 全部見たいときは専用画面（/project-history）へ。複製で開いたときは元案件の履歴なので出さない。
        // ※ 保存先テーブルがまだ無いサーバー（migrate 未実行）でも、この画面が開けなくならないようにする。
        $canShowHistory = $projectId && ProjectHistoryRecorder::available();
        $histories = $canShowHistory
            ? ProjectHistory::where('project_id', $projectId)
                ->orderByDesc('id')
                ->limit(self::FORM_HISTORY_LIMIT)
                ->get()
            : collect();
        $historyTotal = $canShowHistory
            ? ProjectHistory::where('project_id', $projectId)->count()
            : 0;

        // ── 危険日（高負荷日）の判定に使う「日ごとの負荷」＝DBの実案件から作る ──
        // これまで画面は凍結モックの /ecs/data/cases.js を読んで同日の案件を数えていたため、
        // 実データでは警告が出なかった（CLAUDE.md でモックは凍結＝参照元にしない方針）。
        // 編集中の案件はここから外す（自分を二重に数えないため）。
        $dayLoad = $this->dayLoad($projectId);

        return view('project_form', [
            'editProject' => $editProject,
            // SFの登録のあとの「カレンダーとフォルダの確認」から「✏ 直す」で来たとき、保存したら戻る先（2026-12-21 小沼さん）。
            'returnTo' => \App\Support\SfCreateConfirm::safeReturn($request->query('return_to')),
            // SFの受信箱の「✏ 編集」で開いたときだけ中身が入る（2026-12-04）。画面の上の目印と、保存先へ渡す受信箱のID。
            'sfDraft' => $sfDraft,
            // SFから登録した案件なら、SFの商談の名前とURL（2026-11-20）。それ以外は null＝何も出さない。
            // url はつなぎ先未設定なら null＝ボタンだけ出さない（「…から登録しました」の一文は出す）。
            // ⚠ 複製で開いたとき（新しい案件になる）は出さない。
            // 登録したあとにSFで変わったときの知らせ（2026-12-23 小沼さん）
            'sfChanges' => ($editProject && ! $copyFrom) ? array_values(array_filter([\App\Support\SfChange::forProject($editProject['id'] ?? null, Auth::user())])) : [],
            'sfOpportunity' => ($editProject && ! $copyFrom) ? \App\Support\SfOpportunityLink::forProjectInfo($editProject['id'] ?? null) : null,
            // ドライブのフォルダ（2026-12-04 小沼さん・正本＝App\Support\ProjectDriveFolder）。編集で開いたときだけ。
            //  url＝もう作ってある（連日イベントは根っこの案件のフォルダ）→「開く」だけ出す／canCreate＝押した人がドライブを許可ずみ。
            'driveFolder' => $this->driveFolderInfo(($editProject && ! $copyFrom) ? ($editProject['id'] ?? null) : null),
            // 「📅 カレンダーに登録」（2026-12-21 小沼さん・マイページと同じ部品）。編集で開いたときだけ。
            'projectCal' => $this->projectCalInfo(($editProject && ! $copyFrom) ? ($editProject['id'] ?? null) : null),
            'dayLoad' => $dayLoad,
            'histories' => $histories,
            'historyTotal' => $historyTotal,
            'historyLimit' => self::FORM_HISTORY_LIMIT,
            // 複製で開いたときだけ中身が入る（元になった案件の ID と名前）。画面の案内文に使う。
            'copyFrom' => $copyFrom,
            'parentProjects' => $parentProjects,
            // 「すでにある案件と結ぶ」欄に、いま同じ連日イベントにまとまっている日を全部出す（2026-12-23）。
            'seriesDays' => ($editProject && ! $copyFrom && ($sp = Project::find($editProject['id'] ?? null)))
                ? \App\Support\ProjectSeries::dayList($sp) : [],
            'salesOwners' => $salesOwners,
            // 新規登録のときの営業担当の初期値＝ログイン中の社員（2026-09-01）。
            // ⚠ これまで画面に 'baba' と直書きしてあり、誰が登録しても baba さんが入っていた
            //   （案内文には「既定はログイン中の社員です」と書いてあったのに合っていなかった）。
            //   スタッフ・見本アカウントのときは空にする（勝手に他人を入れない）。
            'meName' => (string) (auth()->user()?->role === 'employee' ? auth()->user()->name : ''),
            'offices' => $offices,
            'defaultOffice' => $defaultOffice,
            'contentOptions' => $contentOptions,
            'officeOptionMap' => $officeOptionMap,
            // アサインMTG日の予定表（/settings で保存）から計算した「基準日」＝今日までで一番新しいMTG日。
            // 開催日がこの日より後の登録を自動で「追加案件」に。予定が無ければ null（自動判定しない）。
            // ⚠ MTG日は拠点ごとに違うので「拠点 → 基準日」でまとめて渡す（2026-08-26 baba要望）。
            //   画面で登録拠点を選び直すと、その拠点の基準日で判定し直す。
            'assignMtgByOffice' => AssignMtg::currentByOffice($offices),
        ]);
    }

    /**
     * 編集画面の「📁 ドライブのフォルダ」の欄に出すもの（2026-12-04 小沼さん）。編集でないときは null＝欄を出さない。
     *  url＝もう作ってあるフォルダ（連日イベントは根っこの案件のもの）／configured＝Google連携の準備ずみ
     *  canCreate＝押した人がドライブを許可ずみ／allowed＝押してよい人（カレンダー登録と同じ＝営業担当か、案件を直せる人）
     */
    private function driveFolderInfo(?string $projectId): ?array
    {
        $project = $projectId ? Project::find($projectId) : null;
        if (! $project) {
            return null;
        }
        $me = Auth::user();

        return [
            'id' => (string) $project->id,
            'url' => \App\Support\ProjectDriveFolder::url($project),
            'configured' => \App\Support\GoogleCalendarSync::configured(),
            'canCreate' => \App\Support\GoogleCalendarSync::hasDrive($me instanceof Person ? $me : null),
            'allowed' => $me instanceof Person && \App\Http\Controllers\ProjectDriveFolderController::allowed($project, $me),
        ];
    }

    /**
     * 編集画面の「📅 カレンダーに登録」に渡すもの（2026-12-21 小沼さん）。部品は partials/project_calendar_js（マイページと同じ）。
     * 状態の正本＝ProjectEventCalendar::states。読めなくても画面は止めない（ボタンを出さないだけ）。
     *
     * @return array{id: string, states: array, gcal: array{configured: bool, linked: bool}}|null
     */
    private function projectCalInfo(?string $projectId): ?array
    {
        $project = $projectId ? Project::find($projectId) : null;
        if (! $project) {
            return null;
        }
        try {
            $me = Auth::user();

            return [
                'id' => (string) $project->id,
                'states' => \App\Support\ProjectEventCalendar::states([$project]),
                'gcal' => [
                    'configured' => \App\Support\GoogleCalendarSync::configured(),
                    'linked' => $me ? \App\Models\GoogleCalendarLink::whereKey($me->id)->exists() : false,
                ],
            ];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * 危険日の判定に使う「開催日 → その日の案件たち」。
     * 画面（危険日ヒント・保存前の確認）が cases.js のかわりに読む。
     *
     * 出す形＝['2026-09-20' => [['scale'=>'大型','fmt'=>'real','need'=>20,'name'=>'…'], ...]]
     * 下書き・手動アーカイブ・過去の案件は数えない（モックの ECS_casesOnDate と同じ考え方）。
     *
     * @param  string|null  $excludeId  編集中の案件（自分を二重に数えないため外す）
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function dayLoad(?string $excludeId = null): array
    {
        $today = Carbon::today();

        $rows = Project::whereNotNull('start_date')
            ->whereDate('start_date', '>=', $today->format('Y-m-d'))
            ->where('status', '!=', '下書き')
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->get(['id', 'project_name', 'start_date', 'scale', 'format', 'required_count', 'is_archived', 'office']);

        $out = [];
        foreach ($rows as $p) {
            if ($p->is_archived === true) {
                continue;
            }
            $key = $p->start_date->format('Y-m-d');
            $out[$key][] = [
                'scale' => (string) ($p->scale ?? ''),
                // 実施形態 → 画面の判定コード（online / long / real）。cases.js の ECS_fmtCode と同じ基準。
                'fmt' => $this->formatCode((string) ($p->format ?? '')),
                'need' => (int) ($p->required_count ?? 0),
                'name' => (string) $p->project_name,
                // 拠点のまとまり（東北→東京）。画面で「登録する拠点の案件だけ」を数えるのに使う
                // （2026-12-21 🐞 わたなべさん「全国のイベントで数えていて厳しすぎる」→小沼さん「登録する拠点だけで数える」）。
                'group' => OfficeScope::groupOf((string) $p->office),
            ];
        }

        return $out;
    }

    /** 実施形態の文字 → 判定コード。正本＝App\Support\ProjectFormats::countCode。 */
    private function formatCode(string $format): string
    {
        return ProjectFormats::countCode($format);
    }

    /**
     * 案件登録フォームの保存（新規作成 または 上書き更新）。
     * フォーム（project_form.blade.php）から POST されたデータを projects テーブルに入れる。
     * project_id が来ていれば該当案件を更新、無ければ新規作成。
     * intent: 'draft'＝下書き保存／'publish'＝募集中にして保存。
     */
    public function store(Request $request)
    {
        // 空欄（''）は null に揃える（数値・日付のチェックを通すため）。
        $request->merge(
            collect($request->except('_token'))
                ->map(fn ($v) => $v === '' ? null : $v)
                ->all()
        );

        $request->validate([
            'start_date' => ['nullable', 'date'],
        ]);

        // SFの受信箱の「✏ 編集」から来た保存（2026-12-04 小沼さん・正本＝App\Support\SfInboxDraft）。
        // ⚠ 案件は作らない（直した内容を受信箱の商談にとっておくだけ）。下の検証・中身の作り方は通常の保存と同じものを使う。
        // ⚠ 開くときだけでなく、保存するときも使ってよい人か確かめ直す（社員は自分の拠点の商談と担当営業の商談）。
        $sfItem = null;
        if ($request->filled('sf_item_id')) {
            $sfItem = SfInboxItem::find((int) $request->input('sf_item_id'));
            abort_unless($sfItem !== null, 404);
            abort_unless(SfInboxDraft::canUse($sfItem, Auth::user()), 403, 'ほかの拠点の商談です。');
            if (! SfInboxDraft::isOpen($sfItem)) {
                $err = 'この商談は取り込み待ちではないので、直した内容は保存できません（すでに登録ずみか、見送りになっています）。';

                return $request->input('sf_from') === 'inbox'
                    ? redirect('/sf-inbox')->with('error', $err)
                    : redirect('/mypage')->with('sf_error', $err);
            }
            // 検証は「確定」と同じ決まり（必須欄など）で行う＝登録したときに足りない案件ができないように。
            $request->merge(['intent' => 'publish']);
        }

        // intent: 'draft'＝下書き／'publish'＝確定／'next'＝確定して「同じ内容で次の日程」へ続ける。
        $intent = (string) $request->input('intent');
        $publish = in_array($intent, ['publish', 'next'], true);

        // ── 「確定」で保存するときの必須チェック（サーバー側）──
        // これまでサーバー側は開催日の形式だけ見ており、画面のJSを通らない経路（直接POST・
        // JSが動かないブラウザ）だと案件名も人数も空で登録できた。CSV一括取込は同じ3項目を
        // サーバーで見ているので、フォームも同じ基準にそろえる。
        // 「未定」にチェックが入っているものは、これまでどおり空でも通す（下書きも通す）。
        if ($publish) {
            $errors = [];
            $hasContent = trim((string) $request->input('content_names')) !== ''
                || trim((string) $request->input('oneoff_content_names')) !== '';
            if (! $hasContent && ! $request->boolean('content_tbd')) {
                $errors['content_names'] = '案件名（コンテンツ）を選ぶか、「コンテンツ未定」にチェックを入れてください。';
            }
            if (! $request->filled('start_date') && ! $request->boolean('date_tbd')) {
                $errors['start_date'] = '開催日を入力するか、「日付未定」にチェックを入れてください。';
            }
            // 「6〜8人」のような範囲でもよい（2026-08-25 baba）。読み方は Headcount が正本。
            // 「アサイン不要」（IKUSAは運営に入らない・2026-10-09）なら0名でよい＝人数の必須は見ない。
            $noAssign = $request->boolean('no_assign');
            $count = Headcount::parse($request->input('required_count'))['max'] ?? 0;
            if ($count < 1 && ! $request->boolean('count_tentative') && ! $noAssign) {
                $errors['required_count'] = '運営人数（全体人数）を入力するか、「人数は仮（未定）」にチェックを入れてください。';
            }
            // 運営人数（IKUSA）は必須から外した（2026-10-26 baba）。空でも保存できる。
            if ($errors) {
                return back()->withInput()->withErrors($errors);
            }
        }

        // 編集モード：project_id が来ていれば、その案件を上書き更新する（無ければ新規）。
        // ⚠ SFからの保存はいつも新規（ほかの案件を上書きしない）。
        $editing = ($request->filled('project_id') && ! $sfItem)
            ? Project::find($request->input('project_id'))
            : null;

        // コンテンツ名 → コンテンツマスタ（無ければ新規発番して作る）→ content_ids
        $names = collect(explode(',', (string) $request->input('content_names')))
            ->map(fn ($s) => trim($s))
            ->filter()
            ->unique()
            ->values();

        // 画面で「この案件だけで使う」を選んだ名前＝コンテンツ台帳には登録しない（単発コンテンツ）。
        // その案件限りのコンテンツで台帳が増え続けるのを防ぐため（社内要望・2026-08-04）。
        $oneOffNames = collect(explode(',', (string) $request->input('oneoff_content_names')))
            ->map(fn ($s) => trim($s))
            ->filter()
            ->unique()
            ->values();

        $contentIds = $this->resolveContentIds($names, $oneOffNames);

        $projectName = $names->isNotEmpty() ? $names->implode('・') : '（コンテンツ未定）';

        // 案件ID：編集なら既存IDを維持（変えると他の記録と紐づかなくなる）。新規は発番。
        $id = $editing ? $editing->id : $this->nextProjectId($request->input('start_date'));

        // 日程種別：チェックがあればその種別。無ければ「本番」。
        // ⚠ 知らない文字はそのまま入れない（入ると集計・バッジの分岐からこぼれて、
        //   どの画面にも出てこない案件ができる）。選べる種別はここが正本。
        //   2026-09-15 に「前日設営」を追加（FBシート No.13 桑江さん）。
        $subTypes = ['予備日', 'リハ日', '前日設営'];
        $dateType = '本番';
        if ($request->has('has_sub')) {
            $picked = (string) $request->input('date_type_sub');
            $dateType = in_array($picked, $subTypes, true) ? $picked : '本番';
        }

        // status の決め方。新規＝確定で「未着手」/下書きで「下書き」。
        // 編集＝確定は下書きのときだけ「未着手」に進める（進行中の状態は壊さない）。下書き保存は「下書き」へ。
        if ($editing) {
            $status = $publish
                ? ($editing->status === '下書き' ? '未着手' : $editing->status)
                : '下書き';
        } else {
            $status = $publish ? '未着手' : '下書き';
        }

        // ARENA場所貸しのときだけ、IKUSA側で対応する7項目（あり/なし）をまとめて保存する。
        $isArena = str_contains((string) $request->input('format'), 'ARENA');
        $arenaOptions = $isArena ? [
            'setup_prev' => $request->input('arenaSetupPrev'),
            'light_setup' => $request->input('arenaLightSetup'),
            'mc' => $request->input('arenaMc'),
            'av_staff' => $request->input('arenaAvStaff'),
            'layout' => $request->input('arenaLayout'),
            'broadcast' => $request->input('arenaBroadcast'),
            'meal' => $request->input('arenaMeal'),
        ] : null;

        // 紐づく本番案件は「予備日・リハ日として登録する」にチェックがあるときだけ意味を持つ。
        // ⚠ 本番の案件を編集したときは、いまの結びつき（連日イベントの2日目など）をそのまま残す。
        //   以前はここで必ず空にしていたので、連日イベントの2日目を編集画面で保存すると
        //   結びつきが外れて「1日だけの案件」に戻っていた（2026-11-12 に気づいて直した）。
        //   結ぶ・外すは編集画面の「ほかの日の案件と結ぶ」（POST /projects/series-link）で行う。
        $parentId = $request->has('has_sub')
            ? ($request->input('parent_project_id') ?: null)
            : (($editing && ($editing->date_type ?: '本番') === '本番') ? $editing->parent_project_id : null);

        $attributes = [
            'project_name' => $projectName,
            'content_ids' => $contentIds,
            // 入力された名前そのもの。台帳に登録しない単発コンテンツも、ここに残るので
            // あとで編集画面を開いたときに名前が消えない。
            'content_names' => $names->all(),
            'category' => $request->input('addtl'),
            'is_toc' => $request->has('is_toc'),   // toC（一般消費者向け）チェック
            'yomi' => $request->input('yomi'),
            'yomi_expected' => $request->input('yomi_expected'),
            'scale' => $request->input('scale'),
            'is_recruiting' => ! $request->has('noRecruit'),  // 「募集しない」未チェック＝募集する
            'is_multi' => $request->input('multi') === 'あり',
            'date_type' => $dateType,
            'parent_project_id' => $parentId,
            'sales_owners' => $request->filled('sales_owner') ? [$request->input('sales_owner')] : null,
            'agency' => $request->input('agency'),
            // 登録拠点＝案件がどの拠点のものか（設計書19.2）。送信値を優先し、
            // 無ければ編集時は既存を維持／新規はログイン者の拠点（無ければ東京）。
            // ⚠ 拠点マスタに無い名前は受け付けない（タイポで「どの拠点からも見えない案件」になるため）。
            'office' => $this->validOffice($request->input('office'))
                ?: ($editing->office ?? (Auth::user()->office ?? OfficeScope::DEFAULT_OFFICE)),
            'format' => $request->input('format'),
            // オンラインツールは実施形態が「オンライン」のときだけ保存（それ以外は初期値zoomが残らないよう null）。
            'online_tool' => str_contains((string) $request->input('format'), 'オンライン')
                ? $request->input('onlineTool')
                : null,
            'base_locations' => $request->input('baseLocation') ?: null,
            'broadcast' => $request->input('broadcast'),
            'operation_place' => $request->input('operation_place'),
            'arena_options' => $arenaOptions,
            // クライアント名は書き方をそろえて保存する（末尾の「様」「御中」と前後の空白を落とす）。
            // 混ざると同じお客様が別々に数えられ、リピート判定と履歴が分かれるため。
            'client' => ClientName::normalize($request->input('client')),
            'start_date' => $request->input('start_date'),
            'start_time' => $request->input('start_time'),
            'end_time' => $request->input('end_time'),
            // スタッフに見せる集合・解散。空＝社員と同じ（スタッフ画面が start_time / end_time に落ちる）。
            // 空文字ではなく null で持つ＝「未入力」と「たまたま同じ時刻を入れた」を混ぜない。
            'staff_meet_time' => ClockTime::normalize((string) $request->input('staff_meet_time')),
            'staff_leave_time' => ClockTime::normalize((string) $request->input('staff_leave_time')),
            'event_enter_time' => $request->input('event_enter_time'),
            'event_start_time' => $request->input('event_start_time'),
            'event_end_time' => $request->input('event_end_time'),
            // イベント時間（入場・開始・終了）がまだ決まっていない＝画面に「本番時間未定」と出す
            'event_time_tbd' => $request->has('event_time_tbd'),
            'location' => $request->input('location'),
            'is_outdoor' => $request->filled('outdoor') ? ($request->input('outdoor') === '屋外') : null,
            'lodging' => $request->input('lodging'),
            // 前泊の集合時間（2026-09-15・FBシート No.14）。⚠ 当日の集合時間（start_time）とは別もの。
            'stay_pre_meet_time' => $request->input('stay_pre_meet_time') ?: null,
            // イベント数として数えるか（先-2）。auto＝null／yes＝true／no＝false。
            // 数え方の正本は App\Support\EventCount（自動のルールもそこに置く）。
            'count_as_event' => match ((string) $request->input('count_as_event', 'auto')) {
                'yes' => true,
                'no' => false,
                default => null,   // auto（未指定も自動あつかい）
            },
            'assembly_type' => $request->input('assembly_type'),
            // ⚠ 集合場所の詳細（assembly_detail）と、スタッフ本人に伝えること
            //   （staff_belongings / staff_dresscode / staff_notes）はここでは触らない。
            //   入力する場所をスタッフ公開ボードの「📣 スタッフに伝えること」1か所にまとめたため
            //   （2026-08-21 baba）。ここで拾うと、案件を保存し直すたびに空で上書きしてしまう。
            'staff_role' => $request->input('staff_role'),
            // 運営人数は「6〜8人」のように範囲で入れられる（2026-08-25 baba）。
            // ⚠ 計算に使う数字（required_count）は範囲の**多いほう**。
            //   こうすると「残り○名」の計算をひとつも変えずに「8人埋まって初めて満員」になる。
            'required_count' => Headcount::parse($request->input('required_count'))['max'],
            'required_count_min' => Headcount::parse($request->input('required_count'))['min'],
            // 運営人数（IKUSA）＝そのうち自社で出す人数（2026-09-18 baba要望）。
            // ⚠ **覚えておくための数字**。募集・残り◯名・自動アサイン・スタッフ画面の締切は
            //   今までどおり全体人数（required_count）で動く。ここに付け替えない。
            'ikusa_count' => Headcount::parse($request->input('ikusa_count'))['max'],
            'ikusa_count_min' => Headcount::parse($request->input('ikusa_count'))['min'],
            'count_tentative' => $request->has('count_tentative'),
            // アサイン不要（IKUSAは運営に入らない・2026-10-09）。正本＝Project::scopeNeedsAssign。
            'no_assign' => $request->boolean('no_assign'),
            'guest_count' => $request->filled('guest_count') ? (int) $request->input('guest_count') : null,
            'guest_count_type' => $request->input('guestCount'),
            'team_count' => $request->filled('team_count') ? (int) $request->input('team_count') : null,
            'team_tentative' => $request->has('team_tentative'),
            'is_repeat' => $request->has('is_repeat'),
            'alcohol' => $request->filled('alcohol') ? ($request->input('alcohol') === 'あり') : null,
            'catering' => $request->input('catering'),
            'audio_equipment' => $request->input('audio_equipment'),
            'transport' => $request->input('transport'),
            'pub_logo' => $request->input('pub_logo'),
            'pub_camera' => $request->input('pub_camera'),
            'pub_article' => $request->input('pub_article'),
            'pub_video' => $request->input('pub_video'),
            'ops_sheet_url' => $request->input('ops_sheet_url'),
            'note' => $request->input('note'),
            // status はアサインの進み具合（上で編集／新規を考慮して決めた値）。
            'status' => $status,
        ];

        // SFの受信箱の「✏ 編集」からの保存：案件は作らず、直した内容を受信箱の商談にとっておいて、来た画面に戻す（その商談のカードを開いて）。
        if ($sfItem) {
            SfInboxDraft::saveEdits($sfItem, $attributes, SfInboxDraft::seriesRowsFrom($request), Auth::id());
            $done = '直した内容を保存しました（まだ案件はできていません）。「案件として登録」を押すと、この内容で案件ができます。';

            return $request->input('sf_from') === 'inbox'
                ? redirect('/sf-inbox?show=waiting&office=all#sf-item-'.$sfItem->id)->with('status', $done)
                : redirect('/mypage#sf-item-'.$sfItem->id)->with('sf_status', $done)->with('sf_open_item', $sfItem->id);
        }

        $seriesCreated = [];   // この保存で連日イベントとして作った日（他の拠点へのお願いも同じに付ける）
        if ($editing) {
            // 上書き更新。公開状態（staff_published）は触らず維持する。
            $gearOld = ['transport' => $editing->transport, 'audio_equipment' => $editing->audio_equipment];
            $namesOld = array_values((array) ($editing->content_names ?? []));
            $editing->update($attributes);
            $message = "案件「{$projectName}」を更新しました。（ID: {$id}）";
            // コンテンツを変えたら、ドライブのフォルダも今のコンテンツの場所へ移す（2026-12-22 小沼さん）。保存した人のGoogle名義。
            // 連携が無い・移せないときは保存は済んでいる＝知らせだけ（編集画面に「📁 移す」ボタンが残る）。正本＝ProjectDriveFolder::relocate
            if ($namesOld !== array_values((array) ($editing->content_names ?? [])) && Auth::user() instanceof Person) {
                try {
                    $moved = \App\Support\ProjectDriveFolder::relocate(Auth::user(), $editing);
                    if ($moved['message'] !== '') {
                        $message .= ' '.$moved['message'];
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            // 編集で「連日イベント」に日程を足したときも、その日の案件を作って同じイベントに結ぶ（2026-12-21 小沼さん）。
            // これまでは新規登録のときしか作らず、「保存しました」と出るのに日程が増えていなかった。
            // ・本番の案件だけ（予備日・リハ日の案件は、その本番の画面で足す）。
            // ・結ぶ先はまとまりの1日目（2日目を開いて足しても、同じイベントになる）。
            // ・すでにまとまりにある日は作らない。スタッフはコピーしない（足した日は人を決めずに募集できる）。
            if (($editing->date_type ?: '本番') === '本番') {
                $rootId = (string) ($editing->parent_project_id ?: $id);
                // 状態は元の案件から写さない（「確定」が写ると、足した日がアサインの必要な案件に出てこない）。
                $dayAttrs = ['status' => $publish ? '未着手' : '下書き'] + $attributes;
                $extra = $this->createSeriesDays($request, $rootId, $dayAttrs, $seriesCreated);
                if ($extra > 0) {
                    $message .= " 連日イベントとして、ほかに {$extra} 日ぶんの案件を足しました（スタッフはまだ決まっていません）。";
                    foreach ($seriesCreated as $day) {
                        \App\Support\NewProjectNotice::notify($day);
                    }
                }
            }
        } else {
            // 新規作成。IDを発番し、登録直後は非公開（公開はボードで担当が行う）。
            $attributes['id'] = $id;
            $attributes['staff_published'] = false;
            $created = Project::create($attributes);
            $label = $publish ? '「募集中」で' : '下書きとして';
            $message = "案件「{$projectName}」を{$label}保存しました。（ID: {$id}）";

            // 連日イベント＝2日目からの日程ぶんも、同じ内容で作って**同じイベントとして結ぶ**
            // （2026-09-15・FBシート No.16）。結び方は既存の parent_project_id と同じ
            // ＝まとまりの正本は App\Support\ProjectSeries。
            $extra = $this->createSeriesDays($request, $id, $attributes, $seriesCreated);
            if ($extra > 0) {
                $message .= " 連日イベントとして、ほかに {$extra} 日ぶんの案件も作りました（全".($extra + 1).'日）。';
            }

            // 差し込み案件の知らせ（先人 #19・2026-12-09）。連日は1通にまとめる。送れなくても保存は済んでいる。
            $lastDay = $extra > 0 ? Project::where('parent_project_id', $id)->max('start_date') : null;
            \App\Support\NewProjectNotice::notify($created, $extra, $lastDay ? substr((string) $lastDay, 0, 10) : null);
        }

        // 他の拠点にお願いする（ヘルプ／巻き取り）。2026-08-28 baba要望。
        $shared = $this->saveShare($id, $attributes['office'] ?? null, $request);
        if ($editing && $shared !== '') {
            \App\Support\CalendarFollow::projectChanged($id);   // お願いを外したときも予定の題名を直す
        }
        // 連日イベントで作った日にも同じ印を付ける。これまでは保存した1日だけで、相手の拠点に2日目から出なかった（2026-12-21 見直しで発見）。
        foreach ($seriesCreated as $day) {
            $this->saveShare((string) $day->id, $attributes['office'] ?? null, $request);
        }
        if ($shared !== '') {
            $message .= ' '.$shared;
        }

        // ② 移動・音響で号を書き換えたら、保存した人の名義で車・機材のカレンダーにも押さえ直す（12/3 小沼さん）。
        // うまくいかなくても保存は済んでいる＝知らせだけ足す。
        // ⚠ 上の saveShare のあとに置く＝巻き取りを同時に変えたとき、新しい拠点の車・機材で押さえるため（2026-12-25）。
        if ($editing) {
            try {
                $editing->unsetRelation('shares');
                foreach (GearCalendars::pushOnSave(Auth::user(), $editing, $gearOld) as $note) {
                    $message .= ' '.$note;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // 「同じ内容で次の日程を追加」＝保存したあと、同じ内容を入れた新規フォームをもう一度開く。
        // 中身は複製（?copy=）と同じ仕組みで、開催日と運営シートURLだけ空になる
        // （これまでは案件一覧に戻ってしまい、続けて登録できなかった・2026-08-21 baba）。
        if ($intent === 'next') {
            return redirect('/project-form?copy='.urlencode($id))
                ->with('status', $message.' 続けて次の日程を登録できます（開催日を入れてください）。');
        }

        // 新しく登録したときは、一覧ではなくその案件の編集画面へ（2026-12-21 小沼さん）。
        // 「📁 ドライブのフォルダを作る」「📅 カレンダーに登録」は案件IDができてからでないと押せないため、
        // 保存した直後にそのまま押せるようにする。上書き更新は今までどおり一覧へ戻る。
        if (! $editing) {
            return redirect('/project-form?project='.urlencode($id))
                ->with('status', $message.' 続けて、上の「📁 ドライブのフォルダを作る」「📅 カレンダーに登録」も押せます。');
        }

        // 「カレンダーとフォルダの確認」から直しに来たときは、その一覧に戻す（2026-12-21 小沼さん）。この一覧以外には戻さない。
        $returnTo = \App\Support\SfCreateConfirm::safeReturn($request->input('return_to'));
        if ($returnTo !== null) {
            return redirect($returnTo)->with('status', $message.' 直した内容で、作る予定とフォルダを見直しました。');
        }

        return redirect('/projects')->with('status', $message);
    }

    /**
     * 拠点マスタにある名前なら返す。無ければ null（＝呼び出し側の既定にまかせる）。
     * ⚠ タイポや古い拠点名をそのまま保存すると、その案件がどの拠点からも見えなくなる。
     */
    private function validOffice(?string $office): ?string
    {
        $office = trim((string) $office);

        return ($office !== '' && in_array($office, OfficeScope::options(), true)) ? $office : null;
    }

    /**
     * 案件登録の「他の拠点にお願いする（ヘルプ／巻き取り）」を保存する。2026-08-28 baba要望。
     *
     * 【なぜ要るか】
     * 「東京で取った案件を福岡に巻き取ってもらう」ができなかった。
     * ⚠ これまで project_shares に書ける唯一の入口（アサイン表の「自拠点にコピー」）が
     *   共有先を**押した人の拠点に固定**していたため、相手の拠点の人が自分で押すのを待つしかなかった。
     *   全拠点で使い始める前は、東京と名古屋しか ECS を触っていないので、それでは記録できない。
     *
     * 【決まり】
     *  ・案件は**複製しない**。projects.office（取ってきた拠点）はそのままで、印だけ残す。
     *  ・1案件につき相手はひとつ（unique(project_id, office)）。選び直したら前のものは消す。
     *  ・空（「お願いしない」）を選んだら、この案件の共有をすべて消す。
     *  ・⚠ 相手に自分の拠点は選べない（画面側で外しているが、ここでも弾く）。
     *
     * @return string 画面に足すお知らせ（何もしなければ空文字）
     */
    private function saveShare(string $projectId, ?string $ownOffice, Request $request): string
    {
        // 2026-12-03 FB No.34（桑江さん）：お願いする拠点をいくつでも選べる画面から来たとき。
        if ($request->has('share_multi')) {
            return $this->saveShares($projectId, $ownOffice, $request);
        }
        // 欄そのものが送られてこない画面（取込・APIなど）からは触らない＝勝手に消さない。
        if (! $request->has('share_office')) {
            return '';
        }

        $office = trim((string) $request->input('share_office', ''));
        $kind = trim((string) $request->input('share_kind', ''));

        $existing = ProjectShare::where('project_id', $projectId)->get();

        if ($office === '') {
            if ($existing->isEmpty()) {
                return '';
            }
            $existing->each->delete();   // 1件ずつ消す＝外したことが知らせに届く（ProjectChangeNotice）

            return '他の拠点へのお願いは外しました。';
        }

        // 拠点マスタに無い名前は受け付けない（タイポでどこにも出てこない印を作らない）。
        if (! in_array($office, OfficeScope::options(), true)) {
            return '';
        }
        // 自分の拠点には頼めない。
        if ($ownOffice !== null && $office === $ownOffice) {
            return '';
        }
        if (! in_array($kind, ['ヘルプ', '巻き取り'], true)) {
            $kind = '巻き取り';
        }

        // 相手はひとつ。選び直したら前のものは消す。
        ProjectShare::where('project_id', $projectId)
            ->where('office', '!=', $office)
            ->get()->each->delete();

        ProjectShare::updateOrCreate(
            ['project_id' => $projectId, 'office' => $office],
            ['kind' => $kind, 'created_by' => Auth::id()]
        );

        return "{$office}に「{$kind}」でお願いする印を付けました。";
    }

    /**
     * 「他の拠点にお願いする」をいくつでも保存する（2026-12-03 FB No.34 桑江さん）。
     *
     *  ・share_offices[]＝チェックした拠点、share_kinds[拠点]＝その拠点の区分（巻き取り／ヘルプ）。
     *  ・画面にはいまの印がぜんぶチェック済みで出る＝**チェックが外れた拠点の印は消す**（選んだとおりにそろえる）。
     *  ・拠点マスタに無い名前・自分の拠点は受け付けない（1拠点だけのときと同じ）。
     *  ・すでにある印は区分だけ直す（origin_helps など他の列はそのまま）。
     */
    private function saveShares(string $projectId, ?string $ownOffice, Request $request): string
    {
        $valid = OfficeScope::options();
        $kinds = (array) $request->input('share_kinds', []);
        $want = [];
        foreach ((array) $request->input('share_offices', []) as $office) {
            $office = trim((string) $office);
            if (! in_array($office, $valid, true) || ($ownOffice !== null && $office === $ownOffice)) {
                continue;
            }
            $kind = trim((string) ($kinds[$office] ?? ''));
            $want[$office] = in_array($kind, ['ヘルプ', '巻き取り'], true) ? $kind : '巻き取り';
        }

        $before = ProjectShare::where('project_id', $projectId)->pluck('kind', 'office')->all();

        ProjectShare::where('project_id', $projectId)
            ->whereNotIn('office', array_keys($want) ?: [''])
            ->get()->each->delete();   // 1件ずつ消す＝外したことが知らせに届く（ProjectChangeNotice）
        foreach ($want as $office => $kind) {
            $row = ProjectShare::firstOrNew(['project_id' => $projectId, 'office' => $office]);
            $row->kind = $kind;
            if (! $row->exists) {
                $row->created_by = Auth::id();
            }
            $row->save();
        }

        if ($want == $before) {
            return '';
        }
        if ($want === []) {
            return '他の拠点へのお願いは外しました。';
        }
        $list = implode('・', array_map(fn ($o, $k) => "{$o}（{$k}）", array_keys($want), $want));

        return "{$list}にお願いする印を付けました。";
    }

    /**
     * すでにある本番の案件どうしを「連日イベント」として結ぶ／外す（POST /projects/series-link）。
     * 2026-11-12 小沼さん：アサイン表の取込で1日ずつ別々にできた4日間のイベントを、あとから1つにまとめたい。
     *
     *  ・id＝結びたい案件、parent_id＝同じイベントのほかの日の案件（空なら「外す」）。
     *  ・結び方は連日イベントの登録と同じ（parent_project_id に「根っこ」を入れる）。
     *    相手がすでに別の案件に結ばれていれば、その根っこに結ぶ＝まとまりは必ず1つになる。
     *  ・この案件に結ばれていた日（子）がいれば、一緒に新しい根っこへ移す（宙に浮かせない）。
     *  ⚠ 結べるのは本番どうしだけ。リハ日・前日設営・予備日は「日程種別」で本番に紐づける。
     *  ⚠ 中身（時間・人数・アサイン・公開）には一切触らない。変わるのは結びつきだけ。
     */
    public function linkSeries(Request $request)
    {
        $request->validate([
            'id' => ['required', 'string', 'exists:projects,id'],
            'parent_id' => ['nullable', 'string'],
            'parent_ids' => ['nullable', 'array'],
            'parent_ids.*' => ['nullable', 'string'],
        ]);

        $project = Project::findOrFail($request->input('id'));
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }
        if (($project->date_type ?: '本番') !== '本番') {
            return response()->json(['ok' => false, 'message' => 'リハ日・前日設営・予備日は、ここでは結べません。「日程種別」で本番の案件に紐づけてください。'], 422);
        }

        // 相手は1件（parent_id）でも、何件でも（parent_ids）。2026-12-23 セールスさん「2日以上結び付けたい」。
        $ids = array_values(array_unique(array_filter(array_map(
            fn ($v) => trim((string) $v),
            array_merge((array) $request->input('parent_ids', []), [(string) $request->input('parent_id', '')])
        ), fn ($v) => $v !== '')));

        // 外す＝この案件を「1日だけの案件」に戻す。
        if ($ids === []) {
            $project->parent_project_id = null;
            $project->save();

            return response()->json(['ok' => true, 'root' => null, 'days' => 1,
                'list' => ProjectSeries::dayList($project->fresh()), 'message' => '連日イベントの結びつきを外しました。']);
        }

        $targets = [];
        foreach ($ids as $tid) {
            $target = Project::find($tid);
            if (! $target || $target->id === $project->id) {
                return response()->json(['ok' => false, 'message' => '結ぶ相手の案件が見つかりません。'], 422);
            }
            if ($deny = ProjectAccess::denyJson($target)) {
                return $deny;
            }
            if (($target->date_type ?: '本番') !== '本番') {
                return response()->json(['ok' => false, 'message' => '結ぶ相手は、本番の案件を選んでください。'], 422);
            }
            $targets[] = $target;
        }

        DB::transaction(function () use ($project, $targets) {
            // 1件目：この案件（とこの案件に結ばれていた日）を、相手のまとまりの根っこへ移す（前からの動き）。
            // 相手がこの案件に結ばれている（＝もう同じまとまり）なら何もしない。
            $rootId = ProjectSeries::rootId($targets[0]);
            if ($rootId !== $project->id) {
                Project::where('parent_project_id', $project->id)->get()
                    ->each(function (Project $child) use ($rootId) {
                        if ($child->id !== $rootId) {
                            $child->parent_project_id = $rootId;
                            $child->save();
                        }
                    });
                $project->parent_project_id = $rootId;
                $project->save();
            }
            $rootId = ProjectSeries::rootId($project->fresh());

            // 2件目から：相手のまとまりごと（根っこと、そこに結ばれている日すべて）を、同じ根っこへ寄せる。
            foreach (array_slice($targets, 1) as $t) {
                $other = ProjectSeries::rootId($t->fresh());
                if ($other === $rootId) {
                    continue;   // もう同じまとまり
                }
                Project::where('parent_project_id', $other)->get()
                    ->each(function (Project $child) use ($rootId) {
                        $child->parent_project_id = $rootId;
                        $child->save();
                    });
                $head = Project::find($other);
                if ($head) {
                    $head->parent_project_id = $rootId;
                    $head->save();
                }
            }
        });

        $fresh = $project->fresh();
        $root = ProjectSeries::rootId($fresh);
        $list = ProjectSeries::dayList($fresh);
        $days = count($list);

        return response()->json(['ok' => true, 'root' => $root, 'days' => $days, 'list' => $list,
            'message' => "連日イベント（全{$days}日）として結びました。"]);
    }

    /**
     * ケータリングの種類・メモを DB に保存する（案件一覧の詳細から・POST /projects/catering）。
     * 公開ボードの時間保存と同じ「1項目だけ更新」のやり方。送られた項目だけ書き換える。
     * catering ＝「無」や空なら実質「なし」。catering_note ＝内容・時間・食数などの自由メモ。
     */
    public function saveCatering(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string'],
            'catering' => ['sometimes', 'nullable', 'string', 'max:50'],
            'catering_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $project = Project::findOrFail($data['id']);
        // 他拠点の案件は変えられない（2026-12-25・正本＝ProjectAccess。キャンセル・セルの保存と同じ決まり）。
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }
        if ($request->has('catering')) {
            $project->catering = trim((string) $request->input('catering')) ?: null;
        }
        if ($request->has('catering_note')) {
            $project->catering_note = trim((string) $request->input('catering_note')) ?: null;
        }
        $project->save();

        return response()->json(['ok' => true]);
    }

    /**
     * 案件一覧の詳細セル（D／SD／物品担当／移動／音響）を保存する（POST /projects/cells）。
     * ケータリングと同じ「1項目だけ更新」の考え方。1セルずつ変える運用なので、
     * 送られてきたキーだけ書き換える（送っていない項目は消さない）。空文字は null（担当なし）に倒す。
     * 担当（director_id/sd_id/goods_owner_id）は社員（people の employee）に実在するIDだけ受け付け、
     * それ以外（空・不正なID）はすべて null＝担当なしにする。
     */
    public function saveCells(Request $request)
    {
        $request->validate([
            'id' => ['required', 'string', 'exists:projects,id'],
            'director_id' => ['nullable', 'string'],
            'sd_id' => ['nullable', 'string'],
            'goods_owner_id' => ['nullable', 'string'],
            // 配信担当（2026-09-18・FB No.21）。社員（全拠点）から選ぶ＋外部業者は自由入力。
            'broadcast_owner_id' => ['nullable', 'string'],
            'broadcast_owner_name' => ['nullable', 'string', 'max:100'],
            // 複数選べるようにしたので、つないだ文字（電車+IKUSAカー+...）が入る（2026-08-25 baba）。
            'transport' => ['nullable', 'string', 'max:200'],
            'audio_equipment' => ['nullable', 'string', 'max:200'],
            // 備考（社員だけが見るメモ）。アサイン系の画面からもその場で直せるようにした（2026-08-21 baba）。
            'note' => ['nullable', 'string', 'max:2000'],
            // アサイン状況。日別ボードの「✓ 確定にする」から保存する（2026-08-21 baba）。
            // 下書き・キャンセルはここでは扱わない（案件登録・削除の流れで決まるものなので混ぜない）。
            'status' => ['nullable', 'in:未着手,調整中,確定,完了'],
            // スタッフ募集を続けるか（日別ボードの「募集を再開する」）。2026-09-01。
            'recruit' => ['nullable', 'boolean'],
            // 制作・記録（案件一覧の詳細でその場保存）
            'pub_logo' => ['nullable', 'string', 'max:20'],
            'pub_camera' => ['nullable', 'string', 'max:20'],
            'pub_article' => ['nullable', 'string', 'max:20'],
            'pub_video' => ['nullable', 'string', 'max:20'],
            // 準備チェック（案件一覧の詳細で付け外し・その場保存）
            'prep_line_box' => ['nullable', 'boolean'],
            'prep_line_created' => ['nullable', 'boolean'],
            'prep_line_sent' => ['nullable', 'boolean'],
            'prep_line_double_check' => ['nullable', 'boolean'],
            'prep_handover' => ['nullable', 'boolean'],
            'prep_script' => ['nullable', 'boolean'],
        ]);

        $project = Project::findOrFail($request->input('id'));
        // 拠点チェック（保存の入口で必ず通す）＝他拠点の案件をURL直打ちで書き換えられないようにする。
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }

        // D／SD＝アサインの役割なので、保存先は assignments に一本化する（2026-08-05 baba確定）。
        // 古い列（director_id / sd_id）にも同じ値を「写し」で書く＝表示がまだ古い列を読む画面が壊れないため。
        // 中身は App\Support\DirectorSync が担当（D決め画面と同じルールを1か所にまとめている）。
        if ($request->has('director_id') || $request->has('sd_id')) {
            DirectorSync::apply(
                $project,
                $request->input('director_id'),
                $request->input('sd_id'),
                $request->has('director_id'),   // 送られたキーだけ触る（セル1つずつ変える運用のため）
                $request->has('sd_id'),
            );
        }

        // 物品担当はアサインの役割ではないので projects のまま（baba確定）。
        // 実在の社員IDのみ採用し、空・不正は null（担当なし）。
        if ($request->has('goods_owner_id')) {
            $val = trim((string) $request->input('goods_owner_id'));
            $project->goods_owner_id = ($val !== '' && Person::employees()->whereKey($val)->exists())
                ? $val
                : null;
        }

        // 配信担当（2026-09-18・FB No.21）。物品担当と同じ持ち方だが、選べるのは**全拠点の社員**。
        // ⚠ 外部業者（名簿にいない相手）は名前を自由入力で残す＝社員と両方入れてもよい。
        if ($request->has('broadcast_owner_id')) {
            $val = trim((string) $request->input('broadcast_owner_id'));
            $project->broadcast_owner_id = ($val !== '' && Person::employees()->whereKey($val)->exists())
                ? $val
                : null;
        }
        if ($request->has('broadcast_owner_name')) {
            $val = trim((string) $request->input('broadcast_owner_name'));
            $project->broadcast_owner_name = $val !== '' ? $val : null;
        }

        // 移動・音響：送られたキーだけ更新。空文字は null（未設定）に。
        foreach (['transport', 'audio_equipment', 'pub_logo', 'pub_camera', 'pub_article', 'pub_video'] as $key) {
            if ($request->has($key)) {
                $val = trim((string) $request->input($key));
                $project->{$key} = $val !== '' ? $val : null;
            }
        }

        // 備考。アサイン系の画面（日別ボード・案件別アサイン・ピックアップ）からもここへ保存する。
        // 保存の入口をこの1か所に寄せている＝拠点チェックと編集履歴（ProjectHistoryRecorder）が自動で効く。
        // 改行はそのまま残す（前後の空白だけ落とす）。空にしたら null＝未記入に戻す。
        if ($request->has('note')) {
            $val = trim((string) $request->input('note'));
            $project->note = $val !== '' ? $val : null;
        }

        // アサイン状況（未着手／調整中／確定／完了）。日別ボードの「✓ 確定にする」がここへ来る。
        // ⚠ 確定にしても募集は締めない。人数が足りていなくて募集を続けたい案件があるため（2026-09-01 baba）。
        //   締めるのは下の recruit（「🔒 この人数で足りている」）＝別の意思表示。
        if ($request->filled('status')) {
            $project->status = $request->input('status');
        }

        // スタッフ募集を締める／再開する。
        // 日別ボードの「🔒 この人数で足りている」＝false、「＋ 追加募集する」＝true。
        // ⚠ 運営人数（required_count）は触らない＝セールスが書いた予定をそのまま残す（2026-09-01 baba）。
        //   考え方は App\Support\RecruitStatus のコメントにまとめてある。
        if ($request->has('recruit')) {
            $project->is_recruiting = $request->boolean('recruit');
        }

        // 準備チェック（LINE作成＝箱／LINE招待／LINE概要送付／LINEダブチェ／引き継ぎ／台本）。
        // 送られたキーだけ更新＝チェック1つ押すたびに、その1つだけを保存する（2026-08-21 baba）。
        foreach (['prep_line_box', 'prep_line_created', 'prep_line_sent', 'prep_line_double_check', 'prep_handover', 'prep_script'] as $key) {
            if ($request->has($key)) {
                $project->{$key} = $request->boolean($key);
            }
        }

        $gearOld = array_intersect_key($project->getOriginal(), array_flip(['transport', 'audio_equipment']));
        $project->save();

        // ② 移動・音響で号を書き換えたら、保存した人の名義でカレンダーにも押さえ直す（12/3 小沼さん）。
        // 知らせ（gear）は空なら出さない。うまくいかなくても保存は済んでいる。
        $gear = [];
        try {
            $gear = GearCalendars::pushOnSave(Auth::user(), $project, $gearOld);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['ok' => true, 'gear' => $gear]);
    }

    /**
     * 手動アーカイブ（隠す／戻す）を保存する（POST /projects/archive）。
     * is_archived＝true でアーカイブ（隠す）、false で戻す（表示に復帰）。
     * これを保存すると、開催日による自動判定より手動が優先される（index の実効アーカイブ判定を参照）。
     */
    public function setArchive(Request $request)
    {
        $request->validate([
            'id' => ['required', 'string', 'exists:projects,id'],
            'archived' => ['required', 'boolean'],
        ]);

        $project = Project::findOrFail($request->input('id'));
        // 他拠点の案件は変えられない（2026-12-25・正本＝ProjectAccess。キャンセル・セルの保存と同じ決まり）。
        if ($deny = ProjectAccess::denyJson($project)) {
            return $deny;
        }
        $project->is_archived = $request->boolean('archived');
        $project->save();

        return response()->json(['ok' => true]);
    }

    /**
     * キャンセルの切り替え（POST /projects/cancel）。2026-08-26 baba要望。
     *
     * ・記録は消さない（削除とは別）。実施形態・状態・アサインもそのまま残る。
     * ・キャンセルにすると、イベント数に数えなくなり（App\Support\EventCount）、
     * これからの仕事を並べる画面（アサイン表・D決め・公開ボード・日別ボード・
     * スタッフ画面）から外れる。
     * ⚠ 拠点チェックを通す（他拠点の案件を勝手に中止にできないように）。
     */
    public function setCancelled(Request $request)
    {
        $request->validate([
            'id' => ['required', 'string', 'exists:projects,id'],
            'cancelled' => ['required', 'boolean'],
        ]);

        $project = Project::findOrFail($request->input('id'));
        if (! ProjectAccess::canEdit($project)) {
            return response()->json(['ok' => false, 'message' => 'この案件は他の拠点のものなので変えられません。'], 403);
        }

        $project->is_cancelled = $request->boolean('cancelled');
        $project->save();

        return response()->json(['ok' => true]);
    }

    /**
     * 巻き取ってもらった案件に「自拠点からも人を出す」を付ける／外す（2026-09-30 baba要望）。
     * 付けると、登録した拠点の日別ボードにもこの案件が出る（OfficeScope::hideTakenOver）。
     * ⚠ 付け外しできるのは登録した拠点（ProjectAccess::canEdit）。スタッフ公開ボードには出さない（公開は引き取った拠点が決める）。
     */
    public function setOriginHelps(Request $request)
    {
        $request->validate([
            'id' => ['required', 'string', 'exists:projects,id'],
            'on' => ['required', 'boolean'],
        ]);

        $project = Project::findOrFail($request->input('id'));
        // ⚠ 引き取った拠点も案件は直せる（canEdit）が、この印は「登録した拠点が人を出すか」なので登録した拠点だけ。
        $owner = ($project->office ?? '') !== '' ? $project->office : OfficeScope::DEFAULT_OFFICE;
        $mine = (Auth::user()->office ?? '') !== '' ? Auth::user()->office : OfficeScope::DEFAULT_OFFICE;
        if (! ProjectAccess::canEdit($project) || $owner !== $mine) {
            return response()->json(['ok' => false, 'message' => 'この印は、案件を登録した拠点（'.$owner.'）だけが付けられます。'], 403);
        }

        $n = ProjectShare::where('project_id', $project->id)->where('kind', '巻き取り')
            ->update(['origin_helps' => $request->boolean('on')]);
        if ($n === 0) {
            return response()->json(['ok' => false, 'message' => 'この案件は他の拠点に巻き取られていません。'], 422);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * 新しく登録する前に「同じ日・同じ会社の案件」がもう無いかを返す（GET /project-form/duplicates・🐞#21）。
     * 読むだけ。登録は止めない（画面が「それでも登録しますか？」と聞く）。正本＝App\Support\DuplicateProjects。
     */
    public function duplicates(Request $request)
    {
        $client = $request->query('client');
        $parent = $request->query('parent');
        $same = \App\Support\DuplicateProjects::find((array) $request->query('dates', []),
            is_string($client) ? $client : null, is_string($parent) ? $parent : null);

        return response()->json(['rows' => $same->map(fn (Project $p) => \App\Support\DuplicateProjects::label($p))->all()]);
    }

    /**
     * 案件の削除（POST /projects/{id}/delete）。
     * キャンセルになったイベントの案件を一覧から消すための機能。ログイン済みの社員以上が実行できる
     * （誰が実行できるかはルート側で制御済み。ここでは触らない）。
     * 案件だけ消すと、その案件に紐づくアサイン（assignments.project_id）や、複数日案件の予備日・リハ日
     * （parent_project_id でこの案件を親に指す子案件）が宙に浮いて残ってしまう。
     * そこでトランザクションでまとめて「子案件も含めたアサイン → 案件本体（子案件も）」の順に削除する。
     */
    public function destroy($id)
    {
        // 案件IDは文字列（例 P-2026-0001）。無ければ落とさず一覧へ戻して知らせる。
        $project = Project::find($id);
        if (! $project) {
            return redirect('/projects')
                ->with('status', '指定の案件が見つかりませんでした（すでに削除された可能性があります）。');
        }

        // 他拠点の案件は消せない（2026-12-25・正本＝ProjectAccess。まとめて削除と同じ決まり）。理由を一覧の上に出す。
        if (! ProjectAccess::canEdit($project)) {
            return redirect('/projects')
                ->with('status', 'この案件は他の拠点の案件なので、削除していません。削除できるのは、その拠点の社員と管理者以上だけです。');
        }

        // メッセージ用の表示名。未設定でも壊れないように代替名を用意する。
        $name = $project->project_name ?: '（名称未定）';

        // この案件を親に持つ子案件（予備日・リハ日）のIDも集めて、一緒に消す対象にする。
        $childIds = Project::where('parent_project_id', $id)->pluck('id')->all();
        $targetIds = array_merge([$id], $childIds);

        DB::transaction(function () use ($targetIds) {
            // 先にアサインを消す（割り当てが宙に浮いて残らないように）。
            Assignment::whereIn('project_id', $targetIds)->delete();
            // そのあとで案件本体（子案件も含む）を消す。
            // ⚠ まとめて消すと保存イベントを通らないので、「だれが消したか」をここで残す（🐞#21・2026-12-25）。
            Project::whereIn('id', $targetIds)->get()->each(fn (Project $p) => ProjectHistoryRecorder::recordDeleted($p));
            Project::whereIn('id', $targetIds)->delete();
        });

        return redirect('/projects')->with('status', "案件「{$name}」を削除しました。");
    }

    /**
     * 日別ボードの「🗑 まとめて削除」（POST /projects/bulk-delete）。2026-10-05 baba要望。
     * アサイン表の取込でIDがずれ、ダブって登録された案件をまとめて片づけるための一時的な入口。
     *
     * ・preview=1 のときは**消さずに**、案件ごとの「入っている人／エントリー」の件数だけ返す
     *   （画面はこれを見せて確認してから、preview なしでもう一度呼ぶ）。
     * ・消し方は1件ずつの削除（destroy）と同じ＝子案件（予備日・リハ日）とアサインも一緒に消す。
     *   ⚠ エントリー（applications）は消さない（1件ずつの削除と同じ。エントリーの点検の③で追える）。
     * ・⚠ Administratorだけ（ルートの tier:admin）＋共通設定のスイッチが入っているときだけ。
     * ・拠点で書き換えてよい案件だけ（他拠点の案件は外して件数だけ知らせる）。
     */
    public function bulkDestroy(Request $request)
    {
        if (! BoardBulkDelete::enabled()) {
            return response()->json(['ok' => false, 'message' => 'まとめて削除は、いま「Administrator（管理）」のページで止めています。'], 403);
        }
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['string'],
            'preview' => ['nullable', 'boolean'],
        ]);

        $targets = Project::whereIn('id', array_values(array_unique($data['ids'])))->get();
        $allowed = $targets->filter(fn (Project $p) => ProjectAccess::canEdit($p))->values();
        $blocked = $targets->count() - $allowed->count();
        $ids = $allowed->pluck('id')->all();
        $childIds = $ids ? Project::whereIn('parent_project_id', $ids)->pluck('id')->all() : [];
        $all = array_values(array_unique(array_merge($ids, $childIds)));

        if ($request->boolean('preview')) {
            $asg = Assignment::whereIn('project_id', $all)->where('status', '!=', 'キャンセル')
                ->selectRaw('project_id, count(*) as n')->groupBy('project_id')->pluck('n', 'project_id');
            $app = \App\Models\Application::whereIn('project_id', $all)
                ->selectRaw('project_id, count(*) as n')->groupBy('project_id')->pluck('n', 'project_id');
            $children = $childIds ? Project::whereIn('id', $childIds)->get(['id', 'parent_project_id'])->groupBy('parent_project_id') : collect();

            $rows = $allowed->map(function (Project $p) use ($asg, $app, $children) {
                $kids = ($children->get($p->id) ?? collect())->pluck('id')->all();
                $mine = array_merge([$p->id], $kids);

                return [
                    'id' => $p->id,
                    'name' => $p->project_name ?: '（名称未定）',
                    'date' => optional($p->start_date)->format('Y-m-d'),
                    'members' => array_sum(array_map(fn ($i) => (int) ($asg[$i] ?? 0), $mine)),
                    'entries' => array_sum(array_map(fn ($i) => (int) ($app[$i] ?? 0), $mine)),
                    'children' => count($kids),
                ];
            })->all();

            return response()->json(['ok' => true, 'rows' => $rows, 'blocked' => $blocked]);
        }

        DB::transaction(function () use ($all) {
            // 1件ずつの削除と同じ順＝先にアサイン、そのあと案件本体（子案件も含む）。
            Assignment::whereIn('project_id', $all)->delete();
            Project::whereIn('id', $all)->get()->each(fn (Project $p) => ProjectHistoryRecorder::recordDeleted($p));   // だれが消したかを残す（🐞#21）
            Project::whereIn('id', $all)->delete();
        });

        return response()->json(['ok' => true, 'deleted' => count($ids), 'children' => count($childIds), 'blocked' => $blocked]);
    }

    /**
     * CSV一括取込（project_import.blade.php → POST /project-import）。
     * 記入済みCSVを読み、1行ずつチェックして OK 行だけを projects に登録する。
     * チェック基準は画面側の JS と同じ（案件名・開催日の形式・運営人数の3必須）。
     * エラー行は登録しない。終わったら案件一覧へ件数サマリ付きで戻る。
     */
    public function import(Request $request)
    {
        $request->validate([
            'csv' => ['required', 'file', 'mimes:csv,txt'],
        ]);

        // CSV を行配列にする（BOM除去・文字コードをUTF-8にそろえる・CRLF対応）。
        // ExcelがShift_JISで保存したCSVもここで読めるようにしている（App\Support\CsvText）。
        $raw = (string) file_get_contents($request->file('csv')->getRealPath());
        $raw = CsvText::toUtf8($raw);
        $lines = preg_split('/\r\n|\r|\n/', trim($raw));

        if (count($lines) < 2) {
            return redirect('/project-import')
                ->with('import_error', 'CSVにデータ行がありません（1行目の見出しのみ、または空です）。');
        }

        // 見出し行 → 列名→位置 の対応表。
        // ECSのテンプレートの列名だけでなく、**アサイン表（東京アサイン表）の列名でも読める**
        // （日程→開催日／コンテンツ→案件名／顧客名(代理店名)→クライアント 等）。
        // 読み替えの表は App\Support\ProjectImportColumns。2026-08-06 baba要望＝
        // 「アサイン表をCSVにして、列を並べ替えずにそのまま取り込みたい」。
        $header = str_getcsv(array_shift($lines), ',', '"', '');
        $resolved = ProjectImportColumns::resolve($header);
        $col = $resolved['map'];
        $unmappedColumns = $resolved['unmapped'];   // 取り込まなかった見出し（あとで画面に出す）

        $get = function (array $row, string $name) use ($col) {
            $i = $col[$name] ?? null;
            $value = ($i !== null && isset($row[$i])) ? trim((string) $row[$i]) : '';
            if ($value === '') {
                return '';
            }
            // 時刻の列は「8:00」に直す（Excelのシリアル値 0.3333… でも読めるように）。
            if (in_array($name, ProjectImportColumns::TIME_COLUMNS, true)) {
                return ProjectImportColumns::normalizeTime($value) ?: $value;
            }

            return $value;
        };

        $okCount = 0;
        $errors = [];   // 「2行目：開催日の形式が…」のような説明を貯める
        // 運営人数が空欄で「仮」を入れた行の説明（2026-09-08）。
        // ⚠ 黙って数字を入れない＝何名をどう出したかを必ず知らせる。
        $estimated = [];
        $notInLedger = [];      // 台帳に無かったコンテンツ名（2026-09-29 から台帳に足さない）
        $importContents = null; // 台帳の引き当て（読むのは1回だけ）
        $lineNo = 1;    // 見出しを除いた人間向けの行番号（1始まり）

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue; // 空行はスキップ
            }
            $lineNo++;
            $row = str_getcsv($line, ',', '"', '');

            $name = $get($row, '案件名');
            // 開催日は「2026/7/20」「2026年7月20日」「Excelの日付（数字）」でも読めるように直す。
            // 年が入っていない「7/20」は勘で補わない＝エラーにして人に直してもらう。
            $rawDate = $get($row, '開催日');
            $date = ProjectImportColumns::normalizeDate($rawDate);
            $count = $get($row, '運営人数');

            // --- 必須3項目のチェック（JSの validate と同じ基準）---
            $rowErrors = [];
            if ($name === '') {
                $rowErrors[] = '案件名が空です';
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! $this->isRealDate($date)) {
                $rowErrors[] = $rawDate !== ''
                    ? "開催日が読めません（{$rawDate}）。年から入れてください（例 2026-07-20）"
                    : '開催日が空です（例 2026-07-20）';
            }
            // 「6〜8」のような範囲も受ける（2026-08-25 baba）。読み方は Headcount が正本。
            // ⚠ ctype_digit だと「6〜8」を弾いてしまう。
            // ⚠ 2026-09-08 baba要望：**空欄はエラーにしない**＝参加人数とコンテンツから
            //   「仮」の人数を出して入れる（0のままだと「必要0名」になり、人が足りないことに
            //   気づけない）。書いてあるのに読めないときは、今までどおりエラーにする。
            if ($count !== '' && (Headcount::parse($count)['max'] ?? 0) < 1) {
                $rowErrors[] = '運営人数が読めません（例 16 ／ 6〜8）';
            }
            if ($rowErrors) {
                $errors[] = "{$lineNo}行目（{$name}）：".implode('／', $rowErrors);

                continue;
            }

            // --- OK行を登録 ---
            // コンテンツ（複数可）。⚠ 取込では台帳に足さない（2026-09-29 baba「コンテンツは量産しないでほしい」）。
            //   「謎パ・格付けバトル」のような欄は区切って1つずつ台帳につなぐ。正本＝App\Support\ImportContents。
            $importContents ??= new ImportContents;
            $contents = $importContents->resolve((string) $name);
            $contentIds = $contents['ids'];
            foreach ($contents['unknown'] as $u) {
                $notInLedger[$u] = true;
            }

            $guest = ctype_digit($get($row, 'お客様人数')) ? (int) $get($row, 'お客様人数') : null;
            $scale = $get($row, '案件規模') ?: null;

            // ⚠ 運営人数が空のときは「仮」で置く（2026-09-08 baba要望）。
            //   出し方の正本＝App\Support\RequiredCountEstimate（画面に書き写さない）。
            //   仮で入れたことが分かるように count_tentative（運営人数は仮）を立てる。
            $countMax = Headcount::parse((string) $count)['max'];
            $countMin = Headcount::parse((string) $count)['min'];
            $tentative = false;
            if ($countMax === null) {
                $est = RequiredCountEstimate::for($contentIds, $scale, $guest);
                $countMax = $est['count'];
                $countMin = null;
                $tentative = true;
                $estimated[] = "{$lineNo}行目（{$name}）：{$est['count']}名 ← {$est['reason']}";
            }

            Project::create([
                'id' => $this->nextProjectId($date),
                'project_name' => $contents['names'] !== [] ? implode('・', $contents['names']) : $name,
                'content_ids' => $contentIds,
                'content_names' => $contents['names'],
                'category' => $get($row, '区分') ?: null,
                // toC列に「toC/toc/あり/○/はい/1」があれば一般消費者向け＝true。空欄はtoB扱い。
                'is_toc' => in_array($get($row, 'toC'), ['toC', 'toc', 'あり', '○', '◯', 'はい', '1'], true),
                'yomi' => $get($row, '確度') ?: null,
                'scale' => $scale,
                'is_recruiting' => $get($row, 'スタッフ募集') !== '募集しない',
                'is_multi' => $get($row, '複数案件') === 'あり',
                'date_type' => $get($row, '日程種別') ?: '本番',
                'parent_project_id' => $get($row, '紐づく本番案件') ?: null,
                'sales_owners' => $get($row, '営業担当') ? [$get($row, '営業担当')] : null,
                'format' => $get($row, '実施形態') ?: null,
                'broadcast' => $get($row, '配信種別') ?: null,
                'operation_place' => $get($row, '運営場所') ?: null,
                'client' => ClientName::normalize($get($row, 'クライアント')),
                'agency' => $get($row, '代理店名') ?: null,
                'staff_role' => $get($row, '担当体制') ?: null,
                'start_date' => $date,
                'start_time' => $get($row, '集合時間') ?: null,
                'end_time' => $get($row, '解散時間') ?: null,
                'event_enter_time' => $get($row, 'イベント入場') ?: null,
                'event_start_time' => $get($row, 'イベント開始') ?: null,
                'event_end_time' => $get($row, 'イベント終了') ?: null,
                'location' => $get($row, '会場住所') ?: null,
                'is_outdoor' => $get($row, '屋内外') ? ($get($row, '屋内外') === '屋外') : null,
                'lodging' => $get($row, '宿泊') ?: null,
                'assembly_type' => $get($row, '集合形式') ?: null,
                'required_count' => $countMax,
                'required_count_min' => $countMin,
                // 空欄から出した仮の人数か（画面に「仮」と出る／あとで人が本当の数を入れる）。
                'count_tentative' => $tentative,
                'guest_count' => $guest,
                'team_count' => ctype_digit($get($row, 'チーム数')) ? (int) $get($row, 'チーム数') : null,
                'is_repeat' => $get($row, 'リピート') === 'あり',
                'alcohol' => $get($row, 'お酒') ? ($get($row, 'お酒') === 'あり') : null,
                'catering' => $get($row, 'ケータリング') ?: null,
                // 旧い名前（SANWA・クラシックプロ大など）は今の名前（サンワ・CLASSIC PRO大）で受ける（12/3）
                'audio_equipment' => \App\Support\OfficeOptions::renameOld('audio_equipment', $get($row, '音響機材') ?: null),
                'transport' => $get($row, '移動車両') ?: null,
                'pub_logo' => $get($row, 'ロゴ') ?: null,
                'pub_camera' => $get($row, 'カメラ') ?: null,
                'pub_article' => $get($row, '事例記事') ?: null,
                'pub_video' => $get($row, '動画') ?: null,
                // ⚠ ディレクター列は取り込まない（2026-08-05 baba確定＝取込の時点ではDが決まっていないため）。
                //    Dは「D決め画面」または案件一覧のプルダウンで決める＝保存先は assignments に一本化。
                // 物品担当は名前 → 名簿(people)から一致を探してID化（無ければ空欄）。アサインの役割ではないので projects のまま。
                'goods_owner_id' => $this->personIdByName($get($row, '物品担当')),
                'ops_sheet_url' => $get($row, '運営シートURL') ?: null,
                'prep_line_sent' => $get($row, '準備:LINE概要送付') === '済',
                'prep_handover' => $get($row, '準備:引き継ぎ') === '済',
                'prep_script' => $get($row, '準備:台本') === '済',
                'note' => $get($row, '備考') ?: null,
                'status' => '未着手',          // 取込分は「未着手」で登録
                'staff_published' => false,    // 取込直後は非公開（公開はボードで担当が行う）
            ]);
            $okCount++;
        }

        $msg = "CSVから{$okCount}件の案件を取り込みました。";
        // ⚠ 仮で入れた人数は必ず知らせる（黙って入れると「セールスが入れた数」と区別が付かない）。
        if ($estimated) {
            $msg .= ' ⚠ 運営人数が空欄だった'.count($estimated).'件は「仮」で入れました'
                .'（案件一覧に「仮」と出ます。決まったら直してください）：'.implode(' / ', $estimated).'。';
        }
        if ($errors) {
            $msg .= ' エラー'.count($errors).'件は取り込みませんでした：'.implode(' / ', $errors);
        }
        // 台帳に無かったコンテンツ名（足していない＝単発あつかい）。⚠ 黙って落とさない。
        if (! empty($notInLedger)) {
            $msg .= ' ℹ 次のコンテンツ名はコンテンツ台帳に無かったので、台帳には足さず「単発」で入れました'
                .'（台帳に入れたいときはマスタ管理で足してください）：'.implode(' / ', array_keys($notInLedger)).'。';
        }
        // どの列を無視したかを必ず知らせる（アサイン表のCSVをそのまま入れたときに
        // 「入ったつもりで入っていない項目」に気づけるようにするため）。
        if ($unmappedColumns) {
            $msg .= ' ※ 取り込まなかった列：'.implode('・', $unmappedColumns)
                .'（ECSに対応する項目がありません。必要なら教えてください）';
        }

        return redirect('/projects')->with('status', $msg);
    }

    /**
     * コンテンツ名の一覧 → content_ids（配列）。
     * マスタに無ければ CT-### を発番して新規作成する。store()/import() で共用。
     *
     * $oneOffNames＝「この案件だけで使う」と選ばれた名前。台帳には作らず、IDも持たない
     * （名前は projects.content_names に残るので、案件からは見える）。
     * CSV一括取込は選ぶ画面が無いため渡さない＝今までどおり台帳に登録する。
     */
    private function resolveContentIds(Collection $names, ?Collection $oneOffNames = null): array
    {
        $oneOffNames = $oneOffNames ?: collect();

        return $names->map(function ($name) use ($oneOffNames) {
            // ⚠ 空白だけの名前で台帳を作らない（2026-08-31）。
            //   前後の空白を落として空なら何もしない＝マスタ管理に「名前が空の行」が
            //   増えるのを防ぐ。過去案件の取込（PastProjectImportController）は元から
            //   同じ守りが入っていて、こちらだけ抜けていた。
            $name = trim((string) $name);
            if ($name === '') {
                return null;
            }
            $existing = Content::where('content_name', $name)->first();
            if ($existing) {
                return $existing->id;
            }
            // 台帳に無い名前のうち「この案件だけで使う」ものは、台帳に作らない。
            if ($oneOffNames->contains($name)) {
                return null;
            }
            // CT-### の空き番号を発番して新しいコンテンツを作る
            $maxNum = Content::all()
                ->map(fn ($c) => (int) preg_replace('/\D/', '', $c->id))
                ->max() ?? 0;
            $newId = 'CT-'.str_pad($maxNum + 1, 3, '0', STR_PAD_LEFT);
            Content::create([
                'id' => $newId,
                'content_name' => $name,
                'category' => 'その他',
                'is_physical' => false,
                'active' => true,
            ]);

            return $newId;
        })->filter()->values()->all();   // 単発コンテンツ（null）は content_ids に入れない
    }

    /**
     * 案件IDを発番：P-YYYY-NNNN（年は開催日。未定なら今年）。store()/import() で共用。
     */
    private function nextProjectId(?string $startDate): string
    {
        $year = $startDate ? Carbon::parse($startDate)->year : Carbon::now()->year;
        $prefix = 'P-'.$year.'-';
        $maxSeq = Project::where('id', 'like', $prefix.'%')->get()
            ->map(fn ($p) => (int) substr($p->id, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad($maxSeq + 1, 4, '0', STR_PAD_LEFT);
    }

    /**
     * 連日イベント（同じ案件を複数日で開催）の「2日目から」を作る。2026-09-15・FBシート No.16。
     *
     * 【なぜ要るか】これまでは同じ内容を1日ずつ登録し直すしかなく、
     * さらに「この3件は同じイベントです」という結び付きがどこにも残らなかった。
     *
     * 【決まり】
     *  ・1日目＝上で保存した案件。2日目からをここで作り、`parent_project_id` に1日目を入れて結ぶ。
     *    ⚠ 新しい列は作っていない。まとまりの見分け方の正本＝App\Support\ProjectSeries。
     *  ・日程種別はすべて「本番」（予備日・リハ日・前日設営とは別もの）。
     *  ・中身は1日目と同じ。**開催日と運営シートURLだけ**を入れ替える
     *    （運営シートは日ごとに別のものを貼るため、コピーすると取り違える）。
     *  ・公開は1日ずつ担当が行う＝作った時点では全部 非公開。
     *  ・⚠ 読めない日付・1日目と同じ日・重複した日は黙って飛ばす（変な案件を増やさない）。
     *
     * 【2026-10-16 追加（baba要望「1つの案件は1回の登録で完結させたい」）】
     *  ・行ごとに**種別**（本番／リハ日／前日設営／予備日＝series_types[]）を選べる。
     *    例：本番3日＋リハ1日を1回の保存で作る。リハ日なども1日目に結ぶ（同じイベント）。
     *  ・行ごとに**集合・解散の時間**（series_start[]／series_end[]）と**運営人数**（series_count[]）を入れられる。
     *    空なら1日目と同じ（baba決定 2026-10-16「行ごとに入れる・空なら本番と同じ」）。
     *    ⚠ 時間を変えたら、スタッフだけ別の集合・解散（staff_meet/leave_time）は空に戻す
     *      ＝1日目のスタッフ時間が残ると、違う日の時間がスタッフに出る。
     *
     * @param  array<string, mixed>  $attributes  1日目の中身
     * @return int 作った日数
     */
    private function createSeriesDays(Request $request, string $firstId, array $attributes, array &$created = []): int
    {
        if (! $request->has('has_series')) {
            return 0;
        }

        $first = (string) ($attributes['start_date'] ?? '');
        $seen = [$first => true];
        // 編集で足すとき：まとまりにすでにある日（1日目・ほかの日）は作らない。
        foreach (Project::query()->where('id', $firstId)->orWhere('parent_project_id', $firstId)->pluck('start_date') as $d) {
            $seen[substr((string) $d, 0, 10)] = true;
        }
        $made = 0;

        $types = (array) $request->input('series_types', []);
        $starts = (array) $request->input('series_start', []);
        $ends = (array) $request->input('series_end', []);
        $counts = (array) $request->input('series_count', []);

        foreach ((array) $request->input('series_dates', []) as $i => $raw) {
            $date = trim((string) $raw);
            if ($date === '' || ! $this->isRealDate($date) || isset($seen[$date])) {
                continue;
            }
            $seen[$date] = true;

            $type = (string) ($types[$i] ?? '本番');
            if (! SubDateProject::isType($type)) {
                $type = '本番';
            }

            $day = $attributes;
            $day['id'] = $this->nextProjectId($date);
            $day['start_date'] = $date;
            $day['date_type'] = $type;
            // 行ごとの時間・人数（空なら1日目と同じ）。
            $st = trim((string) ($starts[$i] ?? ''));
            $en = trim((string) ($ends[$i] ?? ''));
            if (preg_match('/^\d{1,2}:\d{2}$/', $st)) {
                $day['start_time'] = $st;
                $day['staff_meet_time'] = null;
            }
            if (preg_match('/^\d{1,2}:\d{2}$/', $en)) {
                $day['end_time'] = $en;
                $day['staff_leave_time'] = null;
            }
            $cnt = trim((string) ($counts[$i] ?? ''));
            if ($cnt !== '' && ctype_digit($cnt)) {
                $day['required_count'] = (int) $cnt;
                $day['required_count_min'] = null;
            }
            $day['parent_project_id'] = $firstId;
            $day['staff_published'] = false;
            // 運営シートは日ごとに別物。コピーすると1日目のシートを見て作業してしまう。
            $day['ops_sheet_url'] = null;

            $created[] = Project::create($day);
            $made++;
        }

        return $made;
    }

    /** 名前 → people のID（社員・スタッフ問わず先頭一致1件）。無ければ null。 */
    private function personIdByName(string $name): ?string
    {
        if ($name === '') {
            return null;
        }

        return Person::where('name', $name)->value('id');
    }

    /** YYYY-MM-DD が実在する日付か（2026-13-40 などを弾く）。 */
    private function isRealDate(string $date): bool
    {
        [$y, $m, $d] = array_pad(explode('-', $date), 3, '0');

        return checkdate((int) $m, (int) $d, (int) $y);
    }
}
