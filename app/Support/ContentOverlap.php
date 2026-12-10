<?php

namespace App\Support;

use App\Models\Project;
use App\Support\ClientName;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 「コンテンツのかぶり」の判定の正本（2026-12-10 小沼さん）。
 *
 * 同じコンテンツ（謎解きキット等の道具）を使う案件が近い日に重なると、道具の取り合いになる。
 * それを月ごとに一目で分かるようにするための計算をここ1か所に置く（画面 /content-overlap）。
 *
 * 【かぶりの決め】
 *  ・同じコンテンツ（＝同じ「なかま」）を使う案件どうしの日付の差が「幅−1日」以内ならかぶり。
 *    標準の幅は5日（＝差が4日以内。例 12/14 と 12/18 はかぶり、12/14 と 12/19 はかぶらない）。
 *    キットの移動・準備の時間を見るため。「同じ日だけ」に切り替えると幅1日（＝差0日）。
 *  ・まとまりは「鎖つなぎ」：日付順に並べて、前の案件との差が幅以内なら同じまとまりに入れる。
 *  ・判定はコンテンツID（content_ids）で行う。IDが無い案件は、名前（ProjectContentName::names）を
 *    コンテンツ台帳の名前に合わせてIDにする。台帳に無い名前は名前どうしで合わせる（空白は無視）。
 *  ・同じ道具を使うコンテンツは GROUPS で「なかま」にまとめて1つとして数える。
 *  ・連日イベント（parent_project_id）は日ごとに1件として並べるが、**同じイベントの日どうしはかぶりにしない**
 *    （同じキットを続けて使うだけなので）。かぶりは「ちがうイベントが2つ以上」のときだけ。
 *  ・拠点は「運営する拠点」＝巻き取りがあれば巻き取った拠点、無ければ登録した拠点（空は東京）。
 *    拠点内＝その拠点の案件どうしでかぶり／他拠点とも＝ほかの拠点の案件とも幅以内で重なる。
 */
final class ContentOverlap
{
    /** 標準の幅（日数）。⚠ 変えるならここ1か所。5＝差が4日以内ならかぶり。 */
    public const DEFAULT_DAYS = 5;

    /** 「同じ日だけ」の幅。 */
    public const SAME_DAY = 1;

    /**
     * 同じ道具を使う「なかま」。ここに入れたコンテンツは、別々の名前でも同じものとして数える。
     * ⚠ 組を足すときはここに1行。CT-140 防災運動会も入れる（小沼さん 2026-12-10）。
     */
    public const GROUPS = [
        '運動会' => ['label' => '運動会（NEW・戦国・防災ふくむ）', 'ids' => ['CT-001', 'CT-102', 'CT-129', 'CT-140']],
    ];

    /** 月のはじめ・終わりをまたぐかぶりも拾うため、前後に読む日数。 */
    public const MARGIN_DAYS = 14;

    /** 幅の指定（URLの ?span=）を日数に直す。知らない値は標準。 */
    public static function days(?string $span): int
    {
        return (string) $span === '1' ? self::SAME_DAY : self::DEFAULT_DAYS;
    }

    /** 名前どうしを合わせるときの形（前後と途中の空白を無視）。 */
    public static function normName(string $name): string
    {
        return preg_replace('/[\s\x{3000}]+/u', '', trim($name)) ?? trim($name);
    }

    /** そのコンテンツIDが入っている「なかま」のキー（無ければ null）。 */
    public static function groupOf(string $id): ?string
    {
        foreach (self::GROUPS as $key => $g) {
            if (in_array($id, $g['ids'], true)) {
                return $key;
            }
        }

        return null;
    }

    /** 案件を運営する拠点（巻き取りがあれば巻き取った拠点・無ければ登録した拠点・空は東京）。 */
    public static function operatingOffice(Project $p): string
    {
        $takeover = $p->relationLoaded('shares')
            ? $p->shares->firstWhere('kind', '巻き取り')
            : $p->shares()->where('kind', '巻き取り')->first();
        $office = $takeover ? trim((string) $takeover->office) : '';

        return $office !== '' ? $office : (trim((string) ($p->office ?? '')) ?: OfficeScope::DEFAULT_OFFICE);
    }

