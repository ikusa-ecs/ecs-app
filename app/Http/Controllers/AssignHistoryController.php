<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\Person;
use App\Models\Project;
use App\Support\AssignmentRole;
use App\Support\ProjectContentName;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * クライアント別アサイン履歴（/assign-history）。
 *
 * ねらい：リピート（常連）のお客様に「前回と同じ顔ぶれ」を送る配慮を助ける。
 * クライアント（projects.client）ごとに、
 *   - そのお客様の案件によく入っている「常連スタッフ」（入った案件数の多い順）
 *   - そのお客様の過去案件（新しい順）と、その案件のアサイン済みメンバー（氏名＋役割）
 * を一覧で見せる。継続アサインをすぐ判断できるようにする土台。
 *
 * データ元：案件＝projects／アサイン＝assignments（キャンセルは集計から除外）。
 * v1は「見るだけ」。この画面から直接のアサイン変更はしない。
 */
class AssignHistoryController extends Controller
{
    /** 曜日（日本語）。0=日 〜 6=土。 */
    private const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

    /** クライアント名が空のときにまとめる見出し。 */
    private const NO_CLIENT_LABEL = '（クライアント未設定）';

    /** 1ページに出すお客様の数。 */
    private const PER_PAGE = 50;

    public function index(Request $request)
    {
        // ⚠ 先に「どのお客様に案件が何件あるか」だけを軽く数え、くわしい中身は画面に出す社の分だけ読む。
        //    全部を一度に読むと、過去のアサイン表を取り込んだ本番ではメモリが足りず500になる（2026-12-24）。
        $live = fn () => Assignment::where('status', '!=', 'キャンセル')->onLiveProject();
        $all = Project::whereIn('id', $live()->select('project_id'))->toBase()->get(['id', 'client'])
            ->groupBy(fn ($p) => trim((string) $p->client))
            ->map(fn ($rows) => $rows->pluck('id')->all());

        // クライアント名の一覧（絞り込みプルダウン用）。空クライアントがあれば末尾に置く。
        $clientNames = $all->keys()
            ->map(fn ($c) => (string) $c)
            ->sortBy(fn ($c) => $c === '' ? "\u{ffff}" : $c, SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map(fn ($c) => [
                'value' => $c === '' ? self::NO_CLIENT_LABEL : $c,
                'label' => $c === '' ? self::NO_CLIENT_LABEL : $c,
            ]);

        // ?client=名前 が来たら、そのクライアントだけに絞る。
        // 「（クライアント未設定）」が来たら空クライアントだけ。
        $filter = trim((string) $request->query('client', ''));
        if ($filter !== '') {
            $key = ($filter === self::NO_CLIENT_LABEL) ? '' : $filter;
            $all = $all->filter(fn ($ids, $client) => (string) $client === $key);
        }

        // 案件数の多いクライアントを上に。空クライアントは末尾へ。1ページに出すのは PER_PAGE 社まで。
        $total = $all->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($lastPage, max(1, (int) $request->query('page', 1)));
        //（同じ件数なら会社名順＝ページをまたいで抜けたり重なったりしないように）
        $byClient = $all->sortKeys(SORT_STRING)
            ->sortBy(fn ($ids, $client) => (string) $client === '' ? PHP_INT_MAX : -count($ids))
            ->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE, true);

        $projectIds = $byClient->flatten()->all();
        $projects = Project::whereIn('id', $projectIds)
            ->get(['id', 'project_name', 'client', 'start_date', 'content_ids', 'content_names'])->keyBy('id');
        $assignments = $live()->whereIn('project_id', $projectIds)->get(['project_id', 'staff_id', 'role', 'status']);

        // スタッフ名は people から id=>name で一括取得してマップする。
        $people = Person::whereIn('id', $assignments->pluck('staff_id')->unique()->filter()->all())
            ->get(['id', 'name'])
            ->pluck('name', 'id');

        // コンテンツID → 名前（案件見出し用）。
        $contentNames = Content::pluck('content_name', 'id');

        // 役割コードの並び順（AssignmentRole の定義順）。未知は末尾。
        $roleOrder = array_flip(array_keys(AssignmentRole::LABELS));

        // 案件ごとに「メンバー行」を組み立てる（氏名＋役割ラベル）。
        $membersByProject = $assignments->groupBy('project_id');

        // 表示用のクライアント別データを作る。
        $clients = $byClient
            ->map(function ($ids, $client) use (
                $projects, $membersByProject, $people, $contentNames, $roleOrder
            ) {
                // このクライアントの案件（重複IDを除く）。
                $ids = collect($ids)->unique()->values();

                // 常連スタッフ：このクライアントの「何案件」に入ったか（案件単位で数える）。
                $countByStaff = [];
                foreach ($ids as $pid) {
                    $seen = [];
                    foreach ($membersByProject->get($pid, collect()) as $a) {
                        $sid = $a->staff_id;
                        if ($sid === null || $sid === '' || isset($seen[$sid])) {
                            continue;
                        }
                        $seen[$sid] = true;
                        $countByStaff[$sid] = ($countByStaff[$sid] ?? 0) + 1;
                    }
                }
                arsort($countByStaff);
                $regulars = [];
                foreach ($countByStaff as $sid => $cnt) {
                    $regulars[] = [
                        'name'  => $people[$sid] ?? $sid,
                        'count' => $cnt,
                    ];
                }

                // 案件一覧（start_date の新しい順）。
                $projectRows = $ids
                    ->map(fn ($pid) => $projects->get($pid))
                    ->filter()
                    ->sortByDesc(fn (Project $p) => $p->start_date ? $p->start_date->timestamp : 0)
                    ->values()
                    ->map(function (Project $p) use ($membersByProject, $people, $contentNames, $roleOrder) {
                        // 見出しコンテンツ名。複数選んであれば「A・B」と全部つなぐ。
                        // ⚠ ここに判定を書かない。正本＝App\Support\ProjectContentName。
                        $title = ProjectContentName::of($p, $contentNames, $p->project_name ?: $p->id);

                        // アサイン済みメンバー（氏名＋役割ラベル）。役割順で並べる。
                        $members = $membersByProject->get($p->id, collect())
                            ->map(fn ($a) => [
                                'name'      => $people[$a->staff_id] ?? $a->staff_id,
                                'role'      => $a->role ?: '',
                                'roleLabel' => AssignmentRole::label($a->role),
                            ])
                            ->sortBy(fn ($m) => $roleOrder[$m['role']] ?? 99)
                            ->values()
                            ->all();

                        return [
                            'title'   => $title,
                            'date'    => $this->fmtDate($p->start_date),
                            'members' => $members,
                        ];
                    })
                    ->all();

                return [
                    'label'    => (string) $client === '' ? self::NO_CLIENT_LABEL : (string) $client,
                    'regulars' => $regulars,
                    'projects' => $projectRows,
                ];
            })
            ->values();

        return view('assign_history', [
            'clients'      => $clients,
            'clientNames'  => $clientNames,
            'selectedClient' => $filter,
            'total'        => $total,
            'page'         => $page,
            'lastPage'     => $lastPage,
            'firstNo'      => ($page - 1) * self::PER_PAGE + 1,
        ]);
    }

