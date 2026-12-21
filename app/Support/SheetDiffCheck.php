<?php

namespace App\Support;

use App\Http\Controllers\PastProjectImportController;
use App\Models\SheetSync;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 差分チェック（/diff-check・2026-12-17 小沼さん）の正本。
 *
 * 【なぜ要るか】これまでは小沼さんのPCのスクリプト（朝チェック_集計／分類／チェック読み／取込）が
 *   受信箱の下見を読んで、A〜F に分けた表をスプレッドシートに書いていた。PCが動いていないと表が古いまま。
 *   同じ決まりをECSの中に移して、ECSの画面で見て・チェックして・その場で取り込めるようにする。
 *
 * 【決まりの元】ecs_morning_dir の 朝チェック_分類.php（分け方）・朝チェック_取込.php（怪しい印）。
 *   ここを直すときは、スクリプトとずれないように両方を見る。
 *
 * ⚠ 下見と取込は、既存の取込（PastProjectImportController の previewData／runImport）をそのまま呼ぶ。
 *   ここで判定や登録を作り直さない＝「画面では変わらないと出たのに書き換わる」事故を作らない。
 */
class SheetDiffCheck
{
    /** 時間・人数だけを表す項目名（これだけの変更なら A＝そのまま入れてよさそう）。朝チェック_分類.php と同じ。 */
    public const AUTO_LABELS = ['運営人数', '運営人数（下限）', '運営人数は仮', 'イベント入場', 'イベント開始', 'イベント終了', '集合時間（スタッフ）', '解散時間（スタッフ）'];

    /** 前が空でなくても A に入れてよい項目（小沼さんの決め）。 */
    public const ALSO_AUTO_LABELS = ['音響機材', '移動・車両', '運営体制'];

    /** 何日先までを「近い案件」として人が見るか。 */
    public const NEAR_DAYS = 7;

    /** 区分の名前（画面の「区分」列）。 */
    public const GROUP_LABELS = [
        'A' => 'A そのまま入れてよさそう',
        'B' => 'B 人が見る',
        'C' => 'C ECSにまだ無い（新しく入る）',
        'D' => 'D 日程が読めない（表を直す）',
        'F' => 'F ECSが正の日で表にだけある（マイページで登録してもらう）',
        'E' => '🔕 前回も外した（見なくてよい）',
    ];

    /** この受信箱を「過去」と「これから」のどちらで扱うか。受信箱の画面と同じ決め方（先月以前＝過去）。 */
    public static function modeFor(SheetSync $sync): string
    {
        return (string) $sync->period < Carbon::now()->format('Y-m')
            ? PastProjectImportController::MODE_PAST
            : PastProjectImportController::MODE_FUTURE;
    }

    /**
     * 見る受信箱（その拠点の月）。はじめは「これから」の月だけ・$withPast で過去の月も。
     *
     * @return Collection<int, SheetSync>
     */
    public static function syncsFor(string $office, bool $withPast = false): Collection
    {
        return SheetSync::where('office', $office)
            ->when(! $withPast, fn ($q) => $q->where('period', '>=', Carbon::now()->format('Y-m')))
            ->orderBy('period')
            ->get();
    }

    /** 受信箱の中身が変わったかを見分ける印（画面を開いたあとに表が届き直したら、取り込みを止めるため）。 */
    public static function stampOf(SheetSync $sync): string
    {
        return (string) optional($sync->changed_at ?? $sync->received_at)->format('Y-m-d H:i:s');
    }

    /**
     * 受信箱1つぶんの下見（取込画面の「下見」とまったく同じもの）。
     * ⚠ 拠点は受信箱の拠点で決め打ち＝東京の表を大阪として読まない。
     */
    public function preview(SheetSync $sync): array
    {
        $request = Request::create('/past-import/preview', 'POST', [
            'sync' => $sync->id,
            'mode' => self::modeFor($sync),
            'office' => (string) $sync->office,
            // 人が画面で見る＝ECSが正の日も「空欄だけ埋める」で出す（2026-12-21 小沼さん・正本＝EcsMaster）。
            EcsMaster::FILL_PARAM => '1',
        ]);

        return app(PastProjectImportController::class)->previewData($request);
    }

