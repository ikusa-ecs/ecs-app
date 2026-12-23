<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * マイページの「通知設定」スイッチ3つを、チャットワークの「ECS連絡」の部屋へ送る共通部品（2026-12-22 小沼さん）。
 *
 * 小沼さんの決め：
 *   ・送る部屋＝ECS連絡用（共通の部屋＝ChatworkRooms::COMMON。レンタカーの知らせと同じ）
 *   ・スイッチを**オンにした人だけ** To（メンション）を付ける。オンの人が1人もいなければ送らない
 *   ・アサイン確定／締切が近い＝その案件の D だけ。
 * 使う場所：AssignConfirmNotice（アサイン確定）／EntryDeadlineNotice（締切の当日の朝）。
 * ⚠ 新人の初回フォロー所感は 2026-12-23 にスイッチから外した（宛先は設定画面のメンション・正本 FirstFollow）。
 *   FOLLOW のキーは、前に保存した人の notify_settings に残っているだけ（読まない）。
 * ⚠ 送れなくても保存は止めない（知らせは補助）。失敗はログに残すだけ。
 */
final class MyNotify
{
    public const FOLLOW = 'follow';

    public const ASSIGN = 'assign';

    public const DEADLINE = 'deadline';

    /** その人のスイッチが入っているか（未設定＝切）。 */
    public static function isOn(?Person $person, string $key): bool
    {
        if (! $person) {
            return false;
        }
        $s = is_array($person->notify_settings) ? $person->notify_settings : [];

        return (bool) ($s[$key] ?? false);
    }

    /**
     * 宛先の行（[To:番号]名前さん）。スイッチが切の人・チャットワークの番号が無い人は外す。
     *
     * @param  iterable<Person>  $people
     */
    public static function toLines(iterable $people, string $key): string
    {
        $lines = [];
        $seen = [];
        foreach ($people as $p) {
            $cw = trim((string) ($p->chatwork_id ?? ''));
            if ($cw === '' || isset($seen[$cw]) || ! self::isOn($p, $key)) {
                continue;
            }
            $seen[$cw] = true;
            $lines[] = '[To:'.$cw.']'.$p->name.'さん';
        }

        return implode("\n", $lines);
    }

    /** スイッチがオンの人みんな（新人フォロー所感の宛先）。 */
    public static function subscribers(string $key): Collection
    {
        return Person::query()->whereNotNull('notify_settings')->whereNotNull('chatwork_id')
            ->get()->filter(fn (Person $p) => self::isOn($p, $key))->values();
    }

    /**
     * その案件の D（D決めの assignments role='D' と、古い列 director_id の写しの両方を見る）。
     * ⚠ D の正本は assignments（DirectorSync）。写しだけの古い案件もあるので両方合わせる。
     */
    public static function directorsOf(Project $project): Collection
    {
        $ids = Assignment::where('project_id', (string) $project->id)
            ->where('role', 'D')->where('status', '!=', 'キャンセル')
            ->pluck('staff_id')->map(fn ($v) => (string) $v)->all();
        if (trim((string) $project->director_id) !== '') {
            $ids[] = (string) $project->director_id;
        }
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids === [] ? collect() : Person::whereIn('id', $ids)->get();
    }

    /**
     * ECS連絡の部屋へ送る。宛先の行が空なら送らない。
     *
     * @return bool 送れたか
     */
    public static function post(string $toLines, string $body): bool
    {
        if (trim($toLines) === '') {
            return false;
        }
        try {
            $room = ChatworkRooms::for(ChatworkRooms::COMMON);
            $client = new ChatworkClient;
            if ($room === '' || ! $client->hasToken()) {
                return false;
            }
            $client->postMessage($room, $toLines."\n".$body);

            return true;
        } catch (\Throwable $e) {
            Log::warning('通知設定の知らせを送れませんでした: '.$e->getMessage());

            return false;
        }
    }

    /** 「開催日：2027/1/20（水）」の日付部分。 */
    public static function dateText($date): string
    {
        if (! $date) {
            return '未定';
        }
        try {
            $d = Carbon::parse($date);
        } catch (\Throwable $e) {
            return (string) $date;
        }
        $wd = ['日', '月', '火', '水', '木', '金', '土'][$d->dayOfWeek];

        return $d->format('Y/n/j').'（'.$wd.'）';
    }

    /** 案件の基本の行（開催日・案件名・企業名様・URL）。 */
    public static function projectLines(Project $project): array
    {
        $lines = [
            '開催日：'.self::dateText($project->start_date),
            '案件名：'.((string) $project->project_name ?: '（未入力）'),
        ];
        $client = ProjectFieldLabels::display('client', $project->client);
        if ($client !== '（空）') {
            $lines[] = 'クライアント：'.ClientName::withSama($client);
        }
        $lines[] = url('/project-form?project='.urlencode((string) $project->id));

        return $lines;
    }
}
