<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Project;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * エントリー（応募）の締切の当日の朝に、まだ人が足りない追加案件を D に知らせる
 * （2026-12-22 小沼さん・マイページの通知設定「エントリー（応募）の締切が近いとき」＝「締切の当日の朝」）。
 *
 * ・ECSにある締切は、追加案件の「公開日＋3日」だけ（正本＝StaffExtra::deadline）。
 * ・毎朝9時（routes/console.php の entry-deadline-notice）。同じ日に2回動いても送るのは1回（settings に日付を覚える）。
 * ・対象＝今日が締切・スタッフに公開中で募集中・キャンセル／下書き／完了／アサイン不要でない・開催日が今日以降・
 *   まだ人が足りない（確定のアサイン＋派遣 < 運営人数。人数が空ならスタッフ画面と同じ既定の人数）。
 * ・宛先＝その案件の D のうち、スイッチをオンにした人だけ（To）。1通にまとめ、案件ごとに D の名前を書く。
 */
final class EntryDeadlineNotice
{
    public const SENT_KEY = 'my_notify_deadline_sent_on';

    /** @return int 知らせに載せた案件の数（送らなかった日は0） */
    public static function run(?Carbon $now = null): int
    {
        $today = ($now ?? Carbon::now('Asia/Tokyo'))->copy()->startOfDay();
        $todayStr = $today->toDateString();
        if ((string) Setting::get(self::SENT_KEY, '') === $todayStr) {
            return 0;   // 今日はもう送った
        }
        Setting::put(self::SENT_KEY, $todayStr);

        $people = [];   // 宛先（D）
        $blocks = [];
        foreach (self::dueProjects($today) as [$project, $filled, $need]) {
            $ds = MyNotify::directorsOf($project)->filter(fn ($d) => MyNotify::isOn($d, MyNotify::DEADLINE)
                && trim((string) $d->chatwork_id) !== '');
            if ($ds->isEmpty()) {
                continue;
            }
            foreach ($ds as $d) {
                $people[(string) $d->id] = $d;
            }
            $lines = MyNotify::projectLines($project);
            array_splice($lines, 2, 0, ['人数：'.$filled.'／'.$need.'名（あと'.($need - $filled).'名）', 'D：'.$ds->pluck('name')->implode('・')]);
            $blocks[] = implode("\n", $lines);
        }
        if ($blocks === []) {
            return 0;
        }

        $body = '[info][title]⏰ 今日がエントリー締切の追加案件（まだ人が足りません）[/title]'
            .implode("\n\n", $blocks).'[/info]';
        MyNotify::post(MyNotify::toLines($people, MyNotify::DEADLINE), $body);

        return count($blocks);
    }

    /**
     * 今日が締切で、まだ人が足りない追加案件。
     *
     * @return list<array{0: Project, 1: int, 2: int}> [案件, 埋まった人数, 運営人数]
     */
    public static function dueProjects(Carbon $today): array
    {
        $projects = Project::where('is_recruiting', true)->where('staff_published', true)
            ->notCancelled()->needsAssign()
            ->whereNotIn('status', ['完了', '下書き'])
            ->whereDate('start_date', '>=', $today->toDateString())
            ->orderBy('start_date')->get()
            ->filter(function (Project $p) use ($today) {
                $d = StaffExtra::deadline($p);

                return $d && $d->toDateString() === $today->toDateString();
            })->values();
        if ($projects->isEmpty()) {
            return [];
        }

        $filled = self::filledCounts($projects);
        $out = [];
        foreach ($projects as $p) {
            $need = ((int) ($p->required_count ?? 0)) > 0 ? (int) $p->required_count : RecruitStatus::DEFAULT_NEED;
            $n = $filled[(string) $p->id] ?? 0;
            if ($n < $need) {
                $out[] = [$p, $n, $need];
            }
        }

        return $out;
    }

    /** 埋まった人数＝確定のアサイン（お試しスタッフ除く）＋派遣（スタッフ画面の募集と同じ数え方）。 */
    private static function filledCounts(Collection $projects): array
    {
        $ids = $projects->pluck('id')->map(fn ($v) => (string) $v)->all();
        $filled = Assignment::real()->whereIn('project_id', $ids)->where('status', '確定')
            ->get(['project_id', 'staff_id'])->groupBy('project_id')
            ->map(fn ($rows) => $rows->pluck('staff_id')->unique()->count())->all();
        foreach (DispatchRows::liveCountsFor($ids) as $pid => $n) {
            $filled[$pid] = ($filled[$pid] ?? 0) + $n;
        }

        return $filled;
    }
}
