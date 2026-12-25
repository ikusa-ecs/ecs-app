<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectShare;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * 開催日が変わった・他の拠点にお願いした（外した）を、その拠点のアサイン担当にすぐ知らせる
 * （2026-12-24 説明会「日程変更と他拠点依頼は、アサイン担当に伝える」→ 2026-12-25 小沼さん「拠点ごとにすぐ送る」）。
 *
 * ・入口は Project と ProjectShare の保存イベント＝どの画面から変えても同じ。
 *   ⚠ お願いを ->where(...)->delete() でまとめて消すとイベントが出ない。->get()->each->delete() と書く。
 * ・1回の操作で変わったことは1通にまとめる（連日イベントも1通）。送るのは画面に返事を返したあと。
 * ・宛先（To）＝登録拠点と、お願いした（外した）拠点のアサイン担当。変えた本人は呼ばない。
 *   人は設定画面で選ぶ。選んでいなければ「新しい案件」の知らせで選んである人。
 * 送らないとき：
 *   ・部屋の番号が無い（共通の部屋には落とさない）
 *   ・まとめて取り込んだとき（CSV・アサイン表・毎朝の受信）・人の操作でない自動の処理
 *   ・下書きの案件（日別ボードに出ないので、受け取っても探せない）。確定したときに、付いているお願いを知らせる（2026-12-25 小沼さん）
 *   ・キャンセルの案件／開催日が過ぎた案件（昔の記録の直し）
 *   ・拠点をまたいで人を入れたときに自動で付く「ヘルプ」の印（お願いではなく記録）＝ quietly()
 * ⚠ 送れなくても案件の保存は止めない。
 */
final class ProjectChangeNotice
{
    /** まとめて取り込む入口（ここからの変更は知らせない）。 */
    private const BULK_PATHS = ['project-import', 'past-import', 'past-import/*', 'sheet-sync', 'sheet-inbox', 'sheet-inbox/*'];

    private const DRAFT = '下書き';

    /** @var array<string, array{0:?string, 1:?string}> 案件ID => [前の開催日, 新しい開催日] */
    private array $dates = [];

    /** @var array<string, array<string, array{0:?string, 1:?string}>> 案件ID => 拠点 => [前の区分, 新しい区分]（null＝お願いなし） */
    private array $shares = [];

    /** @var array<string, true> この操作で下書きから確定した案件（前の日付はだれにも知らせていない＝日付の変更は出さない） */
    private array $published = [];

    private ?Person $by = null;

    private bool $hooked = false;

    private bool $quiet = false;

    /** 案件が保存された（Project::updated）。 */
    public static function projectUpdated(Project $project): void
    {
        if ($project->wasChanged('status') && $project->getOriginal('status') === self::DRAFT) {
            app(self::class)->notePublished($project);
        }
        if (! $project->wasChanged('start_date')) {
            return;
        }
        $old = self::day($project->getOriginal('start_date'));
        $new = self::day($project->start_date);
        if ($old !== $new) {
            app(self::class)->noteDate((string) $project->id, $old, $new);
        }
    }

    /** お願いが付いた・区分が変わった・外れた（ProjectShare の created / updated / deleted）。 */
    public static function shareChanged(ProjectShare $share, ?string $old, ?string $new): void
    {
        if ($old !== $new) {
            app(self::class)->noteShare((string) $share->project_id, (string) $share->office, $old, $new);
        }
    }

    /** $fn の間の変更は知らせない（人のお願いではなく、記録として自動で付く印のとき）。 */
    public static function quietly(callable $fn): mixed
    {
        $me = app(self::class);
        $before = $me->quiet;
        $me->quiet = true;
        try {
            return $fn();
        } finally {
            $me->quiet = $before;
        }
    }

    /** 下書きから確定した＝下書きの間に付けたお願いを、いま付いたものとして覚える。 */
    private function notePublished(Project $project): void
    {
        if (! $this->hook()) {
            return;
        }
        $pid = (string) $project->id;
        $this->published[$pid] = true;
        foreach (ProjectShare::where('project_id', $pid)->pluck('kind', 'office') as $office => $kind) {
            $this->shares[$pid][$office] = [null, $kind];
        }
    }

    private function noteDate(string $pid, ?string $old, ?string $new): void
    {
        if ($this->hook()) {
            $this->dates[$pid] = [array_key_exists($pid, $this->dates) ? $this->dates[$pid][0] : $old, $new];
        }
    }

    private function noteShare(string $pid, string $office, ?string $old, ?string $new): void
    {
        if ($this->hook()) {
            $seen = $this->shares[$pid][$office] ?? null;
            $this->shares[$pid][$office] = [$seen === null ? $old : $seen[0], $new];
        }
    }

    /** 覚えてよいときだけ true。はじめの1回で「返事のあとに送る」を予約する。 */
    private function hook(): bool
    {
        $me = Auth::user();
        if ($this->quiet || ! $me instanceof Person || request()->is(...self::BULK_PATHS)) {
            return false;
        }
        $this->by = $me;
        if (! $this->hooked) {
            $this->hooked = true;
            app()->terminating(fn () => $this->flush());
        }

        return true;
    }

