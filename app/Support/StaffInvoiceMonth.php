<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\StaffAllowance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 「その月の、スタッフごとのアサイン明細＋手当の記録」を集める（正本・2026-12-09 小沼さん）。
 * 使う画面＝請求書チェック（社員・/staff-invoice-check）／スタッフの請求書（本人・/staff/invoice）。
 * ⚠ 社員側とスタッフ側で集め方を別々に書かない（片方だけ直して金額が食い違う事故を防ぐ）。
 *   明細の正本＝PersonMonthCases、金額の正本＝StaffInvoiceDraft。ここはその2つに渡す材料をそろえるだけ。
 */
final class StaffInvoiceMonth
{
    /**
     * @param  list<string>  $staffIds
     * @return array{byStaff: Collection, allowByStaff: Collection, allowRows: list<array<string, mixed>>, allowanceProjectIds: list<string>,
     *               people: Collection, projects: Collection, contentNames: Collection}
     */
    public static function build(array $staffIds, Carbon $month): array
    {
        $from = $month->copy()->startOfMonth()->startOfDay();
        $to = $month->copy()->endOfMonth()->startOfDay();

        // 前日設営・リハの手当を、アサインから手当の記録へ自動で入れておく（何度開いても同じ・消した行は入れ直さない）。
        StaffAllowances::syncAuto($from, $to, $staffIds);

        // 手当の記録（運転・スライド・事前レクチャー・前日設営・リハ・その他・2026-10-13）。この月の日付のもの。消した行は出さない。
        $allowances = StaffAllowance::whereIn('staff_id', $staffIds)->whereNull('dismissed_at')
            ->whereDate('date', '>=', $from->format('Y-m-d'))
            ->whereDate('date', '<=', $to->format('Y-m-d'))
            ->orderBy('date')->orderBy('id')->get();

        // 1人ぶんの明細の正本＝PersonMonthCases（社員別アサイン一覧と同じもの）。
        $built = PersonMonthCases::build($staffIds, $from, $allowances->pluck('project_id')->filter()->all());
        $byStaff = collect($built['byPerson']);
        $projects = $built['projects'];
        $contentNames = $built['contentNames'];
        $people = Person::whereIn('id', $byStaff->keys()->merge($allowances->pluck('staff_id'))->unique())
            ->get(['id', 'name', 'name_kana', 'office', 'nearest_station', 'daily_rate_real', 'daily_rate_online'])->keyBy('id');

        $projectNames = $projects->map(fn ($p) => ProjectContentName::of($p, $contentNames, (string) $p->project_name))->all();
        $staffNames = $people->map(fn ($p) => (string) $p->name)->all();
        $projectClients = $projects->map(fn ($p) => trim((string) ($p->client ?? '')))->all();
        $allowRows = $allowances->map(fn ($a) => StaffAllowances::row($a, $projectNames, $staffNames, $projectClients))->values()->all();

        return [
            'byStaff' => $byStaff,
            'allowByStaff' => collect($allowRows)->groupBy('staffId'),
            'allowRows' => $allowRows,
            'people' => $people,
            'projects' => $projects,
            'contentNames' => $contentNames,
        ];
    }

    /** 人ごとの日給（空＝標準）。StaffInvoiceDraft::build の $rates に渡す形。 */
    public static function rates(Person $p): array
    {
        return ['リアル' => $p->daily_rate_real, 'オンライン' => $p->daily_rate_online];
    }

    /** 請求書の品目・合計（正本＝StaffInvoiceDraft）。社員側もスタッフ側もここを通す。 */
    public static function draft(Person $p, array $cases, array $allowances): array
    {
        return StaffInvoiceDraft::build($cases, (string) ($p->nearest_station ?? ''), $allowances, self::rates($p));
    }

