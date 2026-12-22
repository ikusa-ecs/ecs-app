<?php

namespace App\Support;

use App\Models\Content;
use App\Models\Person;
use App\Models\Project;
use App\Models\SfInboxItem;
use Illuminate\Http\Request;

/**
 * SFの受信箱の「✏ 編集」（2026-12-04 小沼さん）の正本。
 *
 * 【流れ】
 *   1. 受信箱・マイページのカードの「✏ 編集」→ /project-form?sf_item=<受信箱のID> が、SFの値（前に直していればその値）を入れて開く。
 *   2. 編集画面の「保存」＝案件は作らず、直した内容を受信箱のその商談（sf_inbox_items.edits）にとっておく（saveEdits）。
 *      受信箱の状態は「取り込み待ち」のまま。カードには「✏ 直しあり」の札が出て、下見は直したあとの値になる（previewFor）。
 *      「直しを取り消す」で捨てるとSFの値に戻る（clearEdits）。
 *   3. そのあと「案件として登録」（1件でも一括でも）を押すと、とっておいた直しで案件ができる。
 *      直しを案件に当てるのは SfInboxRegister::attributes／seriesRows の1か所だけ。
 *
 * 【決まり】
 *   ・使える人（正本＝canUse）：管理者以上は全部の商談／社員は自分が担当営業の商談と、自分の拠点・拠点が分からない商談（2026-12-22 小沼さん）。
 *     開く・保存・取り消し・登録・見送り・戻すのすべてで確かめる。
 *   ・取り込み待ちの商談だけ直せる（登録ずみ・見送りは直せない＝登録した案件と食い違わないように）。
 *
 * 【edits の形】 ['attributes' => 案件の列 => 値（編集画面の保存と同じ作り方）, 'series' => 2日目からの行, 'saved_by' => people.id, 'saved_at' => 日時]
 */
final class SfInboxDraft
{
    /**
     * その人が、この商談を直したり登録・見送りしたりしてよいか。
     *   ・管理者以上＝全部。
     *   ・社員＝自分が担当営業の商談（拠点を問わない）と、受信箱に見えている商談（自分の拠点・拠点が分からないもの）。
     *     2026-12-22 小沼さん「セールスに関係するものだから社員なら見れるでいい」（それまでは担当営業の本人だけ）。
     * ⚠ 受信箱の一覧に出す条件（visibleIn）と必ず同じものを使う（見えるのに押せない・見えないのに押せる、を防ぐ）。
     */
    public static function canUse(SfInboxItem $item, mixed $user): bool
    {
        if (! $user instanceof Person) {
            return false;
        }
        if (in_array((string) $user->permission, ['manager', 'admin'], true)) {
            return true;
        }

        if (SfInboxOwner::isOwner($item, $user)) {
            return true;
        }

        return (string) $user->permission === 'employee' && self::visibleIn(self::officeOf($item), OfficeScope::mine());
    }

    /**
     * 受信箱で、拠点 $scope（null＝全拠点）を見ているときに出す商談か。拠点が分からない商談（null）はどの拠点でも出す。
     * 東京で見ているときは東北の商談も出す（OfficeScope::INCLUDES・2026-12-18 の決まり）。
     */
    public static function visibleIn(?string $itemOffice, ?string $scope): bool
    {
        return $scope === null || $itemOffice === null || OfficeScope::covers($scope, $itemOffice);
    }

    /** 商談の拠点（直しがあれば直したあと・登録ずみなら案件の拠点も見る）。分からなければ null。 */
    public static function officeOf(SfInboxItem $item): ?string
    {
        try {
            $office = self::previewFor($item)['office'] ?? null;
        } catch (\Throwable $e) {
            $office = null;   // 中身が壊れている商談は「拠点が分からない」あつかい（一覧と同じ）
        }
        if ($office === null && $item->project_id) {
            $office = trim((string) Project::whereKey($item->project_id)->value('office')) ?: null;
        }

        return $office;
    }

    /** まだ直せる・登録できる状態か（取り込み待ちで、つながった案件が無い）。 */
    public static function isOpen(SfInboxItem $item): bool
    {
        return $item->status === SfInboxItem::WAITING
            && ! ($item->project_id && Project::whereKey($item->project_id)->exists());
    }

