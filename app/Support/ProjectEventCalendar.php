<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use App\Models\ProjectShare;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 案件を「拠点のイベントカレンダー」に登録する正本（2026-12-01 小沼さん・FB No.33）。
 *
 * 【流れ】マイページ「営業担当の案件」／「カレンダー未登録の案件」の「📅 カレンダーに登録」
 *   → 押した人の鍵（GoogleCalendarSync・マイページで連携したもの）で、拠点の共有カレンダーに書く。
 *   ⚠ 新しい「許可」は要らない（scope calendar.events は primary 以外のカレンダーにも書ける）。
 *   ⚠ 書けるかどうかは、その人がGoogle側でそのカレンダーの編集権を持っているか次第（無ければ 403 を案内する）。
 *
 * 【何を作るか】
 *   ・ふつうの案件 … 受けた拠点（案件の登録拠点）のイベントカレンダーに終日1本（main）。
 *     ⚠ 巻き取りで運営が別拠点でも、登録先は受けた拠点（2026-12-01 小沼さん）。
 *   ・ARENAの案件 … 【新】ARENAイベントに終日1本（arena_allday）＋時刻つき1本（arena_timed）、
 *                   受けた拠点のイベントカレンダーに終日のコピー1本（office_copy）。時刻が無ければ時刻つきは作らない。
 *   題名の正本＝EventCalendarTitle。登録先の正本＝EventCalendars（設定画面）。
 *
 * 【2回目以降】同じ案件は作り直さない＝覚えている予定IDを PATCH で上書き（「↻ カレンダーも直す」）。
 *   Google側で消されていたら（404/410）作り直す。
 *
 * 【手作りの予定とのつなぎ】はじめて登録するとき、その日の登録先カレンダーに
 *   題名に同じ企業名が入った予定があれば、作る前に「この予定とつなぐ」かを本人に聞く。
 *   つないだら予定IDを覚えるだけ（中身は上書きしない）。
 *
 * 【つないだ予定を直す】（2026-12-23 小沼さん）つないだ予定も「↻ カレンダーも直す」で上書きできる。
 *   ・まだ1回も上書きしていない＝fingerprint が空（null）。案件が変わっていなくても「↻ 直す」を出す。
 *   ・はじめの1回だけ、書く前に「今の題名 → 新しい題名」を見せて確認する（register が confirm を返す）。
 *   ・題名・日時・場所はECSの中身にする（時刻つきで作ってある予定は、時刻つきのまま時間を残す）。説明欄の手書きメモは残し、下に案件ページのURLを足す（linkedBody）。
 *   ・手でつないだ案件は、つないだ枠だけ直す（選ばなかった枠は作らない）。1つの枠に2つ以上つないだ予定と、
 *     まとまり（連日）でない別の案件ともつながっている予定は直さない（中身が並ぶ・ほかの案件の予定が変わるため）。
 */
final class ProjectEventCalendar
{
    public const KIND_MAIN = 'main';

    public const KIND_ARENA_ALLDAY = 'arena_allday';

    public const KIND_ARENA_TIMED = 'arena_timed';

    public const KIND_OFFICE_COPY = 'office_copy';

    /**
     * 前泊ありの案件の、前日の終日の予定「【前泊】…」（2026-12-03 小沼さん「前泊ありのものはカレンダー必要」）。
     * 本番の予定と同じカレンダー（ふつう＝拠点／ARENA＝ARENA）に作る。車はこちらにも押さえる（GearCalendars::hold）。
     * 前泊の判定の正本＝Lodging::hasPreStay。
     */
    public const KIND_PRE_STAY = 'pre_stay';

    public const PRE_STAY_MARK = '【前泊】';

    /**
     * 人が「この案件はカレンダーに登録されている」と印を付けたもの（2026-12-01 小沼さん）。
     * 例：手で作った連日の予定（1本で何日かにまたがる）は2日目以降を探せないので、人が見て印を付ける。
     * ⚠ Googleには何もしない。calendar_id・google_event_id は空。
     */
    public const KIND_MANUAL = 'manual';

    /**
     * 人が候補から予定を選んで「手でつないだ」案件の目印（2026-12-01 小沼さん）。
     * つないだ予定そのものは、ふつうの種類（main・arena_allday など・linked=true）の行に予定IDを残す。
     * この目印の行は calendar_id・google_event_id が空（D招待は予定IDの無い行を飛ばす）。
     * ⚠ 目印がある案件の「直す」は、つないだ枠の予定だけを上書きする（足りない枠を作らない・2026-12-23 小沼さん）。
     */
    public const KIND_HAND_LINK = 'hand_link';

    /** 人が印を付ける（Googleは呼ばない）。 */
    public static function markManual(Person $me, Project $project): void
    {
        ProjectCalendarEvent::updateOrCreate(['project_id' => $project->id, 'kind' => self::KIND_MANUAL], [
            'calendar_id' => '', 'google_event_id' => '', 'linked' => false, 'title' => null, 'fingerprint' => null,
            'registered_by' => $me->id, 'registered_at' => Carbon::now(),
        ]);
    }

    /** 印を取り消す（手で付けたものだけ。作った・つないだ予定の記録は触らない）。 */
    public static function unmarkManual(Project $project): bool
    {
        return ProjectCalendarEvent::where('project_id', $project->id)->where('kind', self::KIND_MANUAL)->delete() > 0;
    }

    /**
     * 「手でつないだ」を外す＝その案件のつなぎの記録を全部消す（Googleの予定は消さない・触らない）。
     * 目印（KIND_HAND_LINK）がある案件だけ。作った予定の案件は消さない。
     */
    public static function unlinkHand(Project $project): bool
    {
        if (! ProjectCalendarEvent::where('project_id', $project->id)->where('kind', self::KIND_HAND_LINK)->exists()) {
            return false;
        }

        return ProjectCalendarEvent::where('project_id', $project->id)->delete() > 0;
    }

    /**
     * 「作った」「つないだ」予定を外して未登録に戻す（2026-12-03 小沼さん「作ったものを外すがない」）。
     * ECSが作った予定は Google からも消す。つないだ手作りの予定は Google に残す（記録だけ消す）。
     * ⚠ 消せなかった予定の記録は残す（記録だけ消えると、作り直したときに二重になるため）。もう無い予定（404・410）は消えたものとする。
     * 手で登録済み・手でつないだは対象外（「未登録に戻す」で戻す）。
     *
     * @return array{deleted:int, kept:int, failed:int}
     */
    public static function removeRegistered(Person $me, Project $project): array
    {
        $rows = ProjectCalendarEvent::where('project_id', $project->id)->get();
        if ($rows->isEmpty() || $rows->contains(fn ($r) => in_array($r->kind, [self::KIND_MANUAL, self::KIND_HAND_LINK], true))) {
            throw new RuntimeException('この案件は外せません（手で付けた印・手でつないだ記録は「未登録に戻す」で戻してください）');
        }
        $token = GoogleCalendarSync::tokenFor($me);
        $out = ['deleted' => 0, 'kept' => 0, 'failed' => 0];
        foreach ($rows as $row) {
            if ($row->linked || self::sharedElsewhere($row)) {
                $row->delete();   // 手作りの予定・ほかの日もつないでいる1本は消さない
                $out['kept']++;

                continue;
            }
            try {
                $res = Http::withToken($token)->delete(self::eventsUrl($row->calendar_id).'/'.rawurlencode($row->google_event_id));
                $gone = in_array($res->status(), [404, 410], true);
            } catch (\Throwable $e) {
                report($e);
                $out['failed']++;

                continue;
            }
            if ($res->successful() || $gone) {
                $row->delete();
                $out['deleted']++;
            } else {
                $out['failed']++;
            }
        }

        return $out;
    }

