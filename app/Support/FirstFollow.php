<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 新人スタッフの初回フォロー所感（設計書 F-014・2026-12-22 小沼さん「所感の入力から作る」）。
 *
 * 設計書 F-014：新人スタッフが初めてイベントに入るとき、イベプラが当日に「所感」を入力し、
 *   入力内容と「入力された事実」をイベプラとアサイン担当が分かるように共有する。
 * Claudeの読み方（小さく作る）：
 *   ・新人スタッフ＝スタッフ（people.role='staff'）で、**この案件が初めての「確定」アサイン**の人
 *     （これより前の日に、キャンセルでない案件の確定アサインが1つも無い）。お試しスタッフは除く。
 *   ・書く人＝その案件に入っている社員（アサインされている・または D）。マイページに出る。
 *   ・出す期間＝開催日が今日から14日前まで（当日に書く前提・書き忘れを少しあとからでも書けるように）。
 *   ・共有＝ECS連絡の部屋へ。マイページの「新人の初回フォロー所感が共有されたとき」をオンにした人みんなに To。
 */
final class FirstFollow
{
    public const DAYS_BACK = 14;

    public static function ready(): bool
    {
        return Schema::hasTable('first_follow_notes');
    }

    /**
     * 自分が書ける行。
     *
     * @return list<array{project: Project, staff: Person, note: ?object}>
     */
    public static function rowsFor(?Person $me, ?Carbon $today = null): array
    {
        if (! $me || ! self::ready()) {
            return [];
        }
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $from = $today->copy()->subDays(self::DAYS_BACK)->toDateString();
        $to = $today->toDateString();

        $mine = Assignment::where('staff_id', (string) $me->id)->where('status', '!=', 'キャンセル')
            ->pluck('project_id')->map(fn ($v) => (string) $v)->all();
        $projects = Project::notCancelled()
            ->where(fn ($q) => $q->whereIn('id', $mine)->orWhere('director_id', (string) $me->id))
            ->whereDate('start_date', '>=', $from)->whereDate('start_date', '<=', $to)
            ->orderBy('start_date')->get();
        if ($projects->isEmpty()) {
            return [];
        }

        // この案件に確定で入っているスタッフ。
        $rows = Assignment::real()->whereIn('project_id', $projects->pluck('id'))->where('status', '確定')
            ->whereIn('staff_id', Person::staff()->select('id'))
            ->get(['project_id', 'staff_id', 'date']);
        if ($rows->isEmpty()) {
            return [];
        }

        // 一人ひとりの「いちばん早い確定アサインの日」（キャンセルになった案件は数えない）。
        $first = Assignment::real()->onLiveProject()->where('status', '確定')
            ->whereIn('staff_id', $rows->pluck('staff_id')->unique())
            ->whereNotNull('date')
            ->groupBy('staff_id')->selectRaw('staff_id, MIN(date) as d')
            ->pluck('d', 'staff_id')->map(fn ($d) => Carbon::parse($d)->toDateString());

        $byId = $projects->keyBy(fn ($p) => (string) $p->id);
        $people = Person::whereIn('id', $rows->pluck('staff_id')->unique())->get()->keyBy(fn ($p) => (string) $p->id);
        $notes = DB::table('first_follow_notes')->whereIn('project_id', $projects->pluck('id'))->get()
            ->keyBy(fn ($n) => $n->project_id.'|'.$n->staff_id);

        $out = [];
        $seen = [];
        foreach ($rows as $a) {
            $pid = (string) $a->project_id;
            $sid = (string) $a->staff_id;
            $p = $byId[$pid] ?? null;
            $s = $people[$sid] ?? null;
            if (! $p || ! $s || isset($seen[$pid.'|'.$sid])) {
                continue;
            }
            $date = $a->date ? Carbon::parse($a->date)->toDateString() : optional($p->start_date)->toDateString();
            if (! $date || ($first[$sid] ?? null) !== $date) {
                continue;   // これより前に入ったことがある＝初回ではない
            }
            $seen[$pid.'|'.$sid] = true;
            $out[] = ['project' => $p, 'staff' => $s, 'note' => $notes[$pid.'|'.$sid] ?? null];
        }

        return $out;
    }

    /**
     * 所感を保存してチャットワークに共有する。書ける行でなければ false。
     *
     * @return array{ok: bool, sent: bool}
     */
    public static function save(Person $me, string $projectId, string $staffId, string $note): array
    {
        $row = collect(self::rowsFor($me))->first(fn ($r) => (string) $r['project']->id === $projectId
            && (string) $r['staff']->id === $staffId);
        if (! $row) {
            return ['ok' => false, 'sent' => false];
        }
        $rewrite = $row['note'] !== null;
        DB::table('first_follow_notes')->updateOrInsert(
            ['project_id' => $projectId, 'staff_id' => $staffId],
            ['note' => $note, 'written_by' => (string) $me->id, 'shared_at' => now(), 'updated_at' => now()]
                + ($rewrite ? [] : ['created_at' => now()])
        );

        $sent = false;
        try {
            $sent = MyNotify::post(
                MyNotify::toLines(MyNotify::subscribers(MyNotify::FOLLOW), MyNotify::FOLLOW),
                self::body($row['project'], $row['staff'], (string) $me->name, $note, $rewrite)
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return ['ok' => true, 'sent' => $sent];
    }

    public static function body(Project $project, Person $staff, string $writer, string $note, bool $rewrite = false): string
    {
        $lines = MyNotify::projectLines($project);
        $url = array_pop($lines);
        array_unshift($lines, '新人スタッフ：'.$staff->name.'さん（初めての案件）');
        $lines[] = '書いた人：'.$writer;
        $lines[] = '所感：';
        $lines[] = trim($note);
        $lines[] = $url;

        return '[info][title]🌱 新人スタッフの初回フォロー所感'.($rewrite ? '（書き直し）' : '').'[/title]'
            .implode("\n", $lines).'[/info]';
    }
}
