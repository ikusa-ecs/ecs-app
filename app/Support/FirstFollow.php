<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 新人スタッフの初回フォロー所感（設計書 F-014）。
 *
 * 流れ（2026-12-23 小沼さん「おすすめの形で作り直して」＝Googleフォームのような形）：
 *   ① お願い：開催日の翌朝9時、新人スタッフが初めて入った案件ごとに、ECS連絡の部屋へ「様子を教えてください」を送る。
 *      To＝その案件の D（チャットワークIDがある人）。D がいなくても To なしで送る（埋もれないように）。同じ案件には1回だけ。
 *   ② 入力：お願いに付いたURL（/first-follow/{案件ID}）の画面で、新人ひとりずつ書いて保存（社員以上ならだれでも・書き直しOK）。
 *   ③ 人に残す：スタッフ名簿の詳細に「初回フォロー所感」として出る（社員以上だけ見られる画面）。
 *   ④ 知らせ：保存したら ECS連絡の部屋へ。To＝設定画面「チャットワークの送り先」→「新人の初回フォロー所感」で選んだ人（アサイン担当）。
 *
 * 新人スタッフ＝スタッフ（people.role='staff'）で、**この案件が初めての「確定」アサイン**の人
 *   （これより前の日に、キャンセルでない案件の確定アサインが1つも無い）。お試しスタッフは除く。
 * （2026-12-22 版はマイページで書く・通知スイッチがオンの人に To だった。スイッチは 12/23 に外した）
 */
final class FirstFollow
{
    /** マイページに「まだ書いていない案件」を出す期間（開催日が今日から何日前まで）。 */
    public const DAYS_BACK = 14;

    /** お願いを送った印（settings のキーの頭＋案件ID）。 */
    public const REQUESTED_KEY = 'first_follow_requested:';

    public static function ready(): bool
    {
        return Schema::hasTable('first_follow_notes');
    }

    /**
     * 案件ごとの新人スタッフ。
     *
     * @param  Collection<int, Project>  $projects
     * @return array<string, list<Person>> [案件ID => 新人]
     */
    public static function newcomers(Collection $projects): array
    {
        if ($projects->isEmpty()) {
            return [];
        }
        $byId = $projects->keyBy(fn ($p) => (string) $p->id);
        $rows = Assignment::real()->whereIn('project_id', $byId->keys()->all())->where('status', '確定')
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
        $people = Person::whereIn('id', $rows->pluck('staff_id')->unique())->get()->keyBy(fn ($p) => (string) $p->id);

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
            $out[$pid][] = $s;
        }

