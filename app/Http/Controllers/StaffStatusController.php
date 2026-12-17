<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\ShiftPreference;
use App\Support\ExperienceCount;
use Illuminate\Support\Carbon;

/**
 * 稼働状況（スタッフごとの稼働指標）を DB から計算する部品。
 *
 * ⚠ **これ自体の画面はもう無い**（2026-08-27 に削除）。稼働状況はスタッフ画面（/staff）の
 *   タブに統合済みで、`/staff-status` は /staff へ転送するだけ。
 *   使っているのは PersonController（稼働状況タブ）と AssignDashboardController。
 *   ⚠ クラスごと消さないこと＝下の buildStatus() は生きている。
 *
 * 指標の出どころ（今日決めた定義）：
 *  ・稼働率 ＝ 今月アサイン日数 ÷ 希望日数（希望充足率と同一。1指標に統合）。希望0件は「—」。
 *  ・cap=20 は稼働率の分母ではなく「月上限」（働きすぎ防止の目安。表示と警告に使う）。
 *  ・今月アサイン数＝対象月の本番アサイン数（projects.date_type='本番'）。
 *  ・最大連勤＝全アサイン日のうち連続日数の最長。
 *  ・ご無沙汰＝基準日以前で最後にアサインされてからの経過日数（無ければ「—」）。
 *  ・選ばれた率＝応募(applications)のうち実アサインされた割合。
 *  ・通算＝アサインから数え直した数（ExperienceCount・2026-11-02 から。以前は people.experience_count）。区分（新人/中堅/ベテラン）は通算から画面側で判定。
 *  ・活性度＝対象月の希望日数 ÷ 対象月の本番開催日数（50%↑=アクティブ/30%↑=準/未満=非）。
 *
 * 対象月は「今日の当月」（例：7月に開けば2026-07。運用ではアサインMTGの対象月）。
 */
