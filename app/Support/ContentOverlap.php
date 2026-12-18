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
 *    ⚠ 拠点をしぼったときは「拠点内」だけ出す。「他拠点とも」は全拠点で見たときだけ（2026-12-18 小沼さん）。
 *
 * 【物品のかぶり（別のコンテンツ）】2026-12-14 小沼さん
 *  ・ちがうコンテンツでも、物品マスタ（GoodsMaster）でしぼった物品が1つ以上同じなら、その2つのコンテンツの組で同じように見る
 *    （幅・拠点・同じ会社どうしは出さない、の決めは上と同じ）。カードは kind=goods・かぶる物品名は goods。
 *  ・同じコンテンツ（なかま）を使う案件どうしは上のカードで出ているので、物品のほうでは数えない。
 */
final class ContentOverlap
{
    /** 標準の幅（日数）。⚠ 変えるならここ1か所。5＝差が4日以内ならかぶり。 */
    public const DEFAULT_DAYS = 5;

    /** 「同じ日だけ」の幅。 */
    public const SAME_DAY = 1;

    /**
     * 同じ道具を使う「なかま」。ここに入れたコンテンツは、別々の名前でも同じものとして数える。
     * ⚠ 組を足すときはここに1行。防災運動会も入れる（小沼さん 2026-12-10）。
     * ⚠ コンテンツの**名前**で書く（2026-12-14）。はじめはIDで書いていたが、手元のDBと本番でIDの中身がちがい
     *   （本番は CT-001＝会議室・運動会＝CT-112 など。ContentGenre::INITIAL 参照）、本番では別のコンテンツがなかまになっていたため。
     */
    public const GROUPS = [
        '運動会' => ['label' => '運動会（NEW・戦国・防災ふくむ）', 'names' => ['運動会', 'NEW運動会', '戦国運動会', '防災運動会']],
    ];

    /** 物品のかぶりのカードに出す物品名の数（多いときは「ほか○件」）。 */
    public const GOODS_SHOW = 6;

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

