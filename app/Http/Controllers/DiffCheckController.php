<?php

namespace App\Http\Controllers;

use App\Models\SheetSync;
use App\Support\OfficeScope;
use App\Support\SheetDiffCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * 差分チェック（/diff-check・2026-12-17 小沼さん）。
 *
 * 【なぜ要るか】アサイン表とECSの差分を、これまでは小沼さんのPCのスクリプトがスプレッドシートに書いていた。
 *   「差分チェックのシートを見たほうがわかりよい」→ 同じ表をECSの中に作って、チェックした行をその場で取り込む。
 *   取り込んだ行は、取り直した差分から消える。拠点（東京・名古屋・大阪）を切り替えられる。
 *
 * 【入口】すべて管理者以上（門は routes の tier:manager・取込画面と同じ）。
 *  ・GET  /diff-check          … 画面（表は月ごとに下の month で読む＝一度に全部たのむとサーバーが重くなる）
 *  ・GET  /diff-check/month    … 受信箱1つぶんの差分を区分つきで返す（JSON）
 *  ・GET  /diff-check/status   … いちばん新しい受け取り時刻（「表から読み直す」を押したあと見る）
 *  ・POST /diff-check/refresh  … その拠点のGASに「いま送って」と頼む
 *  ・POST /diff-check/import   … チェックしたものを取り込む
 *
 * ⚠ 分け方・取込の決まりは App\Support\SheetDiffCheck が正本。下見と取込そのものは既存の取込を呼ぶ。
 */
class DiffCheckController extends Controller
{
    /** 画面。 */
    public function index(Request $request)
    {
        // 拠点は受信箱と同じ決まり（必ずどこか1拠点・はじめは自分の拠点）。混ぜると取り違えのもとになる。
        $office = OfficeScope::filterSingle($request);
        $withPast = $request->boolean('past');
        $syncs = SheetDiffCheck::syncsFor($office, $withPast);

        return view('diff_check', [
            'office' => $office,
            'withPast' => $withPast,
            'months' => $syncs->map(fn (SheetSync $s) => [
                'id' => $s->id,
                'period' => (string) $s->period,
                'mode' => SheetDiffCheck::modeFor($s),
                'stamp' => SheetDiffCheck::stampOf($s),
                'received' => $s->received_at ? $s->received_at->format('n月j日 G:i') : '',
            ])->values()->all(),
            'gasReady' => SheetDiffCheck::gasUrl($office) !== '',
            'tokenReady' => (string) config('ecs.sheet_sync_token') !== '',
            'latest' => $this->latestReceived($office),
        ]);
    }

    /** 受信箱1つぶんの差分（区分つき）。 */
    public function month(Request $request)
    {
        $office = OfficeScope::filterSingle($request);
        $sync = SheetSync::find((int) $request->query('sync'));
        // ⚠ ほかの拠点の受信箱は読ませない（東京の表を大阪の画面に混ぜない）。
        if ($sync === null || (string) $sync->office !== $office) {
            return response()->json(['ok' => false, 'message' => 'この拠点の受信箱ではありません。'], 404);
        }

        $pv = app(SheetDiffCheck::class)->preview($sync);
        if (empty($pv['ok'])) {
            return response()->json(['ok' => false, 'period' => $sync->period, 'message' => (string) ($pv['message'] ?? '読めませんでした')]);
        }

        $items = SheetDiffCheck::itemsFromPreview($pv['rows'] ?? [], $sync->id, (string) $sync->period);
        $groups = SheetDiffCheck::classify($items, Carbon::today()->format('Y-m-d'), $office);
        $out = [];
        foreach ($groups as $g => $list) {
            foreach ($list as $item) {
                $out[] = [
                    'group' => $g,
                    'sync' => $item['sync'],
                    'index' => $item['index'],
                    'period' => $item['period'],
                    'date' => $item['date'],
                    'name' => $item['name'],
                    'lines' => SheetDiffCheck::linesOf($item),
                    'errors' => $item['errors'],
                    'doubt' => $item['doubt'],
                    'block' => $item['block'] ?? [],
                    'bell' => $item['bell'],
                    // ECSが正の日の「空欄だけ埋める」案件（2026-12-21）。画面で札を出す。
                    'ecsFill' => ! empty($item['ecsFill']),
                ];
            }
        }

        return response()->json(['ok' => true, 'period' => $sync->period, 'stamp' => SheetDiffCheck::stampOf($sync), 'items' => $out]);
    }