    /**
     * クライアント履歴の照会（AJAX用・GET /clients/lookup?client=名前）。
     *
     * 案件登録フォームなどから呼び、そのお客様が「リピート（常連）」かどうかと、
     * 過去案件（start_date の新しい順・最大5件）の日付・担当ディレクターを JSON で返す。
     * 判定は projects.client の完全一致（前後の空白は落とす）。1件でもあれば常連。
     * 新規登録中の案件はまだ保存されていない前提なので、既存に同名クライアントがあれば常連とみなす。
     *
     * @return \Illuminate\Http\JsonResponse
     *   {"isRepeat": bool, "count": 過去案件数, "entries":[{"date","director","project_name"}]}
     */
    public function lookup(Request $request)
    {
        // 保存と同じ形（様なし）にそろえて比べる（2026-12-10）。「〇〇様」と打っても前回が出るように。
        $client = \App\Support\ClientName::normalize((string) $request->query('client', '')) ?? '';

        if ($client === '') {
            return response()->json(['isRepeat' => false, 'count' => 0, 'entries' => []]);
        }

        // このお客様の案件を、担当ディレクター（people）付きで新しい順に一括取得（N+1回避）。
        $projects = Project::with('director:id,name')
            ->whereNotNull('client')
            ->where('client', $client)
            ->orderByDesc('start_date')
            ->get();

        $count = $projects->count();

        // 表示用に最大5件だけ、日付・担当D・案件名を取り出す。
        $entries = $projects->take(5)
            ->map(fn (Project $p) => [
                'date'         => $p->start_date
                    ? $p->start_date->format('Y') . '/' . (int) $p->start_date->format('n') . '/' . (int) $p->start_date->format('j')
                    : '',
                'director'     => $p->director->name ?? '未定',
                'project_name' => $p->project_name ?? '',
            ])
            ->values()
            ->all();

        return response()->json([
            'isRepeat' => $count > 0,
            'count'    => $count,
            'entries'  => $entries,
        ]);
    }

    /** 開催日を「2026/7/10（金）」の形にする。null は空。 */
    private function fmtDate(?Carbon $d): string
    {
        if (! $d) {
            return '';
        }

        return $d->format('Y') . '/' . (int) $d->format('n') . '/' . (int) $d->format('j')
            . '（' . self::WEEKDAYS[(int) $d->format('w')] . '）';
    }
}