    /**
     * 受信箱1つぶんを取り込む（取込画面の「取り込む」とまったく同じもの）。
     * ⚠ 拠点は受信箱の拠点で決め打ち＝東京の表を大阪として入れない。
     *
     * @param  array<int, array>  $edits  {行番号: {skip:true} | {only:[項目名]}}（何も書かない行＝まるごと）
     */
    public function import(SheetSync $sync, array $edits): array
    {
        $request = Request::create('/past-import', 'POST', [
            'sync' => $sync->id,
            'mode' => self::modeFor($sync),
            'office' => (string) $sync->office,
            'edits' => json_encode((object) $edits, JSON_UNESCAPED_UNICODE),
            // 人がチェックして押した取込＝ECSが正の日は「空欄だけ埋める」（下見と同じ・2026-12-21）。
            EcsMaster::FILL_PARAM => '1',
        ]);

        // ⚠ 取込は毎回あたらしい取込係で行う（前の月の「台帳に無い名前」などが混ざらないように）。
        return app(PastProjectImportController::class)->runImport($request);
    }

    /**
     * 下見の rows → 案件ごとの「変わること」の要約（朝チェック_集計.php と同じ）。
     * 何も変わらない案件・キャンセルで取り込まない案件・ECSが正の日の上書きは出さない。
     *
     * @return list<array>
     */
    public static function itemsFromPreview(array $rows, int $syncId, string $period): array
    {
        $fl = fn ($v) => trim((string) preg_replace('/\s+/u', ' ', is_array($v) ? implode(' ', $v) : (string) $v));
        $show = fn ($v) => $fl($v) === '' ? '(空)' : mb_strimwidth($fl($v), 0, 80, '…');

        $items = [];
        foreach ($rows as $r) {
            if (! empty($r['cancelled'])) {
                continue;
            }
            // 取り込めない行は出さない（受信箱の件数の数え方と同じ・2026-12-16 小沼さん「一回まわせばきえる？」）。
            //   ・他の拠点の案件（取込で必ず外れる＝出し続けても消えない）
            //   ・案件も人も無い空の列（表の空き箱。直すものが無い）
            if ((($r['otherOffice']['kind'] ?? '') === 'other')
                || (! empty($r['errors']) && trim((string) ($r['name'] ?? '')) === '' && trim((string) ($r['client'] ?? '')) === '' && empty($r['people']))) {
                continue;
            }
            $base = [
                'sync' => $syncId,
                'period' => $period,
                'index' => (int) ($r['index'] ?? 0),
                'date' => (string) ($r['date'] ?? ''),
                // 案件の欄＝「案件名（お客様名）」。スクリプトの差分タブと同じ書き方。
                'name' => $fl(($r['name'] ?? '').'（'.($r['client'] ?? '').'）'),
                'fields' => [],
                'staffs' => [],
                'remarks' => [],
                'remembered' => false,
                'bell' => false,
                'ecsMaster' => false,
                'doubt' => self::doubts($r),
                'block' => self::blocks($r),
                'errors' => [],
            ];
            if (! empty($r['errors'])) {
                // 日程などが読めない案件（D）。直すのは表のほう。
                $items[] = ['kind' => 'other', 'errors' => array_map($fl, (array) $r['errors'])] + $base;

                continue;
            }
            $k = $r['diff']['kind'] ?? '';
            // ECSが正の日の案件（2026-12-16 小沼さん決定）。取り込まないので出さない。表にだけある案件だけ F に出す。
            // ⚠ ECSにある案件は「空欄だけ埋める」（ecsFill・2026-12-21）＝下の changed と同じに出す（埋まる欄・足す人だけ）。
            if (! empty($r['ecsMaster']) && empty($r['ecsFill'])) {
                if ($k === 'new') {
                    $items[] = ['kind' => 'new', 'ecsMaster' => true] + $base;
                }

                continue;
            }
            if ($k === 'new') {
                $items[] = ['kind' => 'new'] + $base;

                continue;
            }
            if ($k !== 'changed') {
                continue;   // 同じ（same）は出さない
            }
            $m = $r['skipMemo'] ?? [];
            $item = ['kind' => 'changed'] + $base;
            // ECSが正の日の「空欄だけ埋める」案件（2026-12-21）。区分は必ず B（人が見てチェックしたときだけ入る）。
            $item['ecsFill'] = ! empty($r['ecsFill']);
            // 今日〜ECSが正の前の日＝スタッフはECSが正（足すだけ・2026-12-21）。
            $item['staffOnly'] = ! empty($r['staffOnly']);
            $item['remembered'] = ! empty($m['remembered']);
            $item['bell'] = ! $item['remembered'] && ! empty($m['changedSince']);
            foreach ($r['diff']['changes'] ?? [] as $ch) {
                $item['fields'][] = ['label' => (string) $ch['label'], 'old' => $show($ch['was'] ?? ''), 'new' => $show($ch['now'] ?? '')];
            }
            $pp = $r['diff']['people'] ?? [];
            // スタッフの変更：「＋名前（役割）」は追加、「－名前（役割）」は消えた
            foreach ($pp['add'] ?? [] as $x) {
                $item['staffs'][] = '＋'.$fl($x);
            }
            foreach ($pp['remove'] ?? [] as $x) {
                $item['staffs'][] = '－'.$fl($x);
            }
            foreach ($pp['role'] ?? [] as $x) {
                $item['staffs'][] = '役割 '.$fl($x);
            }
            foreach ($pp['swap'] ?? [] as $x) {
                $item['staffs'][] = '入替 '.$fl($x);
            }
            // メンバーごとの備考（2026-12-01〜）。過ぎた案件のものは分けるときに捨てる。
            foreach ($pp['remark'] ?? [] as $x) {
                $item['remarks'][] = trim((string) $x);
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * 「⚠ 別の案件かも」＝取り込めない印（2026-12-18 小沼さん）。
     * 表のIDが別の案件を指している・似た案件がECSにある行は、取り込むと別の案件を上書きすることがある。
     * 画面ではチェックできず、取り込み（DiffCheckController::import）でも止める。直すのはアサイン表のほう。
     *
     * @return list<string>  理由（空＝取り込める）
     */
    public static function blocks(array $r): array
    {
        $why = [];
        if (! empty($r['idMismatch'])) {
            $why[] = '表のIDと違う案件につながった';
        }
        if ((string) ($r['dup']['kind'] ?? '') === 'similar') {
            $why[] = '似た案件がECSにある';
        }

        return $why;
    }

    /**
     * 「少しでもおかしい」印（朝チェック_取込.php と同じ）。ある案件は A にせず B に回す（人が見る）。
     * ⚠ 名簿に無い名前（missing）は多いので、ここでは止めない（スクリプトと同じ）。
     *
     * @return list<string>  画面に出す理由（空＝おかしくない）
     */
    public static function doubts(array $r): array
    {
        $why = [];
        if (! empty($r['ambiguous'])) {
            $why[] = '同姓同名で決められない人がいる';
        }
        if (! empty($r['idMismatch'])) {
            $why[] = '表のIDと違う案件につながった';
        }
        if (! empty($r['errors'])) {
            $why[] = '読めない項目がある';
        }
        if (! empty($r['unknownRoles'])) {
            $why[] = '知らない役割がある';
        }
        $dup = (string) ($r['dup']['kind'] ?? '');
        if ($dup !== '' && $dup !== 'same') {
            $why[] = '似た案件がECSにある';
        }
        if (! empty($r['cancelled'])) {
            $why[] = 'キャンセルの印';
        }
        if (! empty($r['skip'])) {
            $why[] = '取り込まない印（他の拠点など）';
        }
        foreach ($r['diff']['changes'] ?? [] as $c) {
            $now = (string) ($c['now'] ?? '');
            if ($now === '' || str_contains($now, '仮')) {
                $why[] = '変わったあとが空か「仮」';
                break;
            }
        }

        return $why;
    }

    /**
     * 案件を区分に分ける（朝チェック_分類.php と同じ決まり）。各区分の中は日付の早い順。
     * D は大阪では出さない（空の枠・見本の枠ばかり＝2026-12-17 小沼さん「大阪のタブからDを外して」）。
     *
     * @param  list<array>  $items  itemsFromPreview の結果（何か月ぶんでもよい）
     * @return array{A: list<array>, B: list<array>, C: list<array>, D: list<array>, F: list<array>, E: list<array>}
     */
    public static function classify(array $items, string $today, string $office = ''): array
    {
        $out = ['A' => [], 'B' => [], 'C' => [], 'D' => [], 'F' => [], 'E' => []];
        foreach ($items as $item) {
            $g = self::groupOf($item, $today);
            if ($g === null || ($g === 'D' && $office === '大阪')) {
                continue;
            }
            if (($item['kind'] ?? '') === 'changed' && self::isPast($item, $today)) {
                $item['remarks'] = [];   // 過ぎた案件の備考は表に出さない
            }
            $item['group'] = $g;
            $out[$g][] = $item;
        }
        foreach ($out as &$list) {
            usort($list, fn ($a, $b) => strcmp((string) $a['date'], (string) $b['date']));
        }
        unset($list);

        return $out;
    }

    /** 1件の区分（null＝表に出さない）。 */
    public static function groupOf(array $item, string $today): ?string
    {
        // ECSが正の日の、表にだけある案件（2026-12-16）。取り込まない＝セールスにマイページから登録してもらう。
        if (! empty($item['ecsMaster'])) {
            return 'F';
        }
        // 受信箱で「取り込まない」にしたあと差分の中身が変わっていない案件（🔕・2026-11-25 小沼さんOK）。毎朝聞かない。
        if (! empty($item['remembered'])) {
            return 'E';
        }
        $kind = $item['kind'] ?? '';
        // ECSが正の日の「空欄だけ埋める」（2026-12-21 小沼さん）。A（そのまま入れてよさそう）にはしない＝人が見る。
        if ($kind === 'changed' && ! empty($item['ecsFill'])) {
            return 'B';
        }
        if ($kind === 'new') {
            return 'C';
        }
        if ($kind === 'other') {
            return 'D';
        }
        if ($kind !== 'changed') {
            return null;
        }

        $todayD = new DateTimeImmutable($today);
        $limit = $todayD->modify('+'.self::NEAR_DAYS.' days');
        $itemDate = self::dateOf($item);
        $past = $itemDate !== null && $itemDate < $todayD;
        $remarks = $past ? [] : ($item['remarks'] ?? []);
        $fields = $item['fields'] ?? [];
        $staffs = $item['staffs'] ?? [];
        // 少しでもおかしいもの（取込の怪しい印）は A にしない＝B で人が見る。
        $doubt = ! empty($item['doubt']);

        // 備考だけ変わった案件：過ぎた案件なら出さない・これからなら A（🔔 や怪しい印なら B）。
        if ($fields === [] && $staffs === []) {
            if ($remarks === []) {
                return null;
            }

            return empty($item['bell']) && ! $doubt ? 'A' : 'B';
        }

        $near = $itemDate !== null && $itemDate >= $todayD && $itemDate <= $limit;
        $noteOk = function (array $f): bool {
            if (self::isBlank($f['old'])) {
                return true;
            }
            similar_text($f['old'], $f['new'], $pct);

            return $pct >= 30;
        };
        // キャンセルになる変更は必ず人が見る（2026-11-16 小沼さんの決め）。
        $fieldOk = fn (array $f) => ! str_contains($f['label'], 'キャンセル') && (in_array($f['label'], self::AUTO_LABELS, true)
            || in_array($f['label'], self::ALSO_AUTO_LABELS, true)
            || self::isBlank($f['old'])
            || ($f['label'] === '備考' && $noteOk($f)));
        $onlyAuto = $fields !== [] && array_reduce($fields, fn ($ok, $f) => $ok && $fieldOk($f), true);
        // 数字が3倍以上違うものは、桁の打ち間違いかもしれないので人が見る。
        $bigJump = false;
        foreach ($fields as $f) {
            if (is_numeric($f['old']) && is_numeric($f['new']) && (float) $f['new'] > 0 && (float) $f['old'] > 0) {
                $ratio = max((float) $f['old'], (float) $f['new']) / min((float) $f['old'], (float) $f['new']);
                if ($ratio >= 3) {
                    $bigJump = true;
                }
            }
        }

        return $onlyAuto && ! $near && $staffs === [] && ! $bigJump && empty($item['bell']) && ! $doubt ? 'A' : 'B';
    }

    /**
     * 画面の表の行（区分｜日付｜案件｜項目｜変わった内容）。B・C は項目ごとに1行、A は1行。
     *
     * @return list<array{label: string, text: string}>
     */
    public static function linesOf(array $item): array
    {
        $lines = [];
        foreach ($item['fields'] ?? [] as $f) {
            $lines[] = ['label' => $f['label'], 'text' => $f['old'] === '' && $f['new'] === '' ? '' : $f['old'].' → '.$f['new']];
        }
        if (($item['staffs'] ?? []) !== []) {
            $lines[] = ['label' => 'スタッフ', 'text' => implode(' ／ ', $item['staffs'])];
        }
        if (($item['remarks'] ?? []) !== []) {
            $lines[] = ['label' => 'メンバーの備考', 'text' => implode(' ／ ', $item['remarks'])];
        }
        if ($lines === []) {
            $lines[] = ['label' => '（新しく入る）', 'text' => ''];
        }

        return $lines;
    }

    /**
     * チェック → 取込の edits（朝チェック_チェック読み.php ＋ 朝チェック_取込.php と同じ考え方）。
     *   ・まるごと … 何も書かない（＝行まるごと取り込む）。人が確かめた印なので、怪しい印があっても入れる。
     *   ・項目だけ … {only:[項目名]}（「メンバーの備考」はスタッフと一緒に入るので「スタッフ」として送る）
     *   ・チェックなし … {skip:true}（覚えはしない＝次の朝もまた出る。スクリプトと同じ）
     *
     * @param  list<int>  $indexes  その受信箱の下見にある行番号すべて
     * @param  array<int, array{all: bool, fields: list<string>}>  $picks  行番号 => チェック
     * @return array<int, array>
     */
    public static function editsFor(array $indexes, array $picks): array
    {
        $edits = [];
        foreach ($indexes as $i) {
            $p = $picks[$i] ?? null;
            $fields = [];
            foreach ($p['fields'] ?? [] as $f) {
                $f = trim((string) $f);
                if ($f === '（新しく入る）') {
                    // 新しく入る案件は「項目だけ」が無い＝まるごと
                    $p['all'] = true;
                } elseif ($f === 'メンバーの備考') {
                    $fields[] = 'スタッフ';
                } elseif ($f !== '') {
                    $fields[] = $f;
                }
            }
            if ($p !== null && ! empty($p['all'])) {
                continue;
            }
            $edits[$i] = $fields !== [] ? ['only' => array_values(array_unique($fields))] : ['skip' => true];
        }

        return $edits;
    }

    /** 設定（settings）に置く、拠点ごとのアサイン表GASのURLの鍵。 */
    public static function gasUrlKey(string $office): string
    {
        return 'sheet_gas_url:'.$office;
    }

    /** その拠点のアサイン表GASのURL（未登録は空）。 */
    public static function gasUrl(string $office): string
    {
        return trim((string) \App\Models\Setting::get(self::gasUrlKey($office), ''));
    }

    /**
     * GASのURLとして受け付ける形か。
     * ⚠ 合言葉をのせて送る先なので、Googleのスクリプトの住所（https://script.google.com/）以外は受け付けない
     *   （打ち間違いや、知らないサーバーに合言葉を送ってしまう事故を防ぐ）。
     */
    public static function isGasUrl(string $url): bool
    {
        return str_starts_with($url, 'https://script.google.com/') && strlen($url) <= 500 && ! preg_match('/\s/', $url);
    }

    /** 「前が空」の書き方（ECSは「（空）」、スクリプトの表示は「(空)」）。 */
    private static function isBlank(string $v): bool
    {
        return in_array($v, ['', '（空）', '(空)'], true);
    }

    private static function dateOf(array $item): ?DateTimeImmutable
    {
        $d = (string) ($item['date'] ?? '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? new DateTimeImmutable($d) : null;
    }

    private static function isPast(array $item, string $today): bool
    {
        $d = self::dateOf($item);

        return $d !== null && $d < new DateTimeImmutable($today);
    }
}
