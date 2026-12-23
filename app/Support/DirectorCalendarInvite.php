<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * D決めの「この月のDをカレンダーに招待」の正本（2026-12-01 小沼さん）。
 *
 * 【やること】その月の案件のうち、Dが決まっていて、拠点のイベントカレンダーに登録ずみ（作った／つないだ）の予定があるものに、
 *   Dのメールアドレスをゲスト（attendees）として足す。ARENAは記録されている予定すべて（終日・時刻つき・拠点のコピー）。
 *   ⚠ Googleへは events.patch・sendUpdates=none（通知メールを出さない）。
 *   ⚠ 今のゲストを読んでから足す＝手で足したゲストは消さない。
 *   ⚠ Dが替わったら「ECSが前に招待した人（invited_emails）」だけ外す。
 * 【鍵】押した人の鍵（GoogleCalendarSync::tokenFor）。予定の記録の正本＝ProjectEventCalendar／project_calendar_events。
 * 【Dの決まり】Dの正本は assignments（role=D・DirectorSync）。枠（イベプラ）・名簿に無いID・D未定は飛ばす。
 */
final class DirectorCalendarInvite
{
    /** 招待する役割。⚠ SDも入れるときはここに 'SD' を足すだけ（今回はDだけ・2026-12-01 小沼さん）。 */
    public const ROLES = ['D'];

    /**
     * 案件を頭から $limit 件見て招待する。
     *
     * @param  iterable<Project>  $projects
     * @return array{invited:list<string>, already:list<string>, unregistered:list<string>, noEmail:list<string>, noD:list<string>, failed:list<string>, checked:int}
     */
    public static function run(Person $me, iterable $projects, int $limit): array
    {
        $token = GoogleCalendarSync::tokenFor($me);
        $out = ['invited' => [], 'already' => [], 'unregistered' => [], 'manual' => [], 'noEmail' => [], 'noD' => [], 'failed' => [], 'checked' => 0];

        foreach ($projects as $p) {
            if ($out['checked'] >= $limit) {
                break;
            }
            $out['checked']++;
            $name = ($p->start_date ? $p->start_date->format('n/j').' ' : '').ProjectContentName::of($p)
                .(trim((string) $p->client) !== '' ? '（'.\App\Support\ClientName::withSama((string) $p->client).'）' : '');
            try {
                $res = self::one($token, $p);
                $key = $res[0];
                $out[$key][] = $key === 'noEmail' ? $res[1] : $name;
            } catch (\Throwable $e) {
                // 1件で失敗しても、ほかの案件は続ける。
                report($e);
                $out['failed'][] = $name;
            }
        }
        $out['noEmail'] = array_values(array_unique($out['noEmail']));

        return $out;
    }

    /**
     * Dが決まった・替わったあとの自動の招待（CalendarFollow から・2026-12-23 小沼さん）。
     * 足すのは「確定」のDだけ。仮のDは、招待ずみならそのまま（外すのはDでなくなった人だけ）。
     */
    public static function follow(Person $me, Project $p): void
    {
        if ($p->is_cancelled || $p->no_assign || ($p->start_date && $p->start_date->format('Y-m-d') < Carbon::today()->format('Y-m-d'))) {
            return;
        }
        $sure = Assignment::where('project_id', $p->id)->whereIn('role', self::ROLES)->where('status', '確定')->exists();
        $before = ProjectCalendarEvent::where('project_id', $p->id)->get()->contains(fn ($r) => ! empty($r->invited_emails));
        if ($sure || $before) {   // 招待する人も外す人もいなければ、Googleに聞かない
            self::one(GoogleCalendarSync::tokenFor($me), $p, true);
        }
    }

