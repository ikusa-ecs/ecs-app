<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * 「同じ日・同じ会社の案件が、もうあります」を探す正本（2026-12-25 小沼さん・🐞#21）。
 *
 * きっかけ＝Salesforceから登録した案件を、別の人が手でもう一度登録して二重になった。
 * ⚠ 止めずに知らせるだけ。同じ会社が同じ日に2つ頼むことは本当にあるため。
 * ⚠ 会社名の見比べ方は ProjectEventCalendar::clientKey（「様」「株式会社」・全角半角・かっこ書きのちがいを外す）。
 */
final class DuplicateProjects
{
    /**
     * @param  array<int, mixed>  $dates  開催日（Y-m-d）。読めないものは無視する
     * @param  string|null  $relatedTo  この案件と同じイベント（本番・設営・リハ・連日）は出さない
     * @return Collection<int, Project>
     */
    public static function find(array $dates, ?string $client, ?string $relatedTo = null): Collection
    {
        $dates = array_slice(array_values(array_unique(array_filter(
            array_map(fn ($d) => is_string($d) ? trim($d) : '', $dates),
            fn ($d) => preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $d) === 1,
        ))), 0, 31);
        if ($dates === [] || ClientName::isUnknown($client)) {
            return collect();
        }
        $key = ProjectEventCalendar::clientKey((string) $client);
        if ($key === '') {
            return collect();
        }

        $root = null;
        if ($relatedTo !== null && $relatedTo !== '') {
            $root = Project::whereKey($relatedTo)->value('parent_project_id') ?: $relatedTo;
        }

        return Project::query()->notCancelled()
            ->where(function ($q) use ($dates) {
                foreach ($dates as $d) {
                    $q->orWhereDate('start_date', $d);
                }
            })
            ->whereNotNull('client')
            ->orderBy('start_date')->orderBy('id')->get()
            ->filter(fn (Project $p) => ProjectEventCalendar::clientKey((string) $p->client) === $key)
            ->reject(fn (Project $p) => $root !== null && ((string) $p->id === $root || (string) $p->parent_project_id === $root))
            ->values();
    }

    /** 画面に出す1行。「1/20 水合戦（東京・P-2027-0001）」 */
    public static function label(Project $p): string
    {
        $draft = $p->status === '下書き' ? '・下書き' : '';

        return $p->start_date->format('n/j').' '.ProjectContentName::of($p).'（'.EventCalendarTitle::office($p).'・'.$p->id.$draft.'）';
    }

    /**
     * Salesforce受信箱のカードの注意書きに足す（取り込み待ちの商談だけ）。
     *
     * @param  array<string, mixed>|null  $preview
     * @return array<string, mixed>|null
     */
    public static function addToSfCard(\App\Models\SfInboxItem $item, ?array $preview): ?array
    {
        if ($preview === null || ! SfInboxDraft::isOpen($item) || empty($preview['date'])) {
            return $preview;
        }
        $same = self::find([(string) $preview['date']], $preview['client'] ?? null);
        if ($same->isNotEmpty()) {
            array_unshift($preview['warnings'], '⚠ 同じ日・同じ会社の案件が、もうECSにあります：'
                .$same->take(3)->map(fn (Project $p) => self::label($p))->implode('、')
                .($same->count() > 3 ? ' ほか'.($same->count() - 3).'件' : '').'。二重の登録でないか確かめてください。');
        }

        return $preview;
    }
}