    /**
     * スタッフ本人の1か月ぶん（スタッフの請求書画面・PDF・提出で同じものを使う・2026-12-09 小沼さん）。
     * スタッフに見せるのは「確定」のアサインだけ（仮＝まだ調整中は見せない）。中止になった案件も出さない
     * （キャンセル料があれば社員が手当の記録に入れる＝品目に出る）。
     *
     * @return array{person: Person, cases: list<array<string, mixed>>, all: list<array<string, mixed>>, allow: list<array<string, mixed>>, draft: array}
     */
    public static function own(Person $me, Carbon $month, bool $withAbsences = true): array
    {
        $mb = self::build([$me->id], $month);
        $all = $mb['byStaff']->get($me->id, []);
        $allow = $mb['allowByStaff']->get($me->id, collect())->values()->all();
        $person = $mb['people']->get($me->id) ?? $me;
        $mine = array_values(array_filter($all, fn ($c) => $c['status'] === '確定' && empty($c['cancelled'])));

        // 本人が「欠席した」を付けた仕事（2026-12-09 小沼さん）＝報酬・その仕事の手当から外す。
        //   $withAbsences=false は「ECSの今の計算」（請求書チェックの差）＝欠席を見ない（社員がアサインを外すまで差に出る）。
        $absent = [];
        if ($withAbsences) {
            $marks = self::absences($me->id, $month);
            foreach ($mine as $i => $c) {
                $k = self::caseKey($c);
                if (isset($marks[$k])) {
                    $absent[] = $c + ['absentReason' => $marks[$k]];
                    unset($mine[$i]);
                }
            }
            $mine = array_values($mine);
            if ($absent) {
                // その仕事の手当を外す。案件の決まっていない手当は、その日にほかの仕事が残っていなければ外す。
                $gone = array_flip(array_map(fn ($c) => self::caseKey($c), $absent));
                $workDays = array_flip(array_column($mine, 'ymd'));
                $allow = array_values(array_filter($allow, fn ($a) => $a['projectId'] !== ''
                    ? ! isset($gone[$a['date'].'|'.$a['projectId']])
                    : (isset($workDays[$a['date']]) || ! in_array($a['date'], array_column($absent, 'ymd'), true))));
            }
        }

        // 本人が「遅刻した」を付けた仕事（2026-12-09 小沼さん）＝報酬から減額（ルール＝lateDeduction）。
        //   社員が手当の記録に「遅刻の減額」を同じ日に入れていれば、そちらを使う（二重に引かない）。
        $late = [];
        if ($withAbsences) {
            $lateMarks = self::lates($me->id, $month);
            $manualLate = array_flip(array_column(array_filter($allow, fn ($a) => $a['kind'] === StaffAllowances::LATE), 'date'));
            foreach ($mine as $c) {
                $k = self::caseKey($c);
                if (! isset($lateMarks[$k])) {
                    continue;
                }
                $calc = self::lateDeduction($c, $mb['projects']->get($c['projectId']), $person, $lateMarks[$k]['minutes'], $lateMarks[$k]['notified']);
                $calc['byStaff'] = isset($manualLate[$c['ymd']]);
                $late[] = $c + ['late' => $calc];
                if ($calc['amount'] > 0 && ! $calc['byStaff']) {
                    $allow[] = ['kind' => StaffAllowances::LATE, 'date' => $c['ymd'], 'md' => Carbon::parse($c['ymd'])->format('n/j'),
                        'count' => 1, 'unit' => $calc['amount'], 'amount' => $calc['amount'], 'project' => (string) $c['name'], 'projectId' => (string) $c['projectId'],
                        'note' => '', 'staffId' => $me->id, 'id' => null, 'auto' => true];
                }
            }
        }

        return ['person' => $person, 'cases' => $mine, 'absent' => $absent, 'late' => $late, 'all' => $all, 'allow' => $allow, 'draft' => self::draft($person, $mine, $allow)];
    }