    /** そのコンテンツ名が入っている「なかま」のキー（無ければ null）。名前は空白を無視して合わせる。 */
    public static function groupOf(string $name): ?string
    {
        $n = self::normName($name);
        if ($n === '') {
            return null;
        }
        foreach (self::GROUPS as $key => $g) {
            foreach ($g['names'] as $gn) {
                if (self::normName($gn) === $n) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * かぶりを見るキーが使う物品（品名の形 → 品名）。なかまは全員ぶんを合わせる。正本は GoodsMaster。
     */
    public static function goodsOfKey(string $key, string $name): array
    {
        if (str_starts_with($key, 'g:')) {
            $out = [];
            foreach (self::GROUPS[substr($key, 2)]['names'] ?? [] as $gn) {
                $out += GoodsMaster::goodsFor($gn);
            }

            return $out;
        }

        return GoodsMaster::goodsFor($name);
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
                $g = self::groupOf((string) ($master[$id] ?? $name));
                $key = $g !== null ? 'g:'.$g : 'id:'.$id;
                $label = $g !== null ? self::GROUPS[$g]['label'] : (string) ($master[$id] ?? $name);
                $actual = (string) ($master[$id] ?? $name);
            } elseif (($g = self::groupOf($name)) !== null) {
                $key = 'g:'.$g;
                $label = self::GROUPS[$g]['label'];
                $actual = $name;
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
        // 東北は東京の一部（OfficeScope::INCLUDES・2026-12-18）＝かぶりも東京とまとめて見る（同じ物品・同じスタッフを使うため）。
        $scope = $scope === null ? null : OfficeScope::groupOf($scope);
        $nameToId = [];
        foreach ($master as $id => $name) {
            $nameToId[self::normName((string) $name)] ??= (string) $id;
        }

        // キーごとに「1案件1行」を集める。
        $byKey = [];
        $labels = [];
        $keyNames = [];   // キー → 台帳の名前（物品リストを引くため）
        foreach ($projects as $p) {
            try {
                if (! $p->start_date) {
                    continue;
                }
                $date = Carbon::parse($p->start_date)->startOfDay();
                $office = OfficeScope::groupOf(self::operatingOffice($p));
                $keys = self::keysOf($p, $master, $nameToId);
                $allNames = array_column($keys, 'name');
                $allKeys = array_column($keys, 'key');
                foreach ($keys as $k) {
                    $labels[$k['key']] ??= $k['label'];
                    $keyNames[$k['key']] ??= $k['name'];
                    $byKey[$k['key']][] = [
                        'id' => (string) $p->id,
                        'key' => $k['key'],
                        'keys' => $allKeys,   // その案件が使うキー全部（物品のかぶりで「同じコンテンツどうし」を外すため）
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

        // まとまり1つ（$comp）を拠点ごとに見て、出すものを $result に足す。
        // $conflict(x, y)＝その2件が「かぶり」になる組か（幅以内かどうかは別に見る）。
        //  ・同じコンテンツ：ちがうイベント（会社）どうし
        //  ・物品：ちがうイベントで、かつ同じコンテンツを使っていない組（同じコンテンツなら上のカードで出ている）
        $emit = function (array $comp, callable $conflict, array $card) use (&$result, $scope, $ym, $gap, $sortItems) {
            $near = fn (array $x, array $y) => $x['date']->diffInDays($y['date'], true) <= $gap && $conflict($x, $y);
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
                // 拠点内：自拠点の案件どうしで、幅以内のかぶりの組があるか。
                $inner = false;
                $n = count($own);
                for ($a = 0; $a < $n && ! $inner; $a++) {
                    for ($b = $a + 1; $b < $n; $b++) {
                        if ($near($own[$a], $own[$b])) {
                            $inner = true;
                            break;
                        }
                    }
                }
                // 他拠点とも：ほかの拠点の案件で、自拠点のどれかと幅以内のかぶりになるもの（同じイベントは除く）。
                // ⚠ 拠点をしぼって見ているときは出さない＝自拠点のかぶりだけ。他拠点とのかぶりは「全拠点」で見る
                //   （2026-12-18 小沼さん「拠点ごとのやつは自拠点だけ表示する。全拠点を押したら全拠点の物品かぶりが出る」）。
                $others = $scope !== null ? [] : array_values(array_filter($comp, function ($i) use ($office, $own, $ownRoots, $near) {
                    if ($i['office'] === $office || in_array($i['root'], $ownRoots, true)) {
                        return false;
                    }
                    foreach ($own as $o) {
                        if ($near($o, $i)) {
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
                $result[$office][] = $card + [
                    'from' => $shown[0]['ymd'],
                    'to' => end($shown)['ymd'],
                    'inner' => $inner,
                    'cross' => $cross,
                    'count' => count($shown),
                    'items' => array_map(fn ($i) => array_diff_key($i, ['date' => 1, 'keys' => 1, 'key' => 1]), $shown),
                ];
            }
        };

        // 1. 同じコンテンツ（なかま）のかぶり（これまでどおり）。
        $sameEvent = fn (array $x, array $y) => $x['root'] !== $y['root'];
        foreach ($byKey as $key => $items) {
            $sortItems($items);
            foreach ($chain($items) as $comp) {
                if ($roots($comp) < 2) {
                    continue;
                }
                $emit($comp, $sameEvent, ['kind' => 'content', 'key' => $key, 'label' => $labels[$key] ?? $key, 'goods' => []]);
            }
        }

        // 2. 別のコンテンツだが同じ物品を使うかぶり（2026-12-14 小沼さん）。物品リストの正本は GoodsMaster。
        //    コンテンツの組（A・B）ごとに、しぼった物品が1つ以上かぶれば、AかBを使う案件を並べて同じように見る。
        $goods = [];
        foreach ($keyNames as $key => $name) {
            $g = self::goodsOfKey($key, $name);
            if ($g) {
                $goods[$key] = $g;
            }
        }
        $gKeys = array_keys($goods);
        sort($gKeys);
        $goodsConflict = fn (array $x, array $y) => $x['root'] !== $y['root']
            && $x['key'] !== $y['key']
            && ! array_intersect($x['keys'], $y['keys']);
        for ($a = 0, $kn = count($gKeys); $a < $kn; $a++) {
            for ($b = $a + 1; $b < $kn; $b++) {
                $ka = $gKeys[$a];
                $kb = $gKeys[$b];
                $shared = array_values(array_intersect_key($goods[$ka], $goods[$kb]));
                if (! $shared) {
                    continue;
                }
                // 1案件1行（AとBの両方を使う案件は1行にまとめる）。
                $items = [];
                foreach (array_merge($byKey[$ka], $byKey[$kb]) as $it) {
                    $items[$it['id']] ??= $it;
                }
                $items = array_values($items);
                $sortItems($items);
                $la = $labels[$ka] ?? $ka;
                $lb = $labels[$kb] ?? $kb;
                // どの案件がAとBのどちらを使うかを各行に付ける（2026-12-15 小沼さん「どこがなにとかぶってるかがわかりにくい」）。
                foreach ($items as &$it) {
                    $it['uses'] = array_values(array_filter([
                        in_array($ka, $it['keys'], true) || $it['key'] === $ka ? $la : null,
                        in_array($kb, $it['keys'], true) || $it['key'] === $kb ? $lb : null,
                    ]));
                }
                unset($it);
                [$la, $lb] = strcmp($la, $lb) <= 0 ? [$la, $lb] : [$lb, $la];
                foreach ($chain($items) as $comp) {
                    if ($roots($comp) < 2 || count(array_unique(array_column($comp, 'key'))) < 2) {
                        continue;
                    }
                    $emit($comp, $goodsConflict, ['kind' => 'goods', 'key' => 'goods:'.$ka.'|'.$kb, 'label' => $la.' × '.$lb, 'goods' => $shared]);
                }
            }
        }

        // 並び：拠点は officeOrder の順（無い拠点は後ろ）・まとまりは始まりの日→名前の順。
        $sections = [];
        foreach ($result as $office => $groups) {
            // 同じコンテンツのかぶりが先、物品のかぶり（別のコンテンツ）は後ろにまとめる。
            usort($groups, fn ($a, $b) => [$a['kind'] === 'goods', $a['from'], $a['label']] <=> [$b['kind'] === 'goods', $b['from'], $b['label']]);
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