class StaffStatusController extends Controller
{
    /**
     * 稼働指標の一覧を組み立てて返す（スタッフ画面の「稼働状況」タブでも再利用する）。
     * 画面（view）に依存しないので、他のコントローラからも呼べる。
     */
    public function buildStatus(?array $experience = null)
    {
        $today = Carbon::today();
        $todayStr = $today->toDateString();
        // 対象月＝今日の当月（当月の1日〜末日）。period は '2026-07' の形の月キー。
        $period = $today->format('Y-m');
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();
        $monthStartStr = $monthStart->toDateString();
        $monthEndStr = $monthEnd->toDateString();

        // 案件ID → date_type（本番/予備日/リハ等）。回数は本番のみ数えるため。
        $projectType = Project::pluck('date_type', 'id');

        // 対象月の本番開催日数（活性度の分母）
        $eventDays = Project::where('date_type', '本番')->notCancelled()
            ->whereBetween('start_date', [$monthStart, $monthEnd])
            ->get()
            ->map(fn (Project $p) => optional($p->start_date)->format('Y-m-d'))
            ->filter()->unique()->count();

        // キャンセルされたアサインは数えない（/assign・マイページ・スタッフ画面と同じ扱いにそろえる）。
        // キャンセルになった案件のアサインも数えない（人は記録に残す・2026-10-21 baba）。
        // ここだけ全件を数えていると、同じ人の稼働数・連勤・選ばれた率が他画面とズレるため。
        // ⚠ 全件をモデル（Assignment）で読まない＝必要な3列だけを軽い行で読む。
        //   過去のアサイン表を取り込んで件数が増え、/staff がメモリ上限（128MB）で500になった（2026-12-16）。
        //   日付は 'Y-m-d' の文字列にそろえて比べる（文字列でも日付の前後は正しく比べられる）。
        $assignsByStaff = [];
        foreach (Assignment::where('status', '!=', 'キャンセル')->onLiveProject()
            ->toBase()->select(['staff_id', 'project_id', 'date'])->cursor() as $row) {
            $assignsByStaff[(string) $row->staff_id][] = [
                'project_id' => (string) $row->project_id,
                'date' => $row->date ? substr((string) $row->date, 0, 10) : null,
            ];
        }
        $prefCount = ShiftPreference::where('period', $period)->available()
            ->toBase()->selectRaw('staff_id, count(*) as n')->groupBy('staff_id')->pluck('n', 'staff_id');
        $appsByStaff = [];
        foreach (Application::query()->toBase()->select(['staff_id', 'project_id'])->cursor() as $row) {
            $appsByStaff[(string) $row->staff_id][] = (string) $row->project_id;
        }

        // 退職した人は外す。ただし今月アサインがある人は残す（2026-10-16 baba決定・正本＝Person::inService）。
        $workingThisMonth = Assignment::where('status', '!=', 'キャンセル')->onLiveProject()
            ->whereBetween('date', [$monthStart->format('Y-m-d'), $monthEnd->format('Y-m-d').' 23:59:59'])
            ->distinct()->pluck('staff_id')->all();

        // 通算＝アサインから数え直した数（正本＝ExperienceCount・名簿の詳細「通算 ○件」と同じ）。
        // ⚠ 保存された people.experience_count（参考値・本番はほぼ空）は使わない＝全員0で新人扱いになっていた（2026-11-02）。
        // 名簿（/staff）はもう数えてあるので受け取る＝同じ重い集計を2回しない。
        // 🧪お試しスタッフ（S-TRIAL）は稼働状況に出さない＝人数・平均に入れない（2026-12-17 小沼さん）。
        $people = Person::staff()->notTrial()->inService($workingThisMonth)->get();
        $experience ??= ExperienceCount::forMany($people->pluck('id')->all());
        $status = $people
            ->sortByDesc(fn (Person $p) => (int) ($experience[$p->id]['projects'] ?? 0))
            ->map(function (Person $p) use ($todayStr, $monthStartStr, $monthEndStr, $projectType, $eventDays, $assignsByStaff, $prefCount, $appsByStaff, $experience) {
                $myAssigns = $assignsByStaff[(string) $p->id] ?? [];

                // 今月アサイン数（対象月・本番のみ）
                $month = 0;
                $dateSet = [];
                $lastPast = null;
                $assignedProjectIds = [];
                foreach ($myAssigns as $a) {
                    $d = $a['date'];
                    $assignedProjectIds[$a['project_id']] = true;
                    if (! $d) {
                        continue;
                    }
                    $dateSet[$d] = true;
                    if ($d >= $monthStartStr && $d <= $monthEndStr && $projectType->get($a['project_id']) === '本番') {
                        $month++;
                    }
                    // ご無沙汰（基準日以前で最後にアサインされた日）
                    if ($d <= $todayStr && ($lastPast === null || $d > $lastPast)) {
                        $lastPast = $d;
                    }
                }

                // 希望日数（対象月の「稼働可/希望」の日数）＝稼働率の分母
                $want = (int) ($prefCount[$p->id] ?? 0);
                $rate = $want > 0 ? (int) round($month / $want * 100) : null;

                // 最大連勤（全アサイン日で最長連続）
                $dates = array_keys($dateSet);
                sort($dates);
                $renkin = $this->maxConsecutive($dates);

                $lastDays = $lastPast ? (int) abs(Carbon::parse($todayStr)->diffInDays(Carbon::parse($lastPast))) : null;

                // 選ばれた率（応募のうち実アサインされた割合）
                $myApps = $appsByStaff[(string) $p->id] ?? [];
                $applied = count($myApps);
                $picked = count(array_filter($myApps, fn ($pid) => isset($assignedProjectIds[$pid])));

                // 活性度（対象月の希望日数 ÷ 本番開催日数）
                $ratio = $eventDays > 0 ? $want / $eventDays : 0;
                $active = $ratio >= 0.5 ? 'active' : ($ratio >= 0.3 ? 'semi' : 'inactive');

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    // 拠点で絞って見るために渡す（2026-08-25 baba要望）。
                    'office' => $p->office ?? '',
                    'active' => $active,
                    'month' => $month,
                    'cap' => 20,
                    'rate' => $rate,            // 稼働率＝月÷希望日数（希望0件は null）
                    'renkin' => $renkin,
                    'total' => (int) ($experience[$p->id]['projects'] ?? 0),
                    'zeroPref' => $want === 0,
                    'applied' => $applied,
                    'picked' => $picked,
                    'lastDays' => $lastDays,    // ご無沙汰（無ければ null）
                ];
            })->values();

        return $status;
    }

    /** 並んだ日付（Y-m-d昇順・重複なし）の中で最長の連続日数を返す。 */
    private function maxConsecutive($dates): int
    {
        $best = 0;
        $cur = 0;
        $prev = null;
        foreach ($dates as $d) {
            $c = Carbon::parse($d);
            if ($prev && (int) abs($c->diffInDays($prev)) === 1) {
                $cur++;
            } else {
                $cur = 1;
            }
            $best = max($best, $cur);
            $prev = $c;
        }
        return $best;
    }
}