    /** とっておいた直し（形が崩れていれば直しなし＝null）。 */
    public static function editsOf(SfInboxItem $item): ?array
    {
        $e = $item->edits;

        return (is_array($e) && is_array($e['attributes'] ?? null)) ? $e : null;
    }

    /**
     * 編集画面に入れる下書き（保存しない Project）。直しがあればその値、無ければ「案件として登録」と同じSFの値。
     *
     * @param  string|null  $office  カードで選んでいた拠点（ECSにある拠点だけ使う）
     * @return array{project: Project, series: list<array>, sf_name: string, warnings: list<string>, has_edits: bool}
     */
    public static function formDraft(SfInboxItem $item, ?string $office, mixed $user): array
    {
        $p = SfOpportunityMap::preview($item->payload ?? []);
        $edits = self::editsOf($item);
        $attrs = SfInboxRegister::attributes($p, $edits);

        $chosen = trim((string) $office);
        if ($chosen !== '' && SfInboxRegister::isOffice($chosen)) {
            $attrs['office'] = $chosen;
        }
        // 営業担当：直しが無く、メールで決まらず、押した人が担当営業本人なら本人（マイページからの登録と同じ）。
        if ($edits === null && empty($attrs['sales_owners']) && $user instanceof Person && SfInboxOwner::isOwner($item, $user)) {
            $attrs['sales_owners'] = [(string) $user->name];
        }
        $first = $attrs['start_date'] ?? null;

        return [
            'project' => new Project($attrs),
            'series' => SfInboxRegister::seriesRows($p, $edits, $first ? (string) $first : null),
            'sf_name' => (string) ($p['sf_name'] ?? ''),
            'warnings' => array_values($p['warnings'] ?? []),
            'has_edits' => $edits !== null,
        ];
    }

    /** 編集画面の「連日イベント」の行（series_dates[] など）を、とっておける形にする。 */
    public static function seriesRowsFrom(Request $request): array
    {
        if (! $request->has('has_series')) {
            return [];
        }
        $types = (array) $request->input('series_types', []);
        $starts = (array) $request->input('series_start', []);
        $ends = (array) $request->input('series_end', []);
        $counts = (array) $request->input('series_count', []);
        $rows = [];
        foreach ((array) $request->input('series_dates', []) as $i => $raw) {
            $date = trim((string) $raw);
            if ($date === '') {
                continue;
            }
            $rows[] = [
                'date' => $date,
                'type' => (string) ($types[$i] ?? '本番'),
                'start' => trim((string) ($starts[$i] ?? '')) ?: null,
                'end' => trim((string) ($ends[$i] ?? '')) ?: null,
                'count' => trim((string) ($counts[$i] ?? '')) ?: null,
            ];
        }

        return $rows;
    }

    /** 直した内容をとっておく（案件は作らない・受信箱の状態も変えない）。 */
    public static function saveEdits(SfInboxItem $item, array $attributes, array $series, ?string $byPersonId): void
    {
        unset($attributes['id'], $attributes['status'], $attributes['staff_published']);
        $item->update(['edits' => [
            'attributes' => $attributes,
            'series' => array_values($series),
            'saved_by' => $byPersonId,
            'saved_at' => now()->toDateTimeString(),
        ]]);
    }

    /** 直しを捨てて、SFの値に戻す。 */
    public static function clearEdits(SfInboxItem $item): void
    {
        $item->update(['edits' => null]);
    }

    /** 「SFの値 → 直した値」を見せる項目（案件の列 => 画面の呼び名）。 */
    private const DIFF_LABELS = [
        'content_names' => 'コンテンツ', 'start_date' => '開催日', 'client' => 'お客様名', 'agency' => '代理店', 'office' => '拠点',
        'yomi' => '確度', 'scale' => '規模', 'format' => '実施形態', 'online_tool' => 'オンラインツール',
        'guest_count' => '参加人数', 'required_count' => '運営人数', 'count_tentative' => '人数は仮', 'team_count' => 'チーム数',
        'location' => '会場', 'start_time' => '集合', 'end_time' => '解散', 'event_start_time' => 'イベント開始', 'event_end_time' => 'イベント終了',
        'lodging' => '宿泊', 'is_outdoor' => '屋内・屋外', 'sales_owners' => '営業担当', 'note' => '備考',
    ];