    /**
     * 案件が使うコンテンツを「かぶりを見るキー」にする。
     *
     * @param  Collection  $master    コンテンツID → 名前（台帳）
     * @param  array<string,string>  $nameToId  名前（normName）→ コンテンツID
     * @return array<int, array{key:string,label:string,name:string}>
     */
    public static function keysOf(Project $p, Collection $master, array $nameToId): array
    {
        $out = [];
        $add = function (?string $id, string $name) use (&$out, $master) {
            if ($id !== null && $id !== '') {
                $g = self::groupOf($id);
                $key = $g !== null ? 'g:'.$g : 'id:'.$id;
                $label = $g !== null ? self::GROUPS[$g]['label'] : (string) ($master[$id] ?? $name);
                $actual = (string) ($master[$id] ?? $name);
            } else {
                $key = 'name:'.self::normName($name);
                $label = $name;
                $actual = $name;
            }
            if ($actual === '' || isset($out[$key])) {
                return;
            }
            $out[$key] = ['key' => $key, 'label' => $label, 'name' => $actual];
        };

        $ids = is_array($p->content_ids) ? array_values(array_filter(array_map('strval', $p->content_ids))) : [];
        if ($ids) {
            foreach ($ids as $id) {
                $add($id, (string) ($master[$id] ?? $id));
            }
        } else {
            // IDが無い古い案件・単発コンテンツ：名前を台帳に合わせてIDにする（合わなければ名前のまま）。
            foreach (ProjectContentName::names($p, $master) as $name) {
                $add($nameToId[self::normName($name)] ?? null, $name);
            }
        }

        return array_values($out);
    }