    /** いちばん新しい受け取り時刻（月ごとにも）。「表から読み直す」のあとで、届いたかを見る。 */
    public function status(Request $request)
    {
        $office = OfficeScope::filterSingle($request);

        return response()->json(['ok' => true, 'latest' => $this->latestReceived($office)]);
    }

    /**
     * その拠点のGASに「いまアサイン表を送って」と頼む。
     * GASはすぐ「受け付けた」と返して、裏で受信箱（POST /sheet-sync）へ送る作り。
     * ⚠ 合言葉は受信箱の受け取り（SheetSyncController::receive）と同じもの＝config('ecs.sheet_sync_token')（.env の ECS_SHEET_SYNC_TOKEN）。
     */
    public function refresh(Request $request)
    {
        $office = $this->officeFromInput($request);
        $url = SheetDiffCheck::gasUrl($office);
        if ($url === '' || ! SheetDiffCheck::isGasUrl($url)) {
            return response()->json(['ok' => false, 'message' => $office.'のアサイン表GASのURLが登録されていません。共通設定で登録してください。'], 422);
        }
        $token = (string) config('ecs.sheet_sync_token');
        if ($token === '') {
            return response()->json(['ok' => false, 'message' => '合言葉（ECS_SHEET_SYNC_TOKEN）が設定されていません。'], 422);
        }

        // 押した時刻（これより新しく届いたら、画面が自分で読み直す）。
        $since = Carbon::now()->getTimestamp();
        try {
            $res = Http::timeout(15)->asJson()->post($url, ['token' => $token, 'action' => 'send']);
        } catch (\Throwable $e) {
            Log::warning('diff-check refresh failed', ['office' => $office, 'error' => $e->getMessage()]);

            return response()->json(['ok' => false, 'message' => 'GASに頼めませんでした（つながらない・時間切れ）。少し待ってもう一度押してください。'], 502);
        }
        if (! $res->successful()) {
            return response()->json(['ok' => false, 'message' => 'GASが受け付けませんでした（'.$res->status().'）。'], 502);
        }
        // ⚠ GASは断るときも 200 で返す（合言葉ちがい・doPost が無い古い版・「全員」でない公開＝Googleのログイン画面）。
        //   返事の中身の ok まで見ないと、届かないのに「送っています…」と出てしまう（2026-12-17 小沼さんの東京で発覚）。
        $reply = $res->json();
        if (! is_array($reply) || ($reply['ok'] ?? false) !== true) {
            $why = is_array($reply) && isset($reply['message'])
                ? 'GASの返事：'.$reply['message']
                : 'GASからECS用の返事が来ませんでした。GASの「デプロイを管理」で、アクセスできるユーザーが「全員」か・新しいコードのバージョンかを確かめてください。';

            return response()->json(['ok' => false, 'message' => $why], 502);
        }

        return response()->json(['ok' => true, 'since' => $since]);
    }