    /**
     * 「🔗 手でつなぐ」の候補（2026-12-01 小沼さん）。作る予定の枠（ARENAは3つ）ごとに、その日の登録先カレンダーの予定を全部出す。
     * 企業名で絞らない（人が見て選ぶ）。同じ企業名の予定を上に並べる。
     * 連日の終日予定も、その日にかかれば出る（dayEvents はその日に重なる予定を読む）。
     * どこかの案件にもうつないだ予定・ECSが作った予定は出さない。
     *
     * @return array<string, array{label:string, events:list<array{id:string, summary:string, when:string, match:bool}>, error:bool}>
     */
    public static function handCandidates(string $token, Project $project): array
    {
        $plan = self::plan($project);
        if (! $plan['ok']) {
            throw new RuntimeException($plan['reason']);
        }
        $cache = [];
        $date = $project->start_date->format('Y-m-d');
        $known = ProjectCalendarEvent::where('google_event_id', '!=', '')->pluck('project_id', 'google_event_id')->all();
        // 連日イベント（12/1 小沼さん「連日の予定に手でつなぐはできなかった」）：ほかの日の案件につないだ・ECSが作った予定は、同じ予定を2日目以降にもつなげる。
        $siblings = array_flip(array_map('strval', ProjectSeries::siblingIds($project)));
        $key = self::clientKey((string) ($project->client ?? ''));

        $takeover = self::takeoverCalendars($project, $plan['office']);
        $owners = [];   // 案件ID => 案件（または null＝もう無い）。同じ案件を何度も引かないため

        $out = [];
        foreach ($plan['items'] as $kind => $item) {
            $events = self::dayEvents($token, $item['calendar'], $date, $cache);
            $list = [];
            $seen = [];
            // 拠点の枠は、巻き取り先の拠点のカレンダーも見る（12/3 小沼さん「【確定東→阪】のように巻き取り先に出ていることもある」）。
            $sources = [['cal' => $item['calendar'], 'office' => '', 'events' => $events]];
            if (in_array($kind, self::OFFICE_KINDS, true)) {
                foreach ($takeover as $toOffice => $toCal) {
                    $sources[] = ['cal' => $toCal, 'office' => $toOffice, 'events' => self::dayEvents($token, $toCal, $date, $cache)];
                }
            }
            $hidden = [];
            foreach ($sources as $src) {
                foreach ($src['events'] ?? [] as $c) {
                    if (isset($seen[$c['id']])) {
                        continue;
                    }
                    $seen[$c['id']] = true;
                    $owner = $known[$c['id']] ?? ($c['ecs'] ? $c['ecsId'] : null);
                    // ほかの案件の予定は選べない。ただし、その案件がもう無い（消して作り直した等）ときは選べる（12/3 小沼さん「1/30 予定があるのに無いと出る」）。
                    // 2日以上にまたがる予定（連日）は、ほかの日の案件につないであっても選べる（12/3 小沼さん「連日になってるのは複数つなげないといけない」）。
                    if ($owner !== null && ! ($c['multiDay'] ?? false) && ! isset($siblings[(string) $owner]) && (string) $owner !== (string) $project->id) {
                        $other = $owners[(string) $owner] ??= Project::find($owner);
                        if ($other) {
                            // 黙って外さず「どの案件につながっているか」を見せる（なぜ出ないか分かるように）。
                            $hidden[] = ['summary' => $c['summary'], 'when' => $c['when'],
                                'owner' => ($other->start_date ? $other->start_date->format('n/j').' ' : '').ProjectContentName::of($other)
                                    .(trim((string) $other->client) !== '' ? '（'.\App\Support\ClientName::withSama((string) $other->client).'）' : '')];

                            continue;
                        }
                    }
                    $match = mb_strlen($key) >= 2 && mb_stripos(self::squash($c['summary']), $key) !== false;
                    $list[] = ['id' => $c['id'], 'summary' => $c['summary'], 'when' => $c['when'], 'match' => $match,
                        'calendar' => $src['cal'], 'office' => $src['office']];   // office＝巻き取り先のカレンダーの予定なら拠点名（画面に「大阪のカレンダー」と出す）
                }
            }
            usort($list, fn ($a, $b) => (int) $b['match'] <=> (int) $a['match']);
            $out[$kind] = ['label' => self::KIND_LABELS[$kind] ?? $kind, 'events' => $list, 'hidden' => $hidden, 'error' => $events === null];
        }

        return $out;
    }