    /**
     * 案件1件。返す値＝[結果の種類, 名前（メールが無い人のとき）]。
     *
     * @param  bool  $auto  true＝自動（確定のDだけ足す・Dがいなくなったら前の招待を外す）
     */
    private static function one(string $token, Project $p, bool $auto = false): array
    {
        $staffIds = Assignment::where('project_id', $p->id)->whereIn('role', self::ROLES)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'キャンセル'))
            ->pluck('status', 'staff_id')->all();
        $sure = array_keys(array_filter($staffIds, fn ($s) => $s === '確定'));
        $staffIds = array_keys($staffIds);
        $people = Person::whereIn('id', $staffIds)->get()   // ⚠ 名簿に無いID（イベプラの枠など）はここで落ちる
            ->reject(fn (Person $d) => TrialStaff::isTrial($d))->values();   // 🧪お試しスタッフは招待しない（2026-12-17）
        if ($people->isEmpty() && ! $auto) {
            return ['noD', ''];
        }
        $wanted = [];   // 招待する人
        $active = [];   // いまDの人（外さない）
        foreach ($people as $d) {
            $mail = mb_strtolower(trim((string) $d->email));
            if ($mail === '' || ! str_contains($mail, '@')) {
                return ['noEmail', (string) $d->name];
            }
            $active[] = $mail;
            if (! $auto || in_array($d->id, $sure)) {
                $wanted[] = $mail;
            }
        }
        $wanted = array_values(array_unique($wanted));

        $records = ProjectCalendarEvent::where('project_id', $p->id)->get();
        if ($records->isEmpty()) {
            return ['unregistered', ''];
        }
        // 人が「登録済み」の印を付けただけの案件＝予定IDが無いので招待できない（2026-12-01 小沼さん）。
        if ($records->contains('kind', ProjectEventCalendar::KIND_MANUAL)) {
            return ['manual', ''];
        }

        $changed = false;
        foreach ($records as $row) {
            // 「手でつないだ」の目印の行など、予定IDの無い行は飛ばす（2026-12-01）。
            if ((string) $row->google_event_id === '' || (string) $row->calendar_id === '') {
                continue;
            }
            $url = ProjectEventCalendar::eventsUrl($row->calendar_id).'/'.rawurlencode($row->google_event_id);
            $prev = array_map('mb_strtolower', (array) ($row->invited_emails ?? []));
            $got = Http::withToken($token)->get($url);
            if (! $got->successful()) {
                return ['failed', ''];
            }
            $now = (array) ($got->json('attendees') ?? []);
            $have = array_map(fn ($a) => mb_strtolower((string) ($a['email'] ?? '')), $now);
            $remove = array_diff($prev, $active);   // ECSが前に招待して、もうDではない人だけ
            $add = array_diff($wanted, $have);
            if ($add || array_intersect($remove, $have)) {
                $keep = array_values(array_filter($now, fn ($a) => ! in_array(mb_strtolower((string) ($a['email'] ?? '')), $remove, true)));
                foreach ($add as $mail) {
                    $keep[] = ['email' => $mail];
                }
                $res = Http::withToken($token)->patch($url.'?sendUpdates=none', ['attendees' => $keep]);
                if (! $res->successful()) {
                    return ['failed', ''];
                }
                $changed = true;
            }
            $next = array_values(array_unique(array_merge($wanted, array_intersect($prev, $active))));
            if ($prev !== $next) {
                $row->update(['invited_emails' => $next]);
            }
        }

        return [$changed ? 'invited' : 'already', ''];
    }

    /** D決めと同じ案件（拠点の絞り・巻き取り・キャンセル・アサイン不要・完了/下書きを外す）の、その月の分。並びは固定。 */
    public static function projectsOf(string $ym, ?string $office)
    {
        $start = Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfMonth();

        return OfficeScope::hideTakenOver(OfficeScope::applyToProjects(Project::query(), $office), $office)
            ->notCancelled()->needsAssign()
            ->whereBetween('start_date', [$start->format('Y-m-d'), $start->copy()->endOfMonth()->format('Y-m-d').' 23:59:59'])   // ⚠ 時刻つきで入っていても月末を落とさない
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['完了', '下書き']))
            ->orderBy('start_date')->orderBy('id')
            ->get();
    }
}