        return $out;
    }

    /** その案件の所感（[スタッフID => 行]）。 */
    public static function notesOf(string $projectId): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        return DB::table('first_follow_notes')->where('project_id', $projectId)->get()
            ->keyBy(fn ($n) => (string) $n->staff_id);
    }

    // ── ① お願い（開催日の翌朝9時）──────────────────────────────

    /**
     * 昨日が開催日で新人がいた案件ごとに、ECS連絡の部屋へお願いを送る。
     *
     * @return int 送った案件の数
     */
    public static function sendRequests(?Carbon $now = null): int
    {
        if (! self::ready()) {
            return 0;
        }
        // 昨日の案件が中心。送れなかった日（トークン切れ・サーバー停止など）の取りこぼしを拾うため、3日前までさかのぼる
        //   （同じ案件には REQUESTED_KEY の印で2回送らない・2026-12-23）。
        $base = ($now ?? Carbon::now('Asia/Tokyo'))->copy()->startOfDay();
        $projects = Project::notCancelled()
            ->whereDate('start_date', '>=', $base->copy()->subDays(3)->toDateString())
            ->whereDate('start_date', '<=', $base->copy()->subDay()->toDateString())
            ->orderBy('start_date')->get();
        $sent = 0;
        foreach (self::newcomers($projects) as $pid => $rookies) {
            $key = self::REQUESTED_KEY.$pid;
            if ((string) Setting::get($key, '') !== '') {
                continue;   // もう送った
            }
            $project = $projects->first(fn ($p) => (string) $p->id === (string) $pid);
            $ds = MyNotify::directorsOf($project)->filter(fn ($d) => trim((string) $d->chatwork_id) !== '')->values();
            $to = $ds->map(fn ($d) => '[To:'.trim((string) $d->chatwork_id).']'.$d->name.'さん')->implode("\n");
            if (self::post(ChatworkRooms::COMMON, $to, self::requestBody($project, $rookies, $ds->isEmpty()))) {
                // ⚠ 送れたときだけ印を付ける（トークンが無い・部屋が無いときは、同じ日にもう一度動けば送る）。
                Setting::put($key, now()->toDateTimeString());
                $sent++;
            }
        }

        return $sent;
    }

    /** @param  list<Person>  $rookies */
    public static function requestBody(Project $project, array $rookies, bool $noDirector): string
    {
        $names = implode('・', array_map(fn ($s) => $s->name.'さん', $rookies));
        $lines = MyNotify::projectLines($project);
        array_pop($lines);   // 案件編集のURLは使わない（入力の画面のURLに替える）
        array_unshift($lines, '新人の'.$names.'が初めて入った案件です。様子を教えてください（よかったこと・気になったこと）。', '');
        if ($noDirector) {
            $lines[] = '※ この案件はDが未定か、Dのチャットワークが名簿に無いため、To なしで送っています。入っていた社員の方がご記入ください。';
        }
        $lines[] = '入力はこちら：'.self::pageUrl((string) $project->id);

        return '[info][title]🌱 新人スタッフの初回フォロー所感をお願いします[/title]'.implode("\n", $lines).'[/info]';
    }

    public static function pageUrl(string $projectId): string
    {
        return url('/first-follow/'.rawurlencode($projectId));
    }

    // ── ② 入力・④ 知らせ ──────────────────────────────

    /**
     * 所感を保存して、ECS連絡の部屋へ知らせる。新人でない人のぶん・空の欄・前と同じ文は飛ばす。
     *
     * @param  array<string, string>  $notes  [スタッフID => 所感]
     * @return array{saved: int, sent: bool}
     */
    public static function save(Person $me, Project $project, array $notes): array
    {
        $pid = (string) $project->id;
        $rookies = collect(self::newcomers(collect([$project]))[$pid] ?? [])->keyBy(fn ($s) => (string) $s->id);
        $old = self::notesOf($pid);
        $done = [];   // [[新人, 所感, 書き直しか]]
        foreach ($notes as $sid => $text) {
            $sid = (string) $sid;
            $text = trim((string) $text);
            $s = $rookies[$sid] ?? null;
            if (! $s || $text === '' || ($old[$sid]->note ?? null) === $text) {
                continue;
            }
            $rewrite = isset($old[$sid]);
            DB::table('first_follow_notes')->updateOrInsert(
                ['project_id' => $pid, 'staff_id' => $sid],
                ['note' => $text, 'written_by' => (string) $me->id, 'shared_at' => now(), 'updated_at' => now()]
                    + ($rewrite ? [] : ['created_at' => now()])
            );
            $done[] = [$s, $text, $rewrite];
        }
        if ($done === []) {
            return ['saved' => 0, 'sent' => false];
        }

        $sent = false;
        try {
            $sent = self::post(ChatworkRooms::FIRST_FOLLOW,
                trim(ChatworkMentions::head(ChatworkRooms::FIRST_FOLLOW)),
                self::sharedBody($project, (string) $me->name, $done));
        } catch (\Throwable $e) {
            report($e);
        }

        return ['saved' => count($done), 'sent' => $sent];
    }

    /** @param  list<array{0: Person, 1: string, 2: bool}>  $done */
    public static function sharedBody(Project $project, string $writer, array $done): string
    {
        $lines = MyNotify::projectLines($project);
        array_pop($lines);
        $lines[] = '書いた人：'.$writer;
        foreach ($done as [$s, $text, $rewrite]) {
            $lines[] = '';
            $lines[] = '■ '.$s->name.'さん（初めての案件）'.($rewrite ? '（書き直し）' : '');
            $lines[] = $text;
        }
        $lines[] = '';
        $lines[] = '見る・書き足す：'.self::pageUrl((string) $project->id);

        return '[info][title]🌱 新人スタッフの初回フォロー所感が届きました[/title]'.implode("\n", $lines).'[/info]';
    }

    /** チャットワークへ送る。宛先が空でも送る（To なし）。送れたら true。 */
    private static function post(string $kind, string $toLines, string $body): bool
    {
        try {
            $room = ChatworkRooms::for($kind);
            $client = new ChatworkClient;
            if ($room === '' || ! $client->hasToken()) {
                return false;
            }
            $client->postMessage($room, trim($toLines) === '' ? $body : trim($toLines)."\n".$body);

            return true;
        } catch (\Throwable $e) {
            Log::warning('新人の初回フォロー所感の知らせを送れませんでした: '.$e->getMessage());

            return false;
        }
    }

    // ── マイページ・名簿 ──────────────────────────────

    /**
     * マイページに出す「まだ書いていない」案件（自分が入っている・または D の案件・開催日が今日〜14日前）。
     *
     * @return list<array{project: Project, rookies: list<Person>, written: int}>
     */
    public static function pendingFor(?Person $me, ?Carbon $today = null): array
    {
        if (! $me || ! self::ready()) {
            return [];
        }
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $mine = Assignment::where('staff_id', (string) $me->id)->where('status', '!=', 'キャンセル')
            ->pluck('project_id')->map(fn ($v) => (string) $v)->all();
        $projects = Project::notCancelled()
            ->where(fn ($q) => $q->whereIn('id', $mine)->orWhere('director_id', (string) $me->id))
            ->whereDate('start_date', '>=', $today->copy()->subDays(self::DAYS_BACK)->toDateString())
            ->whereDate('start_date', '<=', $today->toDateString())
            ->orderBy('start_date')->get();
        $map = self::newcomers($projects);
        if ($map === []) {
            return [];
        }
        $written = DB::table('first_follow_notes')->whereIn('project_id', array_keys($map))->get()
            ->groupBy('project_id')->map(fn ($g) => $g->pluck('staff_id')->map(fn ($v) => (string) $v)->all());

        $out = [];
        foreach ($projects as $p) {
            $rookies = $map[(string) $p->id] ?? [];
            if ($rookies === []) {
                continue;
            }
            $w = $written[(string) $p->id] ?? [];
            $n = count(array_filter($rookies, fn ($s) => in_array((string) $s->id, $w, true)));
            if ($n < count($rookies)) {
                $out[] = ['project' => $p, 'rookies' => $rookies, 'written' => $n];
            }
        }

        return $out;
    }

    /**
     * スタッフ名簿の詳細に出す所感（[スタッフID => [{date, project, writer, at, note}]]）。
     *
     * @param  list<string>  $staffIds
     */
    public static function notesByStaff(array $staffIds): array
    {
        if (! self::ready() || $staffIds === []) {
            return [];
        }
        $rows = DB::table('first_follow_notes')->whereIn('staff_id', $staffIds)->orderByDesc('updated_at')->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $projects = Project::whereIn('id', $rows->pluck('project_id')->unique())->get()->keyBy(fn ($p) => (string) $p->id);
        $writers = Person::whereIn('id', $rows->pluck('written_by')->filter()->unique())->pluck('name', 'id');

        $out = [];
        foreach ($rows as $r) {
            $p = $projects[(string) $r->project_id] ?? null;
            $out[(string) $r->staff_id][] = [
                'date' => $p ? (string) optional($p->start_date)->format('Y/n/j') : '',
                'project' => $p ? (string) $p->project_name : '（消えた案件）',
                'projectId' => (string) $r->project_id,
                'writer' => (string) ($writers[$r->written_by] ?? ''),
                'at' => $r->shared_at ? Carbon::parse($r->shared_at)->timezone('Asia/Tokyo')->format('Y/n/j H:i') : '',
                'note' => (string) $r->note,
            ];
        }

        return $out;
    }
}
