<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectHistory;
use App\Support\AssignmentHistory;
use App\Support\LineGroupText;
use App\Support\OfficeScope;
use App\Support\ProjectHistoryRecorder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * 案件の編集履歴（/project-history）。先人の要件定義 先-1（2026-08-18）。
 *
 * ねらい：9月から複数人で同じ案件を触るので、「集合時間が変わっているけど誰が直した？」に
 *   その場で答えられるようにする。案件編集画面の下にも新しい20件を出しているが、
 *   ここは「案件をまたいで・古いところまで」追うための画面。
 *
 * 見える範囲は拠点で絞る（全拠点運用・設計書19.2）。他拠点の案件の履歴は出さない。
 * この画面は見るだけ。履歴は消せない（消せると記録の意味が無くなるため）。
 */
class ProjectHistoryController extends Controller
{
    /** 1ページに出す件数。 */
    private const PER_PAGE = 100;

    /** 期間の選択肢＝ラベル => さかのぼる日数（null＝全期間）。 */
    private const PERIODS = [
        '7'   => '直近7日',
        '30'  => '直近30日',
        '90'  => '直近90日',
        'all' => 'すべて',
    ];

    public function index(Request $request)
    {
        // 保存先テーブルがまだ無いサーバー（migrate 未実行）でも、エラー画面にせず
        // 「まだ記録はありません」と案内だけ出す。履歴は補助の機能なので画面は開けるようにする。
        if (! ProjectHistoryRecorder::available()) {
            return view('project_history', [
                'histories'      => new LengthAwarePaginator([], 0, self::PER_PAGE),
                'projectId'      => '',
                'projectLabel'   => null,
                'personId'       => '',
                'period'         => 'all',
                'periods'        => self::PERIODS,
                'peopleOptions'  => collect(),
                'projectOptions' => collect(),
                'projectInfo'    => [],
                'needsSetup'     => true,
                'kind'           => 'project',
                'kindCounts'     => ['project' => 0, 'assign' => 0],
            ]);
        }

        $projectId = trim((string) $request->query('project', ''));
        $personId  = trim((string) $request->query('person', ''));
        $period    = (string) $request->query('period', '30');
        // どちらのページか（2026-11-25 小沼さん）：project＝案件の情報の変更／assign＝アサイン（入れた・外した・仮→確定）。
        $kind      = $request->query('kind') === 'assign' ? 'assign' : 'project';
        if (! isset(self::PERIODS[$period])) {
            $period = '30';
        }

        // 見てよい案件のID（拠点で絞る）。管理者以上は全拠点なので null＝絞らない。
        $officeScope = OfficeScope::filter($request);
        $visibleIds = $officeScope === null
            ? null
            : OfficeScope::applyToProjects(Project::query(), $officeScope)->pluck('id')->all();

        // 消した案件は projects に無いので、拠点は「削除」の行に残した目印で見分ける（🐞#21・2026-12-25）。
        $goneIds = [];
        if ($officeScope !== null) {
            $labels = array_map(fn ($o) => ProjectHistoryRecorder::deletedLabel($o), OfficeScope::members($officeScope));
            $ids = ProjectHistory::where('action', 'deleted')->whereIn('field_label', $labels)->distinct()->pluck('project_id')->all();
            $goneIds = array_values(array_diff($ids, Project::whereIn('id', $ids)->pluck('id')->all()));   // 同じ番号の案件がまたできていたら、そちらの拠点に従う
        }
        $inScope = fn ($q) => $q->when($visibleIds !== null, fn ($w) => $w->whereIn('project_id', array_merge($visibleIds, $goneIds)));

        $query = $inScope(ProjectHistory::query()->orderByDesc('id'));
        if ($projectId !== '') {
            $query->where('project_id', $projectId);
        }
        if ($personId !== '') {
            $query->where('person_id', $personId);
        }
        if ($period !== 'all') {
            $query->where('created_at', '>=', Carbon::today()->subDays((int) $period));
        }

        // ページごとの件数（タブに出す）。⚠ 分ける前に数える。
        $kindCounts = [
            'assign'  => (clone $query)->where('field', AssignmentHistory::FIELD)->count(),
            'project' => (clone $query)->where(fn ($q) => $q->whereNull('field')->orWhere('field', '!=', AssignmentHistory::FIELD))->count(),
        ];
        // ⚠ field が空（新規登録・削除・エントリーの付け替え）は「案件の情報」の側に入れる。
        //    `!=` だけだと空（NULL）の行が落ちるので、whereNull と並べる。
        $kind === 'assign'
            ? $query->where('field', AssignmentHistory::FIELD)
            : $query->where(fn ($q) => $q->whereNull('field')->orWhere('field', '!=', AssignmentHistory::FIELD));

        $histories = $query->paginate(self::PER_PAGE)->withQueryString();

        // 絞り込みプルダウンの選択肢は「履歴に実際に出てくる人・案件」だけにする
        // （名簿全員を並べると、一度も触っていない人まで出て選びにくいため）。
        //
        // ⚠ `distinct()` ＋ 選択していない列での並べ替え（例：ORDER BY id）は **MySQLではエラーになる**
        //   （SQLiteでは通るので気づきにくい／2026-08-18 にテストサーバーで500になった）。
        //   同じ意味を groupBy＋max() で書く。これならSQLiteでもMySQLでも通る。
        $scopeQuery = fn () => $inScope(ProjectHistory::query());

        $peopleOptions = $scopeQuery()
            ->whereNotNull('person_id')
            ->selectRaw('person_id, max(person_name) as person_name')
            ->groupBy('person_id')
            ->orderBy('person_name')
            ->get();

        $projectOptions = $scopeQuery()
            ->selectRaw('project_id, max(project_name) as project_name, max(id) as last_id')
            ->groupBy('project_id')
            ->orderByDesc('last_id')   // 最近さわった案件を上に
            ->limit(300)
            ->get();

        // 案件名だけでは「何日のどの企業様の案件か」が分からない（2026-10-13 baba）。
        // 開催日と企業名を案件IDごとに引いておく。履歴の行には当時の案件名しか残っていないため、
        // 開催日・企業名は「今の」案件から読む（削除された案件は引けない＝案件名だけ出す）。
        $ids = collect($histories->items())->pluck('project_id')
            ->merge($projectOptions->pluck('project_id'))
            ->push($projectId)
            ->filter()->unique()->values();
        $projectInfo = Project::query()->whereIn('id', $ids)
            ->get(['id', 'project_name', 'client', 'start_date'])
            ->mapWithKeys(fn (Project $p) => [$p->id => self::infoLabel($p)])
            ->all();

        // 表示中の案件名（?project= で1件に絞ったときの見出し用）。
        $projectLabel = $projectId !== ''
            ? (optional(Project::find($projectId))->project_name ?: $projectId)
            : null;

        return view('project_history', [
            'histories'      => $histories,
            'projectId'      => $projectId,
            'projectLabel'   => $projectLabel,
            'personId'       => $personId,
            'period'         => $period,
            'periods'        => self::PERIODS,
            'peopleOptions'  => $peopleOptions,
            'projectOptions' => $projectOptions,
            'projectInfo'    => $projectInfo,
            'needsSetup'     => false,
            'kind'           => $kind,
            'kindCounts'     => $kindCounts,
        ]);
    }

    /** 「10月26日(月)・株式会社〇〇」。開催日も企業名も無ければ空文字。 */
    private static function infoLabel(Project $project): string
    {
        $date = $project->start_date ? LineGroupText::dateLabel($project) : '日付未定';
        $client = trim((string) $project->client);

        return $client === '' ? $date : $date.'・'.\App\Support\ClientName::withSama($client);
    }
}