    /**
     * チェックしたものを取り込む。
     * 送られてくるもの：picks＝[{sync, index, date, name, stamp, all, fields[]}] のJSON。
     *
     * ⚠ 本番のデータが変わる操作。次の3つで守る。
     *   ①受信箱はこの拠点のものだけ（東京の案件を大阪として入れない）
     *   ②画面を開いたあとに表が届き直していたら、その月は取り込まない（行の番号がずれるため）
     *   ③チェックした行の日付・案件名が、いまの下見と同じか確かめる（ずれていたら入れない）
     *   取込そのものは既存の取込（同じ門・同じ検証）を通す。チェックが1つも無い月は呼ばない。
     */
    public function import(Request $request)
    {
        $request->validate([
            'office' => ['required', 'string'],
            'picks' => ['required', 'string', 'max:500000'],
        ]);
        $office = $this->officeFromInput($request);
        $back = '/diff-check?office='.urlencode($office).($request->boolean('past') ? '&past=1' : '');

        $picks = json_decode((string) $request->input('picks'), true);
        if (! is_array($picks) || $picks === []) {
            return redirect($back)->with('diff_errors', ['チェックが1つもありません。']);
        }

        // 受信箱ごとにまとめる。
        $bySync = [];
        foreach (array_slice($picks, 0, 2000) as $p) {
            if (! is_array($p) || ! is_numeric($p['sync'] ?? null) || ! is_numeric($p['index'] ?? null)) {
                continue;
            }
            $fields = array_values(array_filter(array_map(
                fn ($f) => is_string($f) ? mb_substr(trim($f), 0, 60) : '',
                array_slice((array) ($p['fields'] ?? []), 0, 60)
            ), fn ($f) => $f !== ''));
            $all = ! empty($p['all']);
            if (! $all && $fields === []) {
                continue;
            }
            $bySync[(int) $p['sync']]['stamp'] = (string) ($p['stamp'] ?? '');
            $bySync[(int) $p['sync']]['rows'][(int) $p['index']] = [
                'all' => $all,
                'fields' => $fields,
                'date' => (string) ($p['date'] ?? ''),
                'name' => (string) ($p['name'] ?? ''),
            ];
        }

        $done = [];
        $errors = [];
        $service = app(SheetDiffCheck::class);
        foreach ($bySync as $syncId => $pack) {
            $sync = SheetSync::find($syncId);
            if ($sync === null || (string) $sync->office !== $office) {
                $errors[] = '受信箱'.$syncId.'：この拠点（'.$office.'）の表ではないので取り込みませんでした。';

                continue;
            }
            $label = (string) $sync->period;
            if (SheetDiffCheck::stampOf($sync) !== $pack['stamp']) {
                $errors[] = $label.'：画面を開いたあとに表が届き直しました。読み直してから、もう一度チェックしてください（この月は取り込んでいません）。';

                continue;
            }

            $pv = $service->preview($sync);
            if (empty($pv['ok'])) {
                $errors[] = $label.'：表が読めませんでした（'.($pv['message'] ?? '').'）。';

                continue;
            }
            $now = [];
            foreach (SheetDiffCheck::itemsFromPreview($pv['rows'] ?? [], $sync->id, $label) as $item) {
                $now[$item['index']] = $item;
            }
            $indexes = array_map(fn ($r) => (int) ($r['index'] ?? 0), $pv['rows'] ?? []);

            $valid = [];
            foreach ($pack['rows'] as $index => $pick) {
                $item = $now[$index] ?? null;
                // 下見の行と、画面でチェックした行が同じ案件か（日付と案件名）。
                if ($item === null || $item['date'] !== $pick['date'] || $item['name'] !== $pick['name']) {
                    $errors[] = $label.'：'.$pick['date'].' '.$pick['name'].' は表の中身が変わったので取り込みませんでした。読み直してください。';

                    continue;
                }
                // 「⚠ 別の案件かも」の行は、画面でチェックできなくても、ここでも止める（別の案件を上書きしないため・12/18）。
                if (($item['block'] ?? []) !== []) {
                    $errors[] = $label.'：'.$pick['date'].' '.$pick['name'].' は別の案件かもしれないので取り込みませんでした（'.implode('・', $item['block']).'）。アサイン表の日付・案件名を直してください。';

                    continue;
                }
                $valid[$index] = $pick;
            }
            if ($valid === []) {
                continue;   // チェックが1つも残らない月は取込を呼ばない
            }

            $result = $service->import($sync, SheetDiffCheck::editsFor($indexes, $valid));
            if (($result['error'] ?? null) !== null) {
                $errors[] = $label.'：'.$result['error'];

                continue;
            }
            $done[] = $label.'：'.trim((string) ($result['status'] ?? ''));
        }

        return redirect($back)
            ->with('diff_done', $done)
            ->with('diff_errors', $errors);
    }

    /** いちばん新しい受け取り時刻（秒）と、画面に出す書き方。 */
    private function latestReceived(string $office): array
    {
        $at = SheetSync::where('office', $office)->max('received_at');
        $c = $at ? Carbon::parse($at) : null;

        return ['ts' => $c ? $c->getTimestamp() : 0, 'label' => $c ? $c->format('n月j日 G:i') : ''];
    }

    /**
     * フォームで送られた拠点（POST）。受信箱の画面と同じ決まり＝管理者以上は選べる・それ以外は自分の拠点。
     * ⚠ OfficeScope::filterSingle は URL の ?office= しか見ないので、POST 用にここで同じことをする。
     */
    private function officeFromInput(Request $request): string
    {
        $sent = trim((string) $request->input('office', ''));
        if (OfficeScope::canSeeAll() && $sent !== '' && in_array($sent, OfficeScope::options(), true)) {
            return $sent;
        }

        return OfficeScope::mine();
    }
}