    /**
     * かぶりを計算する。
     *
     * @param  Collection<int, Project>  $projects  対象の案件（全拠点ぶん・月の前後も含めて渡す）
     * @param  int  $days  幅（DEFAULT_DAYS か SAME_DAY）
     * @param  string|null  $scope  見ている拠点（null＝全拠点＝拠点ごとにまとめる）
     * @param  string  $ym  表示する月（YYYY-MM）。その月に自拠点の案件があるまとまりだけ出す。
     * @param  Collection  $master  コンテンツID → 名前
     * @param  array<int,string>  $officeOrder  拠点の並び順
     * @return array<int, array{office:string, groups:array}>  拠点ごとのかぶり
     */
    public static function compute(Collection $projects, int $days, ?string $scope, string $ym, Collection $master, array $officeOrder = []): array
    {
        $gap = max(0, $days - 1);
        $nameToId = [];
        foreach ($master as $id => $name) {
            $nameToId[self::normName((string) $name)] ??= (string) $id;
        }

        // キーごとに「1案件1行」を集める。
        $byKey = [];
        $labels = [];
        foreach ($projects as $p) {
            try {
                if (! $p->start_date) {
                    continue;
                }
                $date = Carbon::parse($p->start_date)->startOfDay();
                $office = self::operatingOffice($p);
                $keys = self::keysOf($p, $master, $nameToId);
                $allNames = array_column($keys, 'name');
                foreach ($keys as $k) {
                    $labels[$k['key']] ??= $k['label'];
                    $byKey[$k['key']][] = [
                        'id' => (string) $p->id,
                        // かぶりは「ちがう会社の案件どうし」だけ数える（小沼さん 12/10「同じ会社さんで同じコンテンツのみなら表示しなくていい」）。
                        // 会社名が空なら、これまでどおりイベント（連日は親）単位。
                        'root' => ($cl = ClientName::normalize((string) ($p->client ?? ''))) !== null && $cl !== ''
                            ? 'client:' . $cl
                            : 'event:' . ($p->parent_project_id ?: $p->id),
                        'date' => $date,
                        'ymd' => $date->format('Y-m-d'),
                        'office' => $office,
                        'name' => $k['name'],
                        'client' => (string) ($p->client ?? ''),
                        'title' => (string) ($p->project_name ?? ''),
                        // D・人数・チーム数も出す（小沼さん 12/10）。
                        // その案件のほかのコンテンツ（主のコンテンツが分かるように。例：あそ研とセットの謎）（小沼さん 12/10）。
                        'others' => array_values(array_filter($allNames, fn ($n) => $n !== $k['name'])),
                        'director' => (string) ($p->director?->name ?? ''),
                        'sd' => (string) ($p->subDirector?->name ?? ''),   // SDがいるときだけ画面に出す（小沼さん 12/10）
                        'guests' => $p->guest_count !== null ? (string) $p->guest_count : '',
                        'teams' => $p->team_count !== null ? (string) $p->team_count : '',
                    ];
                }
            } catch (\Throwable $e) {
                report($e);   // 1件こわれていても画面ぜんぶは止めない
            }
        }

        // 鎖つなぎでまとまりを作る（$items は日付順）。
        $chain = function (array $items) use ($gap): array {
            $comps = [];
            $cur = [];
            $prev = null;
            foreach ($items as $it) {
                if ($prev !== null && $prev->diffInDays($it['date'], true) > $gap) {
                    $comps[] = $cur;
                    $cur = [];
                }
                $cur[] = $it;
                $prev = $it['date'];
            }
            if ($cur) {
                $comps[] = $cur;
            }

            return $comps;
        };
        $roots = fn (array $items) => count(array_unique(array_column($items, 'root')));
        $sortItems = function (array &$items) {
            usort($items, fn ($a, $b) => [$a['ymd'], $a['id']] <=> [$b['ymd'], $b['id']]);
        };

        $result = [];   // office => groups
        foreach ($byKey as $key => $items) {
            $sortItems($items);
            foreach ($chain($items) as $comp) {
                if ($roots($comp) < 2) {
                    continue;
                }
                $offices = array_values(array_unique(array_column($comp, 'office')));
                foreach ($offices as $office) {
                    if ($scope !== null && $office !== $scope) {
                        continue;
                    }
                    $own = array_values(array_filter($comp, fn ($i) => $i['office'] === $office));
                    $ownRoots = array_unique(array_column($own, 'root'));
                    // その月に自拠点の案件が無いまとまりは出さない。
                    if (! array_filter($own, fn ($i) => substr($i['ymd'], 0, 7) === $ym)) {
                        continue;
                    }
                    // 拠点内：自拠点の案件だけで鎖をつないで、ちがうイベントが2つ以上のまとまりがあるか。
                    $inner = false;
                    foreach ($chain($own) as $oc) {
                        if ($roots($oc) >= 2) {
                            $inner = true;
                            break;
                        }
                    }
                    // 他拠点とも：ほかの拠点の案件で、自拠点のどれかと幅以内のもの（同じイベントは除く）。
                    $others = array_values(array_filter($comp, function ($i) use ($office, $own, $ownRoots, $gap) {
                        if ($i['office'] === $office || in_array($i['root'], $ownRoots, true)) {
                            return false;
                        }
                        foreach ($own as $o) {
                            if ($o['date']->diffInDays($i['date'], true) <= $gap) {
                                return true;
                            }
                        }

                        return false;
                    }));
                    $cross = (bool) $others;
                    if (! $inner && ! $cross) {
                        continue;
                    }
                    $shown = array_merge(
                        array_map(fn ($i) => $i + ['own' => true], $own),
                        array_map(fn ($i) => $i + ['own' => false], $others)
                    );
                    $sortItems($shown);
                    $result[$office][] = [
                        'key' => $key,
                        'label' => $labels[$key] ?? $key,
                        'from' => $shown[0]['ymd'],
                        'to' => end($shown)['ymd'],
                        'inner' => $inner,
                        'cross' => $cross,
                        'count' => count($shown),
                        'items' => array_map(fn ($i) => array_diff_key($i, ['date' => 1]), $shown),
                    ];
                }
            }
        }

        // 並び：拠点は officeOrder の順（無い拠点は後ろ）・まとまりは始まりの日→名前の順。
        $sections = [];
        foreach ($result as $office => $groups) {
            usort($groups, fn ($a, $b) => [$a['from'], $a['label']] <=> [$b['from'], $b['label']]);
            $sections[] = ['office' => (string) $office, 'groups' => $groups];
        }
        usort($sections, function ($a, $b) use ($officeOrder) {
            $ia = array_search($a['office'], $officeOrder, true);
            $ib = array_search($b['office'], $officeOrder, true);

            return [$ia === false ? 999 : $ia, $a['office']] <=> [$ib === false ? 999 : $ib, $b['office']];
        });

        return $sections;
    }
}