    /**
     * 「🔗 手でつなぐ」で選んだ予定につなぐ（予定IDを覚えるだけ・中身は書き換えない。直すのは「↻ カレンダーも直す」）。
     * 選べるのは、いまの候補（handCandidates）に入っている予定だけ（ほかの日・よその案件の予定はつながない）。
     *
     * 1つの枠に予定をいくつでもつなげる（2026-12-03 小沼さん「アリーナの案件は複数必要」）。
     * 2つ目からは kind に「#2」「#3」…を付けた行に残す（例 arena_timed#2）。表の決まり（案件×kind で1行）を変えずに済むため。
     *
     * @param  array<string, string|list<string>>  $picks  kind => 予定ID または 予定IDの並び（空＝その枠はつながない。最低1つは要る）
     * @return int つないだ数
     */
    public static function linkByHand(Person $me, Project $project, array $picks): int
    {
        if (ProjectCalendarEvent::where('project_id', $project->id)->exists()) {
            throw new RuntimeException('この案件はもう登録済みです（ページを読み直してください）');
        }
        $plan = self::plan($project);
        if (! $plan['ok']) {
            throw new RuntimeException($plan['reason']);
        }
        $lists = [];
        $all = [];
        foreach (array_intersect_key($picks, $plan['items']) as $kind => $v) {
            $ids = array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? trim((string) $x) : '', (array) $v), fn ($x) => $x !== ''));
            if ($ids) {
                $lists[$kind] = $ids;
                array_push($all, ...$ids);
            }
        }
        if (! $all) {
            throw new RuntimeException('つなぐ予定を1つ以上選んでください');
        }
        if (count(array_unique($all)) !== count($all)) {
            throw new RuntimeException('同じ予定を2回つなぐことはできません（2つの枠に同じ予定を選んでいます）');
        }
        $cands = self::handCandidates(GoogleCalendarSync::tokenFor($me), $project);
        $calOf = [];   // 予定ID => 入っているカレンダー（巻き取り先のカレンダーの予定もあるため・12/3）
        foreach ($lists as $kind => $ids) {
            foreach ($ids as $eventId) {
                $hit = collect($cands[$kind]['events'] ?? [])->firstWhere('id', $eventId);
                if (! $hit) {
                    throw new RuntimeException('選んだ予定がカレンダーに見つかりません（開き直してください）');
                }
                $calOf[$eventId] = (string) $hit['calendar'];
            }
        }

        $now = Carbon::now();
        DB::transaction(function () use ($me, $project, $plan, $lists, $calOf, $now) {
            foreach ($lists as $kind => $ids) {
                $item = $plan['items'][$kind];
                foreach ($ids as $i => $eventId) {
                    // 1つ目はふつうの kind、2つ目からは arena_timed#2 のように番号つき
                    ProjectCalendarEvent::updateOrCreate(['project_id' => $project->id, 'kind' => $i === 0 ? $kind : $kind.self::EXTRA_MARK.($i + 1)], [
                        'calendar_id' => $calOf[$eventId] ?: $item['calendar'], 'google_event_id' => $eventId, 'linked' => true,
                        'title' => mb_substr((string) $item['body']['summary'], 0, 255), 'fingerprint' => null,   // null＝まだ上書きしていない
                        'registered_by' => $me->id, 'registered_at' => $now,
                    ]);
                }
            }
            // 目印の行（予定IDは空）。だれ・いつもここに残る。
            ProjectCalendarEvent::updateOrCreate(['project_id' => $project->id, 'kind' => self::KIND_HAND_LINK], [
                'calendar_id' => '', 'google_event_id' => '', 'linked' => true, 'title' => null, 'fingerprint' => null,
                'registered_by' => $me->id, 'registered_at' => $now,
            ]);
        });

        CalendarFollow::directorChanged($project->id);

        return count($all);
    }

    /** 拠点のカレンダーに入る枠（巻き取り先の拠点のカレンダーも候補にする枠）。 */
    private const OFFICE_KINDS = [self::KIND_MAIN, self::KIND_OFFICE_COPY];

    /**
     * 巻き取り先の拠点のカレンダー（2026-12-03 小沼さん・A案）。拠点名 => カレンダーID。
     * 「他の拠点にお願いする」で区分が「巻き取り」の拠点だけ（ヘルプは出さない）。カレンダー未設定・受けた拠点と同じものは外す。
     * ⚠ 使うのは「つなぐ」の候補だけ。ECSが新しく作る予定は、これまでどおり受けた拠点のカレンダーに入れる。
     *
     * @return array<string, string>
     */
    public static function takeoverCalendars(Project $project, ?string $office = null): array
    {
        $office ??= EventCalendarTitle::office($project);
        $own = EventCalendars::forOffice($office);
        $out = [];
        foreach (ProjectShare::where('project_id', $project->id)->where('kind', '巻き取り')->pluck('office') as $o) {
            $cal = EventCalendars::forOffice((string) $o);
            if ($cal !== '' && $cal !== $own && ! in_array($cal, $out, true)) {
                $out[(string) $o] = $cal;
            }
        }

        return $out;
    }

    /** 手でつないだ2つ目からの予定の kind の目印（arena_timed#2 など・2026-12-03）。 */
    public const EXTRA_MARK = '#';

    /** kind から「#2」などを外した、もとの枠の名前（外向けのAPIに出すときなど）。 */
    public static function baseKind(string $kind): string
    {
        $at = strpos($kind, self::EXTRA_MARK);

        return $at === false ? $kind : substr($kind, 0, $at);
    }

    /** 画面に出す名前。 */
    public const KIND_LABELS = [
        self::KIND_MAIN => '拠点のイベントカレンダー（終日）',
        self::KIND_ARENA_ALLDAY => 'ARENAイベント（終日）',
        self::KIND_ARENA_TIMED => 'ARENAイベント（時刻つき）',
        self::KIND_OFFICE_COPY => '拠点のイベントカレンダー（終日のコピー）',
        self::KIND_PRE_STAY => '前泊の日（前日・終日）',
    ];

    private const TZ = 'Asia/Tokyo';

    /** 会社名の飾り（つなぐ予定を探すとき、題名と比べる前に外す）。 */
    private const CORP_WORDS = ['株式会社', '（株）', '(株)', '㈱', '有限会社', '（有）', '(有)', '合同会社',
        '一般社団法人', '公益社団法人', '一般財団法人', '公益財団法人', '学校法人', '医療法人', '様', '御中'];

    /**
     * その案件で作る予定の一覧（作れないときは理由）。
     *
     * @return array{ok:bool, reason:string, office:string, items:array<string, array{calendar:string, body:array}>}
     */
    public static function plan(Project $project): array
    {
        $office = EventCalendarTitle::office($project);
        $out = ['ok' => false, 'reason' => '', 'office' => $office, 'items' => []];

        if (! $project->start_date) {
            return ['reason' => '開催日が未定です'] + $out;
        }
        if ($project->is_cancelled) {
            return ['reason' => 'キャンセルの案件です'] + $out;
        }
        $officeCal = EventCalendars::forOffice($office);
        if ($officeCal === '') {
            return ['reason' => 'この拠点（'.$office.'）のカレンダーが未設定です'] + $out;
        }
        $arena = EventCalendarTitle::isArena($project);
        $arenaCal = EventCalendars::arena();
        if ($arena && $arenaCal === '') {
            return ['reason' => 'ARENAのカレンダーが未設定です'] + $out;
        }

        $title = EventCalendarTitle::for($project);
        $allDay = self::body($project, $title, null);
        // 連日（同じイベントの続いた本番の日）は、終日の予定を1本にまとめる（12/3 小沼さん「複数日のはつなげたカレンダーになってる」）。
        // 中身は最初の日の案件で作る＝どの日から登録しても同じ1本になる。
        $run = self::seriesRun($project);
        if (count($run) >= 2) {
            $head = $run[0];
            $allDay = self::body($head, EventCalendarTitle::for($head), null, $head->start_date, end($run)->start_date);
        }
        if (! $arena) {
            $items = [self::KIND_MAIN => ['calendar' => $officeCal, 'body' => $allDay]];
        } else {
            $items = [self::KIND_ARENA_ALLDAY => ['calendar' => $arenaCal, 'body' => $allDay]];
            $timed = self::timedSpan($project);
            if ($timed) {
                $items[self::KIND_ARENA_TIMED] = ['calendar' => $arenaCal, 'body' => self::body($project, $title, $timed)];
            }
            $items[self::KIND_OFFICE_COPY] = ['calendar' => $officeCal, 'body' => $allDay];
        }
        // 前泊は連日の最初の日だけ（2日目の前の晩は、もうイベント中のため）。
        if (Lodging::hasPreStay($project->lodging) && (count($run) < 2 || (string) $run[0]->id === (string) $project->id)) {
            $items[self::KIND_PRE_STAY] = ['calendar' => $arena ? $arenaCal : $officeCal,
                'body' => self::body($project, self::PRE_STAY_MARK.$title, null, $project->start_date->copy()->subDay())];
        }

        return ['ok' => true, 'reason' => '', 'office' => $office, 'items' => $items,
            'run' => count($run) >= 2 ? array_map(fn ($p) => (string) $p->id, $run) : []];
    }

    /** 連日でまとめる終日の予定（1本を全部の日でつなぐ）。 */
    public const SPAN_KINDS = [self::KIND_MAIN, self::KIND_ARENA_ALLDAY, self::KIND_OFFICE_COPY];

    /**
     * その案件をふくむ「続いた本番の日」（開催日順）。連日でなければ [その案件] だけ。
     * 同じイベント（ProjectSeries の根っこ）の本番・キャンセルでない日のうち、その日と1日ずつ続いている分。間があけば別の1本。
     *
     * @return list<Project>
     */
    public static function seriesRun(Project $project): array
    {
        if (($project->date_type ?? '本番') !== '本番' || ! $project->start_date) {
            return [$project];
        }
        $ids = ProjectSeries::siblingIds($project);
        if (! $ids) {
            return [$project];
        }
        $byDay = [$project->start_date->format('Y-m-d') => $project];
        foreach (Project::whereIn('id', $ids)->get() as $p) {
            if ($p->start_date && ! $p->is_cancelled) {
                $byDay[$p->start_date->format('Y-m-d')] ??= $p;
            }
        }
        $out = [$project];
        for ($d = $project->start_date->copy()->subDay(); isset($byDay[$d->format('Y-m-d')]); $d->subDay()) {
            array_unshift($out, $byDay[$d->format('Y-m-d')]);
        }
        for ($d = $project->start_date->copy()->addDay(); isset($byDay[$d->format('Y-m-d')]); $d->addDay()) {
            $out[] = $byDay[$d->format('Y-m-d')];
        }

        return $out;
    }

    /**
     * 画面に出す状態。
     *  none＝まだ／done＝登録ずみ（中身も同じ）／stale＝登録ずみだが案件が変わった（↻ 直す）／blocked＝押せない（reason）。
     *
     * @param  Collection<int, ProjectCalendarEvent>|null  $records
     * @param  array<string, string>  $names  people.id => 名前（一覧でまとめて引いたもの）
     * @return array{state:string, reason:string, label:string}
     */
    public static function state(Project $project, ?Collection $records = null, array $names = []): array
    {
        $records ??= ProjectCalendarEvent::where('project_id', $project->id)->get();
        $plan = self::plan($project);

        if ($records->isEmpty()) {
            return $plan['ok']
                ? ['state' => 'none', 'reason' => '', 'label' => '']
                : ['state' => 'blocked', 'reason' => $plan['reason'], 'label' => ''];
        }

        $first = $records->sortBy('registered_at')->first();
        $by = (string) ($first->registered_by ?? '');
        $who = $names[$by] ?? ($by !== '' ? (string) (Person::whereKey($by)->value('name') ?? '') : '');
        $label = trim(($first->registered_at ? $first->registered_at->format('n/j') : '').' '.$who);

        // 人が「登録済み」と印を付けた案件（2026-12-01 小沼さん）。Googleの予定IDが無いので「直す」は出さない。
        if ($records->contains('kind', self::KIND_MANUAL)) {
            return ['state' => 'done', 'reason' => '', 'label' => $label, 'manual' => true];
        }
        // 人が候補から選んで「手でつないだ」案件（2026-12-01）。つないだ枠だけを見て「直す」を出す（2026-12-23 小沼さん）。
        if ($records->contains('kind', self::KIND_HAND_LINK)) {
            $stale = false;
            foreach ($plan['ok'] ? self::handItems($plan, $records) : [] as $kind => $item) {
                $stale = $stale || $records->firstWhere('kind', $kind)->fingerprint !== self::fingerprint($item);
            }

            return ['state' => $stale ? 'stale' : 'done', 'reason' => '', 'label' => $label, 'handLinked' => true];
        }

        if (! $plan['ok']) {
            // 登録したあとで押せなくなった（キャンセル・日付未定など）。直すボタンは出さず、理由だけ出す。
            return ['state' => 'blocked', 'reason' => $plan['reason'], 'label' => $label];
        }

        $byKind = $records->keyBy('kind');
        $same = count($plan['items']) === $records->count();
        foreach ($plan['items'] as $kind => $item) {
            $r = $byKind->get($kind);
            if (! $r || (($r->calendar_id !== $item['calendar'] || $r->fingerprint !== self::fingerprint($item)) && ! self::frozen($r, $plan))) {
                $same = false;
            }
        }

        return ['state' => $same ? 'done' : 'stale', 'reason' => '', 'label' => $label];
    }

    /**
     * たくさんの案件の状態をまとめて作る（一覧・マイページ用。控えと名前は1回で引く）。
     *
     * @param  iterable<Project>  $projects
     * @return array<string, array{state:string, reason:string, label:string}>
     */
    public static function states(iterable $projects): array
    {
        $projects = collect($projects);
        if ($projects->isEmpty()) {
            return [];
        }
        (new \Illuminate\Database\Eloquent\Collection($projects->all()))->loadMissing('shares');   // 題名の「→阪」（1件ずつ引かない）
        $records = ProjectCalendarEvent::whereIn('project_id', $projects->pluck('id')->all())->get()->groupBy('project_id');
        $names = Person::whereIn('id', $records->flatten()->pluck('registered_by')->filter()->unique()->values()->all())
            ->pluck('name', 'id')->all();

        $out = [];
        foreach ($projects as $p) {
            try {
                $out[$p->id] = self::state($p, $records->get($p->id, collect()), $names);
            } catch (\Throwable $e) {
                // 1件の中身が壊れていても、画面全体は止めない。
                report($e);
                $out[$p->id] = ['state' => 'blocked', 'reason' => '案件の中身を読めませんでした', 'label' => ''];
            }
        }

        return $out;
    }

    /**
     * 登録する（はじめて＝作る／2回目以降＝上書き）。
     *
     * @param  bool  $decided  はじめての登録で、つなぐ予定を本人が選び終えたか（false＝見つかったら聞き返す）
     * @param  array<string, string>  $links  kind => つなぐ予定のID（空＝新しく作る）
     * @param  bool  $confirmed  手で作った予定をはじめて上書きする確認に「OK」したか（false＝何も書かずに confirm を返す）
     * @param  bool  $recreate  Google側で消されていた予定を作り直すか（保存のあとの自動＝false。わざと消した予定を勝手に戻さない）
     * @return array<string, mixed>
     */
    public static function register(Person $me, Project $project, bool $decided = false, array $links = [], bool $confirmed = false, bool $recreate = true): array
    {
        $plan = self::plan($project);
        if (! $plan['ok']) {
            throw new RuntimeException($plan['reason']);
        }
        if (ProjectCalendarEvent::where('project_id', $project->id)->where('kind', self::KIND_MANUAL)->exists()) {
            throw new RuntimeException('この案件は「登録済み」の印が付いています（作り直すときは、カレンダー登録済みの案件のページで「未登録に戻す」を押してください）');
        }
        if (ProjectCalendarEvent::where('project_id', $project->id)->where('kind', self::KIND_HAND_LINK)->exists()) {
            return self::updateHand($me, $project, $plan, $confirmed);
        }
        $token = GoogleCalendarSync::tokenFor($me);
        $records = ProjectCalendarEvent::where('project_id', $project->id)->get()->keyBy('kind');
        $shared = self::sharedRows($project, $plan);

        // はじめての分（控えが無い・登録先が変わった）だけ、手作りの予定とのつなぎを聞く。
        $fresh = array_filter($plan['items'], fn ($item, $kind) => ! isset($shared[$kind]) && (! $records->has($kind) || $records[$kind]->calendar_id !== $item['calendar']),
            ARRAY_FILTER_USE_BOTH);
        if (! $decided && $fresh) {
            $cands = self::candidates($token, $project, $fresh);
            if ($cands) {
                return ['ok' => true, 'ask' => true, 'candidates' => $cands];
            }
        }

        // 手で作った予定をはじめて上書きする＝書く前に1回だけ聞く（2026-12-23 小沼さん）。
        if (! $confirmed) {
            $firsts = [];
            foreach ($plan['items'] as $kind => $item) {
                $row = $records->get($kind);
                $sh = $shared[$kind] ?? null;
                $hit = $row && $row->linked ? $row : ($sh && $sh->linked ? $sh : null);
                if ($hit && $hit->calendar_id === $item['calendar'] && $hit->fingerprint === null && ! self::frozen($hit, $plan)) {
                    $firsts[] = [$kind, $hit, $item];
                }
            }
            if ($changes = self::changes($token, $firsts)) {
                return ['ok' => true, 'ask' => false, 'confirm' => true, 'changes' => $changes];
            }
        }

        $count = ['created' => 0, 'updated' => 0, 'linked' => 0, 'removed' => 0, 'failed' => 0];
        $errors = [];
        $now = Carbon::now();

        foreach ($plan['items'] as $kind => $item) {
            $row = $records->get($kind);
            if ($row && self::frozen($row, $plan)) {
                continue;   // 別の案件ともつながっている手作りの予定＝触らない
            }
            $fp = self::fingerprint($item);
            $save = fn (string $eventId, bool $linked, bool $written = true) => ProjectCalendarEvent::updateOrCreate(
                ['project_id' => $project->id, 'kind' => $kind],
                ['calendar_id' => $item['calendar'], 'google_event_id' => $eventId, 'linked' => $linked,
                    'title' => mb_substr((string) $item['body']['summary'], 0, 255), 'fingerprint' => $written ? $fp : null,
                    'registered_by' => $me->id, 'registered_at' => $now]
            );

            // 登録先のカレンダーが変わっていた（設定画面で直した）＝前の予定は片づけて、新しい先に作る。
            if ($row && $row->calendar_id !== $item['calendar']) {
                self::forget($token, $row);
                $row = null;
            }

            // 連日：ほかの日がもう1本を持っていれば、それにつなぐ（自分で作った別の予定は片づける＝二重にしない）。
            $sh = $shared[$kind] ?? null;
            if ($sh && $sh->calendar_id === $item['calendar'] && (! $row || (! $row->linked && $row->google_event_id !== $sh->google_event_id))) {
                $keep = self::frozen($sh, $plan);   // 別の案件ともつながっている手作りの予定＝つなぐだけで書き換えない
                $status = $keep ? 200 : ($sh->linked
                    ? self::overwriteLinked($token, $sh, $item, $plan)
                    : Http::withToken($token)->patch(self::eventsUrl($item['calendar']).'/'.rawurlencode($sh->google_event_id), $item['body'])->status());
                if ($status >= 200 && $status < 300) {
                    if ($row) {
                        self::forget($token, $row);
                    }
                    $save($sh->google_event_id, true, ! $keep);
                    $count['linked']++;

                    continue;
                }
                // 1本目が消されていた等 → ふつうに自分で作る
            }

            if ($row) {
                // つないだ予定は、説明欄の手書きメモを残して直す。
                $status = $row->linked
                    ? self::overwriteLinked($token, $row, $item, $plan)
                    : Http::withToken($token)->patch(self::eventsUrl($item['calendar']).'/'.rawurlencode($row->google_event_id), $item['body'])->status();
                if ($status >= 200 && $status < 300) {
                    $save($row->google_event_id, (bool) $row->linked);
                    $count['updated']++;

                    continue;
                }
                if (! in_array($status, [404, 410], true)) {
                    $count['failed']++;
                    $errors[] = self::errorText($status, $kind);

                    continue;
                }
                if (! $recreate) {
                    $count['failed']++;
                    $errors[] = (self::KIND_LABELS[$kind] ?? $kind).'：予定がカレンダーから消されています';

                    continue;
                }
                // Google側で消されていた → 作り直す
            }

            $linkId = trim((string) ($links[$kind] ?? ''));
            if (! $row && $linkId !== '') {
                // 手作りの予定につなぐ＝IDを覚えるだけ（中身は上書きしない）。
                $save($linkId, true, false);
                $count['linked']++;

                continue;
            }

            $res = Http::withToken($token)->post(self::eventsUrl($item['calendar']), $item['body']);
            if ($res->successful() && $res->json('id')) {
                $save((string) $res->json('id'), false);
                $count['created']++;
            } else {
                $count['failed']++;
                $errors[] = self::errorText($res->status(), $kind);
            }
        }

        // もう要らなくなった分（例：時刻が消えた＝時刻つきの予定）を片づける。
        foreach ($records as $kind => $row) {
            if (! isset($plan['items'][$kind])) {
                self::forget($token, $row);
                $count['removed']++;
            }
        }

        $state = self::state($project->fresh() ?? $project);
        if ($count['created'] + $count['linked'] > 0) {
            CalendarFollow::directorChanged($project->id);   // もう確定しているDを、できた予定に招待する
        }

        return ['ok' => true, 'ask' => false] + $count + [
            'errors' => array_values(array_unique($errors)),
            'state' => $state,
        ];
    }

    // ===== つないだ予定（手で作った予定）を直す（2026-12-23 小沼さん） =====

    /** 手でつないだ案件の「↻ 直す」。つないだ枠の予定だけを直す（足りない枠は作らない・作り直しもしない）。 */
    private static function updateHand(Person $me, Project $project, array $plan, bool $confirmed): array
    {
        $records = ProjectCalendarEvent::where('project_id', $project->id)->get();
        $items = self::handItems($plan, $records);
        if (! $items) {
            throw new RuntimeException('この案件で直せる予定がありません（1つの枠に2つ以上つないだ予定と、ほかの案件ともつながっている予定は、Googleカレンダーで直してください）');
        }
        $token = GoogleCalendarSync::tokenFor($me);
        $rows = $records->keyBy('kind');
        if (! $confirmed) {
            $firsts = [];
            foreach ($items as $kind => $item) {
                if ($rows[$kind]->fingerprint === null) {
                    $firsts[] = [$kind, $rows[$kind], $item];
                }
            }
            if ($changes = self::changes($token, $firsts)) {
                return ['ok' => true, 'ask' => false, 'confirm' => true, 'changes' => $changes];
            }
        }
        $count = ['created' => 0, 'updated' => 0, 'linked' => 0, 'removed' => 0, 'failed' => 0];
        $errors = [];
        foreach ($items as $kind => $item) {
            $status = self::overwriteLinked($token, $rows[$kind], $item, $plan);
            if ($status >= 200 && $status < 300) {
                $count['updated']++;

                continue;
            }
            $count['failed']++;
            $errors[] = in_array($status, [404, 410], true)
                ? (self::KIND_LABELS[$kind] ?? $kind).'：つないだ予定が見つかりません（消されたかもしれません。「カレンダー登録済みの案件」で「未登録に戻す」を押して、つなぎ直してください）'
                : self::errorText($status, $kind);
        }

        return ['ok' => true, 'ask' => false] + $count + [
            'errors' => array_values(array_unique($errors)),
            'state' => self::state($project->fresh() ?? $project),
        ];
    }

    /**
     * 手でつないだ案件で、直してよい枠（kind => 作る中身。登録先は「つないだ予定が入っているカレンダー」にする）。
     *
     * @return array<string, array{calendar:string, body:array}>
     */
    private static function handItems(array $plan, Collection $records): array
    {
        $rows = $records->keyBy('kind');
        $out = [];
        foreach ($plan['items'] as $kind => $item) {
            $row = $rows->get($kind);
            if (! $row || (string) $row->google_event_id === '' || $rows->has($kind.self::EXTRA_MARK.'2') || self::frozen($row, $plan)) {
                continue;
            }
            $out[$kind] = ['calendar' => (string) $row->calendar_id] + $item;
        }

        return $out;
    }

    /** 上書きしてはいけない予定か＝手作りの予定で、まとまり（連日）でない別の案件ともつながっている。 */
    private static function frozen(ProjectCalendarEvent $row, array $plan): bool
    {
        return $row->linked && (string) $row->google_event_id !== ''
            && ProjectCalendarEvent::where('google_event_id', $row->google_event_id)
                ->whereNotIn('project_id', array_merge([(string) $row->project_id], $plan['run'] ?? []))->exists();
    }

    /**
     * はじめて上書きする予定の「今 → 直したあと」。もう消されている・読めない予定は入れない（書くときに案内する）。
     *
     * @param  list<array{0:string, 1:ProjectCalendarEvent, 2:array}>  $targets
     * @return list<array{where:string, before:string, beforeWhen:string, after:string, afterWhen:string}>
     */
    private static function changes(string $token, array $targets): array
    {
        $out = [];
        foreach ($targets as [$kind, $row, $item]) {
            [$status, $now] = self::readEvent($token, $row);
            if ($status !== 200) {
                continue;
            }
            $body = self::linkedBody($item['body'], $now, (string) $row->title);   // 実際に送る中身で見せる
            $out[] = [
                'where' => self::KIND_LABELS[$kind] ?? $kind,
                'before' => (string) ($now['summary'] ?? '（題名なし）'),
                'beforeWhen' => self::whenText($now),
                'after' => (string) $body['summary'],
                'afterWhen' => self::whenText(isset($body['start']) ? $body : $now),
            ];
        }

        return $out;
    }

    /** 予定の日時の文字（読めない形なら空）。 */
    private static function whenText(array $event): string
    {
        try {
            return isset($event['start']) ? SfCreateConfirm::when($event) : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** 予定1件を読む。消された予定は Google が 200（status=cancelled）で返すことがあるので 404 にそろえる。 */
    private static function readEvent(string $token, ProjectCalendarEvent $row): array
    {
        $res = Http::withToken($token)->get(self::eventsUrl($row->calendar_id).'/'.rawurlencode($row->google_event_id));
        if (! $res->successful()) {
            return [$res->status(), []];
        }

        return $res->json('status') === 'cancelled' ? [404, []] : [200, (array) $res->json()];
    }

    /** つないだ予定をECSの中身で上書きする。返事＝Googleの番号。うまくいったら、連日のほかの日の控えも「上書きずみ」にする。 */
    private static function overwriteLinked(string $token, ProjectCalendarEvent $row, array $item, array $plan): int
    {
        [$status, $now] = self::readEvent($token, $row);
        if ($status !== 200) {
            return $status;
        }
        $res = Http::withToken($token)->patch(self::eventsUrl($row->calendar_id).'/'.rawurlencode($row->google_event_id), self::linkedBody($item['body'], $now, (string) $row->title));
        if ($res->successful()) {
            ProjectCalendarEvent::where('google_event_id', $row->google_event_id)->where('kind', $row->kind)->where('linked', true)
                ->whereIn('project_id', array_merge([(string) $row->project_id], $plan['run'] ?? []))
                ->update(['fingerprint' => self::fingerprint($item), 'title' => mb_substr((string) $item['body']['summary'], 0, 255)]);
        }

        return $res->status();
    }

    /**
     * つないだ予定に送る中身。
     *  ・説明欄：手書きのメモは残し、下にECSの案件ページのURLを足す（前に足した分は入れ替える＝何度直しても増えない）。
     *  ・場所：ECSが空なら送らない（手で入れた場所を消さない）。
     *  ・日時：ECSが終日・今の予定が時刻つきなら、手で入れた時間を残す（2026-12-23 小沼さん）。開催日が予定の日から外れたときだけ、時間はそのまま日付を動かす。
     *    それ以外はECSの日時にする（終日⇔時刻つきが変わっても直せるよう、使わないほうを空にする）。
     *  ・ECSの印（ecsProjectId）は付けない（外したあとも「手で作った予定」としてつなぎ直せるように）。
     */
    private static function linkedBody(array $body, array $now, string $lastTitle): array
    {
        // 手で書いてある巻き取り先「→阪」は、ECSに巻き取りが入っていなくても消さない（2026-12-23 小沼さん）。
        // ただし前にECSが付けた印（$lastTitle にある）なら、ECSで巻き取りをやめたときに外す。
        if (preg_match('/^(?:'.self::PRE_STAY_MARK.')?【[^】→]*(→[^】]+)】/u', (string) ($now['summary'] ?? ''), $m) && ! str_contains($lastTitle, '→')) {
            $body['summary'] = preg_replace('/^((?:'.self::PRE_STAY_MARK.')?【[^】→]+)】/u', '$1'.$m[1].'】', $body['summary'], 1);
        }
        unset($body['extendedProperties']);
        if (isset($body['start']['date'], $now['start']['dateTime'], $now['end']['dateTime'])) {
            $s = Carbon::parse($now['start']['dateTime'])->setTimezone(self::TZ);
            $e = Carbon::parse($now['end']['dateTime'])->setTimezone(self::TZ);
            $day = $body['start']['date'];
            if ($day >= $s->format('Y-m-d') && $day <= $e->format('Y-m-d')) {
                unset($body['start'], $body['end']);   // 日付は合っている＝日時は送らない（そのまま残る）
            } else {
                $move = (int) round($s->copy()->startOfDay()->diffInDays(Carbon::parse($day, self::TZ)->startOfDay(), false));
                $body['start'] = ['dateTime' => $s->addDays($move)->format('Y-m-d\TH:i:sP'), 'timeZone' => self::TZ];
                $body['end'] = ['dateTime' => $e->addDays($move)->format('Y-m-d\TH:i:sP'), 'timeZone' => self::TZ];
            }
        }
        foreach (array_intersect(['start', 'end'], array_keys($body)) as $k) {
            $body[$k] += isset($body[$k]['date']) ? ['dateTime' => null, 'timeZone' => null] : ['date' => null];
        }
        if (trim((string) ($body['location'] ?? '')) === '') {
            unset($body['location']);
        }
        $memo = (string) preg_replace('/(?:\s|<br\s*\/?>)*ECSの案件ページ：.*?ECSから登録/us', '', (string) ($now['description'] ?? ''));
        if (trim($memo) !== '') {
            $body['description'] = rtrim($memo)."\n\n".$body['description'];
        }

        return $body;
    }

    /**
     * その日の登録先カレンダーから、題名に同じ企業名が入った予定（＝手で作ってあった予定）を探す。
     * ARENAのカレンダーは、終日の予定→終日の分／時刻つきの予定→時刻つきの分の候補にする。
     *
     * @param  array<string, array{calendar:string, body:array}>  $items
     * @param  array<string, list<array>|null>|null  $cache  「カレンダーID|日付」=> 読んだ予定（null＝読めなかった）。
     *                                                       まとめてつなぐとき、同じカレンダー×日付を2回読まないために渡す。
     * @param  array<string, true>  $used  ほかに外す予定ID（まとめてつなぐ途中で、別の案件につないだもの）
     * @return array<string, list<array{id:string, summary:string, when:string}>>  kind => 候補
     */
    public static function candidates(string $token, Project $project, array $items, ?array &$cache = null, array $used = [], bool $withTakeover = false): array
    {
        $key = self::clientKey((string) ($project->client ?? ''));
        if (mb_strlen($key) < 2 || ! $project->start_date) {
            return [];   // 企業名が分からない／短すぎる＝探さない（関係ない予定をつなげない）
        }
        $cache ??= [];
        $date = $project->start_date->format('Y-m-d');
        $known = ProjectCalendarEvent::pluck('google_event_id')->flip()->all() + $used;
        // まとめてつなぐときだけ、巻き取り先の拠点のカレンダーも見る（12/3）。1件ずつの登録（作る前に聞く）は受けた拠点だけのまま。
        $takeover = $withTakeover ? self::takeoverCalendars($project) : [];

        $out = [];
        foreach ($items as $kind => $item) {
            $cals = [$item['calendar']];
            if (in_array($kind, self::OFFICE_KINDS, true)) {
                $cals = array_merge($cals, array_values($takeover));
            }
            $list = [];
            // 前泊の予定は前日を探す（予定の中身の日付で探す）
            $on = (string) ($item['body']['start']['date'] ?? $date);
            foreach ($cals as $cal) {
                foreach (self::dayEvents($token, $cal, $on, $cache) ?? [] as $c) {
                    if (isset($known[$c['id']]) || $c['ecs'] || mb_stripos(self::squash($c['summary']), $key) === false) {
                        continue;   // ECSが入れた予定・どこかの案件にもうつないだ予定・企業名が違う予定は出さない
                    }
                    if ((in_array($kind, [self::KIND_ARENA_ALLDAY, self::KIND_PRE_STAY], true) && $c['timed']) || ($kind === self::KIND_ARENA_TIMED && ! $c['timed'])) {
                        continue;
                    }
                    $list[] = ['id' => $c['id'], 'summary' => $c['summary'], 'when' => $c['when'], 'calendar' => $cal];
                }
            }
            if ($list) {
                $out[$kind] = $list;
            }
        }

        return $out;
    }

    /**
     * その日のそのカレンダーの予定（読んだものは $cache に残す＝同じカレンダー×日付は1回だけ問い合わせる）。
     * 読めなかったときは null。
     */
    private static function dayEvents(string $token, string $cal, string $date, array &$cache): ?array
    {
        $ck = $cal.'|'.$date;
        if (array_key_exists($ck, $cache)) {
            return $cache[$ck];
        }
        $day = Carbon::parse($date.' 00:00:00', self::TZ);
        $res = Http::withToken($token)->get(self::eventsUrl($cal), [
            'timeMin' => $day->toRfc3339String(),
            'timeMax' => $day->copy()->addDay()->toRfc3339String(),
            'singleEvents' => 'true',
            'maxResults' => 250,
        ]);
        if (! $res->successful()) {
            return $cache[$ck] = null;
        }
        $list = [];
        foreach ((array) $res->json('items', []) as $it) {
            $id = (string) ($it['id'] ?? '');
            if ($id === '' || ($it['status'] ?? '') === 'cancelled') {
                continue;
            }
            $timed = isset($it['start']['dateTime']);
            // 2日以上にまたがる予定（連日）か（12/3 小沼さん「連日になってるのは複数つなげないといけない」）。
            // 終日は end.date が「次の日」なので1日引く。時間つきは終わりの1秒前の日で見る（0:00終わりを次の日に数えない）。
            $span = null;
            try {
                if ($timed && isset($it['end']['dateTime'])) {
                    $s = Carbon::parse($it['start']['dateTime'])->setTimezone(self::TZ);
                    $e = Carbon::parse($it['end']['dateTime'])->setTimezone(self::TZ)->subSecond();
                    $span = [$s, $e];
                } elseif (! $timed && isset($it['start']['date'], $it['end']['date'])) {
                    $span = [Carbon::parse($it['start']['date'], self::TZ), Carbon::parse($it['end']['date'], self::TZ)->subDay()];
                }
            } catch (\Throwable $e) {
                $span = null;
            }
            $multiDay = $span && $span[1]->format('Y-m-d') > $span[0]->format('Y-m-d');
            $list[] = [
                'multiDay' => (bool) $multiDay,
                'id' => $id,
                'summary' => (string) ($it['summary'] ?? ''),
                'timed' => $timed,
                'ecs' => ($it['extendedProperties']['private']['ecsProjectId'] ?? '') !== '',
                'ecsId' => (string) ($it['extendedProperties']['private']['ecsProjectId'] ?? ''),
                'when' => $multiDay ? $span[0]->format('n/j').'〜'.$span[1]->format('n/j').'（連日）' : ($timed ? Carbon::parse($it['start']['dateTime'])->setTimezone(self::TZ)->format('H:i').'〜'
                    .(isset($it['end']['dateTime']) ? Carbon::parse($it['end']['dateTime'])->setTimezone(self::TZ)->format('H:i') : '') : '終日'),
            ];
        }

        return $cache[$ck] = $list;
    }

    /**
     * 「まとめてつなぐ」（2026-12-01 小沼さん。ほとんどの案件はすでに手でカレンダーに予定が作ってあるため）。
     * 案件ごとに、上の candidates() と同じ探し方で探し、**作る予定の種類ぜんぶが候補ちょうど1件**のときだけつなぐ
     * （予定IDを覚えるだけ・中身は書き換えない）。0件・2件以上・読めなかった案件は何もしない＝1件ずつ人が見る。
     * ARENAは種類（ARENA終日・ARENA時刻つき・拠点の終日コピー）ごとに1件ずつ決まるときだけ。
     *
     * @param  iterable<Project>  $projects  一覧に出ている順（この順で頭から $limit 件だけ見る）
     * @return array{linked:list<string>, none:list<string>, multi:list<string>, failed:list<string>, checked:int}
     */
    public static function linkAll(Person $me, iterable $projects, int $limit): array
    {
        $token = GoogleCalendarSync::tokenFor($me);
        $cache = [];
        $used = [];
        $out = ['linked' => [], 'none' => [], 'multi' => [], 'failed' => [], 'checked' => 0];
        $now = Carbon::now();

        foreach ($projects as $p) {
            if ($out['checked'] >= $limit) {
                break;
            }
            $out['checked']++;
            $name = ($p->start_date ? $p->start_date->format('n/j').' ' : '').ProjectContentName::of($p)
                .(trim((string) $p->client) !== '' ? '（'.\App\Support\ClientName::withSama((string) $p->client).'）' : '');
            try {
                $plan = self::plan($p);
                if (! $plan['ok'] || ProjectCalendarEvent::where('project_id', $p->id)->exists()) {
                    $out['failed'][] = $name.($plan['reason'] !== '' ? '：'.$plan['reason'] : '');

                    continue;
                }
                $cands = self::candidates($token, $p, $plan['items'], $cache, $used, true);
                $date = $p->start_date->format('Y-m-d');
                $unread = collect($plan['items'])->contains(fn ($it) => ($cache[$it['calendar'].'|'.$date] ?? []) === null);
                if ($unread) {
                    $out['failed'][] = $name.'：カレンダーを読めませんでした';

                    continue;
                }
                $pick = [];
                $pickCal = [];
                $state = 'ok';
                foreach (array_keys($plan['items']) as $kind) {
                    $n = count($cands[$kind] ?? []);
                    if ($n === 0) {
                        $state = $state === 'multi' ? 'multi' : 'none';
                    } elseif ($n > 1) {
                        $state = 'multi';
                    } else {
                        $pick[$kind] = $cands[$kind][0]['id'];
                        $pickCal[$kind] = $cands[$kind][0]['calendar'];
                    }
                }
                // 同じ予定を2つの種類につなぐことはしない（念のため）。
                if ($state === 'ok' && count(array_unique($pick)) !== count($pick)) {
                    $state = 'multi';
                }
                if ($state !== 'ok') {
                    $out[$state][] = $name;

                    continue;
                }
                $elsewhere = false;
                foreach ($pick as $kind => $eventId) {
                    $item = $plan['items'][$kind];
                    $cal = (string) ($pickCal[$kind] ?? '') ?: $item['calendar'];
                    $elsewhere = $elsewhere || $cal !== $item['calendar'];
                    ProjectCalendarEvent::updateOrCreate(['project_id' => $p->id, 'kind' => $kind], [
                        'calendar_id' => $cal, 'google_event_id' => $eventId, 'linked' => true,
                        'title' => mb_substr((string) $item['body']['summary'], 0, 255), 'fingerprint' => null,   // null＝まだ上書きしていない
                        'registered_by' => $me->id, 'registered_at' => $now,
                    ]);
                    $used[$eventId] = true;
                }
                // 巻き取り先のカレンダーの予定につないだ案件は「手でつないだ」あつかい（12/3）。
                // ＝「↻ 直す」で受けた拠点のカレンダーに作り直さない（直すときは、つないだ先の予定をそのまま直す）。
                if ($elsewhere) {
                    ProjectCalendarEvent::updateOrCreate(['project_id' => $p->id, 'kind' => self::KIND_HAND_LINK], [
                        'calendar_id' => '', 'google_event_id' => '', 'linked' => true, 'title' => null, 'fingerprint' => null,
                        'registered_by' => $me->id, 'registered_at' => $now,
                    ]);
                }
                CalendarFollow::directorChanged($p->id);
                $out['linked'][] = $name;
            } catch (\Throwable $e) {
                // 1件で失敗しても、ほかの案件は続ける。
                report($e);
                $out['failed'][] = $name.'：'.$e->getMessage();
            }
        }

        return $out;
    }

    /**
     * 企業名 → 比べる形（「様」「株式会社」などと空白を外す）。
     * かっこ書き（「横山様（個人事業主）」「ニッキフッコー（HIS広島）」の（…））も外す＝カレンダーは「横山様」だけのことが多いため
     * （2026-12-22 小沼さん「全角半角とかっこ書きの直し」）。外して2文字未満になるなら外さない。
     */
    public static function clientKey(string $client): string
    {
        $name = str_replace(self::CORP_WORDS, '', (string) ClientName::normalize($client));
        $bare = (string) preg_replace('/[（(][^（）()]*[）)]/u', '', $name);   // （…）と(…)を消す
        $key = self::squash(mb_strlen(self::squash($bare)) >= 2 ? $bare : $name);

        return $key;
    }

    /** カレンダーの予定一覧のURL（primary ではなく拠点の共有カレンダー）。 */
    public static function eventsUrl(string $calendarId): string
    {
        return 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($calendarId).'/events';
    }

    /** 中身の指紋（変わったかどうかを見分ける）。 */
    public static function fingerprint(array $item): string
    {
        return sha1($item['calendar'].'|'.json_encode($item['body'], JSON_UNESCAPED_UNICODE));
    }

    /** 予定の中身。$span＝null なら終日、[開始, 終了] なら時刻つき。$on＝終日の日（省略＝開催日。前泊は前日）。 */
    private static function body(Project $project, string $title, ?array $span, ?Carbon $on = null, ?Carbon $until = null): array
    {
        $on ??= $project->start_date;
        $day = $on->format('Y-m-d');
        $when = $span === null
            ? ['start' => ['date' => $day], 'end' => ['date' => ($until ?? $on)->copy()->addDay()->format('Y-m-d')]]   // until＝連日の最後の日
            : ['start' => ['dateTime' => $span[0]->format('Y-m-d\TH:i:sP'), 'timeZone' => self::TZ],
                'end' => ['dateTime' => $span[1]->format('Y-m-d\TH:i:sP'), 'timeZone' => self::TZ]];

        return $when + [
            'summary' => $title,
            'location' => trim((string) ($project->location ?? '')),
            'description' => 'ECSの案件ページ：'.url('/project-form?project='.rawurlencode((string) $project->id))."\nECSから登録",
            // ECSが入れた予定の印（手作りの予定と見分ける）。
            'extendedProperties' => ['private' => ['ecsProjectId' => (string) $project->id]],
        ];
    }

    /** ARENAの時刻つきの予定の時間（イベント開始〜終了）。どちらかが無ければ null＝作らない。 */
    private static function timedSpan(Project $project): ?array
    {
        if ($project->event_time_tbd) {
            return null;
        }
        $hm = function (?string $t) {
            $t = str_replace('：', ':', mb_convert_kana((string) $t, 'n'));

            return preg_match('/(\d{1,2})\s*:\s*(\d{2})/', $t, $m) ? sprintf('%02d:%02d', (int) $m[1], (int) $m[2]) : null;
        };
        $a = $hm($project->event_start_time);
        $b = $hm($project->event_end_time);
        if (! $a || ! $b) {
            return null;
        }
        $day = $project->start_date->format('Y-m-d');
        $s = Carbon::parse($day.' '.$a, self::TZ);
        $e = Carbon::parse($day.' '.$b, self::TZ);
        if ($e->lte($s)) {
            $e->addDay();   // 夜をまたぐ
        }

        return [$s, $e];
    }

    /**
     * 連日のほかの日が持っている1本（kind => 控え）。自分より前の日のものを先に使う（自分が先頭なら自分の予定を延ばす）。
     * 前の日に無ければ、後ろの日が先に作った1本につなぐ。
     *
     * @return array<string, ProjectCalendarEvent>
     */
    private static function sharedRows(Project $project, array $plan): array
    {
        $run = $plan['run'] ?? [];
        if (! $run) {
            return [];
        }
        $rows = ProjectCalendarEvent::whereIn('project_id', $run)->whereIn('kind', self::SPAN_KINDS)->where('google_event_id', '!=', '')->get();
        $out = [];
        $before = true;
        foreach ($run as $id) {
            if ($id === (string) $project->id) {
                $before = false;

                continue;
            }
            if (! $before && $out) {
                break;
            }
            foreach ($rows->where('project_id', $id) as $r) {
                if ($before || ! ProjectCalendarEvent::where('project_id', $project->id)->where('kind', $r->kind)->exists()) {
                    $out[$r->kind] ??= $r;
                }
            }
        }

        return $out;
    }

    /** ほかの案件もつないでいる予定か（連日の1本など）。それなら Google からは消さない。 */
    private static function sharedElsewhere(ProjectCalendarEvent $row): bool
    {
        return $row->google_event_id !== '' && ProjectCalendarEvent::where('google_event_id', $row->google_event_id)
            ->where('project_id', '!=', $row->project_id)->exists();
    }

    /** 控えを消す。ECSが作った予定はGoogleからも消す（つないだ手作りの予定・ほかの日もつないでいる1本は消さない）。 */
    private static function forget(string $token, ProjectCalendarEvent $row): void
    {
        if (! $row->linked && ! self::sharedElsewhere($row)) {
            try {
                Http::withToken($token)->delete(self::eventsUrl($row->calendar_id).'/'.rawurlencode($row->google_event_id));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $row->delete();
    }

    /** 比べる前にそろえる：全角の英数字→半角（ＫＢＣ→KBC）・半角カナ→全角・空白を外す（2026-12-22）。 */
    private static function squash(string $s): string
    {
        return (string) preg_replace('/[\s\x{3000}]+/u', '', mb_convert_kana($s, 'asKV', 'UTF-8'));
    }

    private static function errorText(int $status, string $kind): string
    {
        $where = self::KIND_LABELS[$kind] ?? $kind;

        return match (true) {
            $status === 403 => $where.'に書き込む権限がありません（Googleカレンダー側で、このカレンダーの「予定の変更」権限をもらってください）',
            $status === 404 => $where.'が見つかりません（設定画面のカレンダーIDを確かめてください）',
            default => $where.'に登録できませんでした（'.$status.'）',
        };
    }
}