    /**
     * 直した欄の一覧（カードを開いた中に「SFの値 → 直した値」で出す）。
     *
     * @return list<array{label: string, from: string, to: string}>
     */
    private static function diffs(array $p, array $sf, array $ed, array $edits): array
    {
        $show = function ($v): string {
            if ($v instanceof \DateTimeInterface) {
                return $v->format('Y-m-d');
            }
            if (is_array($v)) {
                $v = implode('・', array_filter(array_map('strval', $v)));
            }
            if (is_bool($v)) {
                return $v ? 'はい' : 'いいえ';
            }
            $s = trim((string) $v);
            if (preg_match('/\A(\d{4}-\d{2}-\d{2})[ T]00:00:00/', $s, $m)) {
                $s = $m[1];
            }

            return $s === '' ? '（空）' : $s;
        };
        $out = [];
        foreach (self::DIFF_LABELS as $k => $label) {
            if ($k === 'is_outdoor') {
                $io = fn ($v) => $v === null ? '（空）' : ($v ? '屋外' : '屋内');
                $from = $io($sf[$k] ?? null);
                $to = $io($ed[$k] ?? null);
            } else {
                $from = $show($sf[$k] ?? null);
                $to = $show($ed[$k] ?? null);
            }
            if ($from !== $to) {
                $out[] = ['label' => $label, 'from' => $from, 'to' => $to];
            }
        }
        // 日数（連日イベント）
        $sfDays = max(1, (int) ($p['series_days'] ?? 1));
        $edDays = 1 + count(array_filter((array) ($edits['series'] ?? []), 'is_array'));
        if ($sfDays !== $edDays) {
            $out[] = ['label' => '日数', 'from' => $sfDays.'日', 'to' => $edDays.'日'];
        }

        return $out;
    }

    /**
     * カードの下見＝SFの値。直しがあれば、直したあとの値に置きかえたもの（has_edits=true）。
     * 1件の中身が壊れていても画面を止めないよう、呼ぶ側で try/catch すること。
     *
     * @return array<string, mixed>
     */
    public static function previewFor(SfInboxItem $item): array
    {
        $p = SfOpportunityMap::preview($item->payload ?? []);
        $edits = self::editsOf($item);
        $p['has_edits'] = $edits !== null;
        if ($edits === null) {
            return $p;
        }
        $a = SfInboxRegister::attributes($p, $edits);
        $p['edit_diffs'] = self::diffs($p, SfInboxRegister::attributes($p, null), $a, $edits);
        $names =array_values(array_filter((array) ($a['content_names'] ?? [])));
        $inLedger = $names ? Content::whereIn('content_name', $names)->pluck('id', 'content_name')->all() : [];
        $p['contents'] = array_map(fn ($n) => ['content_id' => $inLedger[$n] ?? null, 'content_name' => $n, 'name' => $n, 'handling' => 'content'], $names);
        $p['unmatched'] = [];
        $start = $a['start_date'] ?? null;
        $p['date'] = $start ? \Illuminate\Support\Carbon::parse($start)->toDateString() : null;
        $p['days'] = 1 + count(array_filter((array) ($edits['series'] ?? []), fn ($r) => is_array($r) && ($r['type'] ?? '本番') === '本番'));
        foreach (['client', 'agency', 'scale', 'format', 'location', 'lodging', 'note', 'yomi',
            'start_time', 'end_time', 'event_start_time', 'event_end_time', 'guest_count', 'team_count'] as $k) {
            $p[$k] = $a[$k] ?? null;
        }
        $p['staff_count'] = $a['required_count'] ?? null;
        $p['online_tool_entered'] = $a['online_tool'] ?? null;
        $p['office'] = ($a['office'] ?? null) ?: $p['office'];
        $p['office_from_sales'] = false;
        $p['sales_owner'] = is_array($a['sales_owners'] ?? null) ? ($a['sales_owners'][0] ?? null) : null;
        // SFの値についての注意（複数日・申込情報から入れた など）は、直したあとには当てはまらないことがあるので出さない。
        $p['warnings'] = ['「✏ 編集」で直した内容で表示しています（登録するとこの内容で案件ができます）。Salesforceの値に戻すときは「直しを取り消す」。'];

        return $p;
    }
}