    /**
     * 遅刻の減額（正本・2026-12-09 小沼さん。ルール＝Notion「【全国】イベントスタッフ報酬・手当・キャンセル料（26年5月～）」）。
     *   減額＝日当（その人の1案件の日給）÷ 予定労働時間（集合〜解散）× 遅刻した時間（30分切り上げ）。1円未満は切り捨て。日当より多くは引かない。
     *   集合の10分より前に連絡があり、かつ10分以内の遅刻は対象外。
     *   集合・解散の時刻が無いときは計算しない（amount=0・hours=null＝担当が手当の記録に入れる）。
     *
     * @return array{minutes:int, notified:bool, exempt:bool, hours:?float, billMinutes:int, perHour:int, base:int, amount:int}
     */
    public static function lateDeduction(array $c, ?Project $p, Person $person, int $minutes, bool $notified): array
    {
        $kind = ProjectFormats::countCode((string) $c['format']) === 'online' ? 'オンライン' : 'リアル';
        $rate = (int) (self::rates($person)[$kind] ?? 0);
        $base = $rate > 0 ? $rate : StaffInvoiceDraft::BASE[$kind];
        $hours = $p ? StaffAllowances::stayHours($p) : null;
        $exempt = $notified && $minutes <= 10;
        $bill = (int) (ceil($minutes / 30) * 30);
        $amount = ($exempt || ! $hours) ? 0 : min($base, (int) floor($base * ($bill / 60) / $hours));

        return ['minutes' => $minutes, 'notified' => $notified, 'exempt' => $exempt, 'hours' => $hours, 'billMinutes' => $bill,
            'perHour' => $hours ? (int) floor($base / $hours) : 0, 'base' => $base, 'amount' => $amount];
    }

    /** 本人が付けた遅刻 [日付｜案件ID => ['minutes'=>分, 'notified'=>集合10分前より前に連絡したか]]。 */
    public static function lates(string $staffId, Carbon $month): array
    {
        $rows = \App\Models\StaffInvoice::where('staff_id', $staffId)->where('ym', $month->format('Y-m'))->value('lates');
        $rows = is_string($rows) ? (json_decode($rows, true) ?: []) : (array) ($rows ?? []);
        $out = [];
        foreach ($rows as $r) {
            if (is_array($r) && isset($r['key'])) {
                $out[(string) $r['key']] = ['minutes' => (int) ($r['minutes'] ?? 0), 'notified' => (bool) ($r['notified'] ?? false)];
            }
        }

        return $out;
    }

    /** 1つの仕事の印（日付｜案件ID）。欠席の記録に使う。 */
    public static function caseKey(array $c): string
    {
        return $c['ymd'].'|'.$c['projectId'];
    }

    /** 本人が付けた欠席 [日付｜案件ID => 理由]。 */
    public static function absences(string $staffId, Carbon $month): array
    {
        $rows = \App\Models\StaffInvoice::where('staff_id', $staffId)->where('ym', $month->format('Y-m'))->value('absences');
        $rows = is_string($rows) ? (json_decode($rows, true) ?: []) : (array) ($rows ?? []);
        $out = [];
        foreach ($rows as $r) {
            if (is_array($r) && isset($r['key'])) {
                $out[(string) $r['key']] = (string) ($r['reason'] ?? '');
            }
        }

        return $out;
    }

    /**
     * この月より前に「確定」の稼働がある人（NEW の判定・2026-12-09 小沼さん）。中止になった案件のぶんは数えない。
     * 返り値＝[staff_id => true]。請求書チェックの NEW と、格納のファイル名の【NEW】で同じものを使う。
     *
     * @param  list<string>  $staffIds
     */
    public static function workedBefore(array $staffIds, Carbon $month): array
    {
        return Assignment::whereIn('staff_id', $staffIds)
            ->where('status', '確定')
            ->whereDate('date', '<', $month->copy()->startOfMonth()->format('Y-m-d'))
            ->where(fn ($q) => $q->whereNull('project_id')
                ->orWhereNotIn('project_id', Project::where('is_cancelled', true)->select('id')))
            ->distinct()->pluck('staff_id')->flip()->map(fn () => true)->all();
    }
}