    /** 覚えた変更を送る。失敗しても例外は外へ出さない。 */
    public function flush(): void
    {
        [$dates, $shares, $by] = [array_diff_key($this->dates, $this->published), $this->shares, $this->by];
        $this->dates = $this->shares = $this->published = [];
        $this->by = null;
        $this->hooked = false;

        try {
            $room = ChatworkRooms::for(ChatworkRooms::PROJECT_CHANGE);
            $client = new ChatworkClient;
            if ($room === '' || ! $client->hasToken()) {
                return;
            }
            $groups = $this->collect($dates, $shares);
        } catch (\Throwable $e) {
            report($e);

            return;
        }
        foreach ($groups as $days) {
            try {
                $text = self::message($days, $by);
                if ($text !== null) {
                    $client->postMessage($room, $text);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * 連日イベントごとにまとめる。いまのDBと食い違うもの（保存が取り消された）・元に戻ったものは入れない。
     *
     * @return array<string, list<array{project:Project, date:?array, shares:array}>>
     */
    private function collect(array $dates, array $shares): array
    {
        $ids = array_map('strval', array_unique(array_merge(array_keys($dates), array_keys($shares))));
        $projects = Project::whereIn('id', $ids)->orderBy('start_date')->orderBy('id')->get();
        $now = ProjectShare::whereIn('project_id', $ids)->get()->groupBy('project_id');
        $today = Carbon::now('Asia/Tokyo')->toDateString();

        $groups = [];
        foreach ($projects as $p) {
            $pid = (string) $p->id;
            $current = self::day($p->start_date);
            $date = $dates[$pid] ?? null;
            if ($date !== null && ($date[0] === $date[1] || $date[1] !== $current)) {
                $date = null;
            }
            $kinds = ($now[$pid] ?? collect())->pluck('kind', 'office');
            $asks = array_filter(
                $shares[$pid] ?? [],
                fn (array $v, $office) => $v[0] !== $v[1] && $v[1] === ($kinds[$office] ?? null),
                ARRAY_FILTER_USE_BOTH
            );
            // 前の日付も今の日付も過ぎている＝昔の記録の直し
            $latest = max($current ?? '9999-12-31', $date[0] ?? '');
            if ($p->is_cancelled || $p->status === self::DRAFT || ($date === null && $asks === []) || $latest < $today) {
                continue;
            }
            $groups[ProjectSeries::rootId($p)][] = ['project' => $p, 'date' => $date, 'shares' => $asks];
        }

        return $groups;
    }

    /** 1通ぶんの文。知らせる相手が変えた本人だけなら null（送らない）。 */
    private static function message(array $days, ?Person $by): ?string
    {
        $first = $days[0]['project'];
        $offices = [];
        $dateLines = [];
        $askLines = [];
        foreach ($days as $d) {
            $p = $d['project'];
            $offices[] = trim((string) $p->office) ?: OfficeScope::DEFAULT_OFFICE;
            if ($d['date'] !== null) {
                $dateLines[] = '開催日：'.MyNotify::dateText($d['date'][0]).' → '.MyNotify::dateText($d['date'][1]);
                // 日程が動いたら、もうお願いしてある拠点にも知らせる
                array_push($offices, ...$p->shares()->pluck('office')->all());
            }
            foreach ($d['shares'] as $office => [$old, $new]) {
                $offices[] = (string) $office;
                $askLines[] = match (true) {
                    $old === null => $office.'に「'.$new.'」をお願い',
                    $new === null => $office.'への「'.$old.'」のお願いを取りやめ',
                    default => $office.'へのお願いを変更：'.$old.' → '.$new,
                };
            }
        }

        $byOffice = collect(array_unique($offices))->map(fn ($o) => self::people((string) $o));
        $others = $byOffice->flatten(1)->unique('id')->reject(fn (Person $x) => $by && (string) $x->id === (string) $by->id);
        // ⚠ 担当を選んでいない拠点が混ざるときは、To なしでも送る（だれにも届かないまま消えないように）。
        if ($others->isEmpty() && $byOffice->every(fn ($list) => $list->isNotEmpty())) {
            return null;
        }

        $lines = array_merge(array_values(array_unique($dateLines)), array_values(array_unique($askLines)));
        $info = MyNotify::projectLines($first);
        if ($dateLines !== []) {
            array_shift($info);   // 開催日は上に「前 → 後」で出している
        } elseif (count($days) > 1) {
            $info[0] .= '〜'.MyNotify::dateText(end($days)['project']->start_date).'（'.count($days).'日分）';
        }
        $url = array_pop($info);
        $lines = array_merge($lines, $info);
        if ($by) {
            $lines[] = '変えた人：'.$by->name;
        }
        $lines[] = $url;

        $title = match (true) {
            $askLines === [] => '📅 開催日が変わりました',
            $dateLines === [] => '🤝 他の拠点へのお願いが変わりました',
            default => '📅 開催日と、他の拠点へのお願いが変わりました',
        };
        $head = $others->map(fn (Person $x) => '[To:'.trim((string) $x->chatwork_id).']'.$x->name.'さん')->implode('');

        return ($head === '' ? '' : $head."\n")
            .'[info][title]'.$title.'（'.(trim((string) $first->office) ?: OfficeScope::DEFAULT_OFFICE).'の案件）[/title]'.implode("\n", $lines).'[/info]';
    }

    /**
     * その拠点のアサイン担当。この知らせで選んだ人 → 無ければ「新しい案件」で選んである人。
     *
     * @return \Illuminate\Support\Collection<int, Person>
     */
    private static function people(string $office): \Illuminate\Support\Collection
    {
        foreach ([ChatworkRooms::PROJECT_CHANGE, ChatworkRooms::NEW_PROJECT] as $kind) {
            // 東北は東京の一部（OfficeScope::INCLUDES）。東北の人を選んでいなければ東京の人へ。
            $key = ChatworkMentions::kindFor($kind, $office);
            if ($key === $kind) {
                $key = ChatworkMentions::kindFor($kind, OfficeScope::groupOf($office));
            }
            $found = ChatworkMentions::chosenWithId($key);
            if ($found->isNotEmpty()) {
                return $found;
            }
        }

        return collect();
    }

    private static function day($value): ?string
    {
        return $value ? Carbon::parse($value)->toDateString() : null;
    }
}
