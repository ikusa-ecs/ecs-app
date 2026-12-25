<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\SheetSync;
use App\Support\AccountRequestIntake;
use App\Support\ChatworkClient;
use App\Support\ChatworkMentions;
use App\Support\ChatworkRooms;
use App\Support\ImportContents;
use App\Support\MonthlySheetReader;
use App\Support\SheetIdCheck;
use App\Support\OfficeScope;
use App\Support\SheetSyncNotice;
use App\Support\SheetWishColumn;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * アサイン表の自動受け取り（2026-09-10 baba要望）。
 *
 * 【なぜ要るか】
 * ECSとアサイン表の二重管理をしていて、**どこまでECSに反映したか分からない**のが困りごと。
 * 毎朝スプレッドシート側の仕掛け（GAS）がアサイン表の中身を送ってきて、
 * ECSは受信箱に置く。人は「変わったところ」だけを見て、承認したものを反映する。
 *
 * 【入口が2つある】
 *  ・POST /sheet-sync … 機械が叩く（ログインの外側・合言葉で門を作る）
 *  ・GET  /sheet-inbox … 人が見る（管理者以上）
 *
 * ⚠ 届いた時点で**ECSのデータは1文字も変わらない**。ここは受信箱に置くだけ。
 *   反映は人が「アサイン表の取込」の画面で押したときだけ動く
 *   ＝勝手に反映すると、ECS側で人が直した内容を機械が上書きしてしまう。
 *
 * ⚠ この入口はログインの門の外にある。9/7に見つかった権限の穴（門の付け忘れ・
 *   public に置いたファイル）と同じ失敗をしないよう、次の3つで守る。
 *   ①合言葉（config('ecs.sheet_sync_token')）が一致しないと何もしない
 *   ②合言葉を決めていなければ入口そのものを閉じる（書き忘れが事故にならない）
 *   ③できるのは「受信箱に置くこと」だけ＝案件・アサインは書き換わらない
 *     （例外＝スタッフのアカウント発行依頼 kind=accounts・2026-12-25。正本 AccountRequestIntake）
 */
class SheetSyncController extends Controller
{
    /**
     * ECSの案件IDをアサイン表の何行目に書き戻すか（1はじまり・2026-09-15 baba指定）。
     *
     * ⚠ **行を増やさない。** アサイン表は行の位置でレイアウトが決まっているので、
     *   途中に挿し込むと全部ずれる。100行目より下は今も空いているので、そこを使う。
     * ⚠ 変えるときはここだけ直す（GASの手順書にもこの数字を書いてある）。
     */
    public const ID_ROW = 100;

    /**
     * 拠点ごとに書き戻す行を変えるとき（2026-12-10 大阪＝135行目。げんきさん回答）。
     * 大阪の表は100行目が「エントリーしてくれた人の枠」とかぶるため。ここに無い拠点は ID_ROW（100）。
     * ⚠ GASは ECS が返す idRow の行に書くので、ここを直せばGASは直さなくてよい。
     */
    public const ID_ROWS = ['大阪' => 135];

    /** この拠点のアサイン表で、案件IDを書き戻す行（1はじまり）。 */
    public static function idRowFor(?string $office): int
    {
        return self::ID_ROWS[(string) $office] ?? self::ID_ROW;
    }

    /** いま受け取っている表の、案件IDの行（receive で拠点が決まったら入れる）。 */
    private int $idRow = self::ID_ROW;

    /**
     * 毎朝スプレッドシートから届く入口（ログインの外側）。
     *
     * 送ってもらう形（JSON）：
     *   { token: '合言葉', book: 'ファイル名', tab: '202610', office: '東京',
     *     rows: [[1行目の列...], [2行目の列...], ...] }
     */
    public function receive(Request $request)
    {
        $expected = (string) config('ecs.sheet_sync_token');
        if ($expected === '') {
            // 合言葉を決めていない＝この機能は使わない。何が届いても受け取らない。
            return response()->json([
                'ok' => false,
                'message' => 'アサイン表の自動受け取りは、いま止まっています（合言葉が設定されていません）。',
            ], 404);
        }

        // ⚠ 文字列の比較は hash_equals を使う（1文字ずつ当てられるのを防ぐ）。
        $given = (string) ($request->input('token') ?? $request->header('X-ECS-Token', ''));
        if (! hash_equals($expected, $given)) {
            return response()->json(['ok' => false, 'message' => '合言葉が違います。'], 403);
        }

        // 毎朝の「まとめ報告」（2026-09-15 baba要望）。GASが全部送り終わったあとに1回だけ叩く。
        // ⚠ **わざとURLを増やしていない。** CSRFの除外は bootstrap/app.php に1つ（sheet-sync）だけ、
        //   という決まりを守るため。入口が増えるほど、守り忘れる場所が増える。
        if ($request->input('kind') === 'report') {
            return $this->handleReport($request);
        }

        // スタッフのアカウント発行依頼（2026-12-25 小沼さん）。⚠ これだけは受信箱に置かず、その場で名簿に足して案内を送る。
        //   作れるのはスタッフだけ・1日の上限あり（正本 AccountRequestIntake）。URLを増やさないのは上と同じ理由。
        if ($request->input('kind') === 'accounts') {
            return $this->handleAccounts($request);
        }

        // 縮めて送られてきたとき（rows_gz）は、ここで元の rows に戻す（2026-10-05）。
        // ⚠ 11月のタブが大きく、本番の受付（nginx）が「大きすぎる」（413）で門前払いしていた。
        //   GASは rows を gzip＋base64 にして送る。ここより下は、今までどおり rows を見るだけ。
        // ⚠ rows のまま送ってくる古いGASも、そのまま受け取れる（貼り替えが遅れても止まらない）。
        if ($request->filled('rows_gz') && ! $request->has('rows')) {
            $rows = self::unpackRows((string) $request->input('rows_gz'));
            if ($rows === null) {
                return response()->json([
                    'ok' => false,
                    'message' => '縮めて送られてきた中身（rows_gz）を元に戻せませんでした。GASのコードが新しい版か確かめてください。',
                ], 422);
            }
            $request->merge(['rows' => $rows]);
        }

        $data = $this->check($request, [
            'book' => ['nullable', 'string', 'max:200'],
            'tab' => ['required', 'string', 'max:40'],
            'office' => ['nullable', 'string', 'max:20'],
            // シートの中身。1行＝列の配列。
            'rows' => ['required', 'array', 'min:2', 'max:3000'],
            'rows.*' => ['array'],
        ]);

        // 何年何月ぶんか。タブ名（202610 など）から読む。
        // ⚠ 読み方の正本は MonthlySheetReader（CSVのファイル名から読むのと同じもの）。
        $period = MonthlySheetReader::periodFromFilename((string) $data['tab']);
        if ($period === null) {
            return response()->json([
                'ok' => false,
                'message' => 'タブ名「'.$data['tab'].'」から何年何月ぶんかを読み取れませんでした。'
                    .'日程に年が書かれていないため、年が分からないと取り込めません。'
                    .'タブ名を 202610 のような形にしてください。',
            ], 422);
        }

        // 拠点。知らない拠点名が届いたら受け取らない（勘で東京にしない）。
        $office = trim((string) ($data['office'] ?? '')) ?: '東京';
        if (! in_array($office, OfficeScope::options(), true)) {
            return response()->json([
                'ok' => false,
                'message' => '知らない拠点名です：'.$office,
            ], 422);
        }

        // 行の中身は文字にそろえる（数字や日付で届いても、CSVと同じ「文字の表」として扱う）。
        $rows = array_values(array_map(
            fn ($row) => array_values(array_map(
                fn ($cell) => is_scalar($cell) ? (string) $cell : '',
                is_array($row) ? $row : []
            )),
            $data['rows']
        ));

        $ym = sprintf('%04d-%02d', $period['year'], $period['month']);
        // ⚠ 100行目（ECSが書き戻す案件ID）は「中身が変わったか」に数えない（2026-09-30 baba
        //   「全部取り込んだのにまた差分が出てる」）。取り込んだあとGASがIDを書くと、次の朝それだけで
        //   「変わった」になり、受信箱が同じ月をまた「確認が要る」に戻していた。
        $this->idRow = self::idRowFor($office);
        $fingerprint = $this->fingerprintOf($rows);
        $now = Carbon::now();

        $sync = SheetSync::firstOrNew(['office' => $office, 'period' => $ym]);
        // 前回と同じ中身なら「変わった日時」は動かさない（＝人に見せる用が無い）。
        // ⚠ 前回の中身そのもの（rows）からも同じ決まりで計算して比べる＝9/30より前に残した
        //   fingerprint（100行目込み）でも、IDを書いただけの月を「変わった」にしない。
        $changed = $sync->fingerprint !== $fingerprint
            && ! (is_array($sync->rows) && $this->fingerprintOf($sync->rows) === $fingerprint);

        // 100行目に書いてもらうID（GASは「送る → 返したIDを書く」の順）。
        // ⚠ 受け取った中身はIDを書く「前」のもの。ECSが持つ中身にも、返したIDをその場で書き込んでおく
        //   （2026-09-30）＝次に取り込むとき、GASがIDを書いた後のシートと同じ中身で判定できる。
        // 前回取り込んでからシートの中身（100行目を除く）が変わっていなければ、ブロックは動いていない＝前回の記録をそのまま使ってよい。
        $sheetSame = $sync->exists && $sync->applied_at !== null && ! $changed
            && ($sync->changed_at === null || ! $sync->changed_at->greaterThan($sync->applied_at));
        $ids = $this->idsForSheet($rows, $period, (array) ($sync->project_ids ?? []), (array) ($sync->id_changes ?? []), $sheetSame);
        $stored = $rows;
        if ($ids !== []) {
            $stored[$this->idRow - 1] = array_pad($stored[$this->idRow - 1] ?? [], max(array_map('intval', array_keys($ids))) + 1, '');
            foreach ($ids as $col => $id) {
                $stored[$this->idRow - 1][(int) $col] = (string) $id;
            }
            for ($r = 0; $r < $this->idRow - 1; $r++) {
                $stored[$r] ??= [];   // 100行目より上の行が足りないときの穴埋め（読み取りは行の並びで見るため）
            }
            ksort($stored);
            $stored = array_values($stored);
        }

        $sync->fill([
            'source' => 'gas',
            'book' => $data['book'] ?? null,
            'tab' => $data['tab'],
            'rows' => $stored,
            'case_count' => $this->countCases($rows),
            'fingerprint' => $fingerprint,
            'received_at' => $now,
        ]);
        if ($changed) {
            $sync->changed_at = $now;
        }
        $sync->save();

        return response()->json([
            'ok' => true,
            'period' => $ym,
            'office' => $office,
            'cases' => $sync->case_count,
            // 前回と中身が違ったか（GAS側のログに出す用）。
            'changed' => $changed,
            // ECSの案件IDの対応表（2026-09-15 baba要望）。{ "列番号(0はじまり)": "P-2026-0012" }。
            // GASはこれを受け取って、アサイン表の**100行目**の同じ列に書き込む。
            // ⚠ まだ一度も取り込んでいない月は空。取り込んだあと、次の朝から入る。
            // ⚠ 行を増やさない（100行目より下は空いている、という baba の指定）。
            // ⚠ 2026-09-29 から、**いまのシートのブロックと合うIDだけ**返す（baba「IDがばらばら」）。
            //   取り込んだあとにブロックを足す・並べ替えると、前回の「列 → ID」がずれて隣のブロックに付いていた。
            //   合わないIDが書かれている列には '' を返す＝GASがその欄を空にする（次の取込で正しいIDが入る）。
            'projectIds' => (object) $ids,
            'idRow' => $this->idRow,
            // 名簿の「希望」の列（2026-11-04 小沼さん要望）。GASは row 行目・col 列目（どちらも1はじまり）から下へ values を書く。
            // ⚠ スタッフだけ。社員・見つからない名前は ''。見出しが「希望」でなければ values は空＝何も書かない。
            'wishes' => [
                'row' => SheetWishColumn::FIRST_ROW,
                'col' => SheetWishColumn::WISH_COL + 1,
                'values' => SheetWishColumn::valuesFor($rows, $ym),
            ],
            'message' => $changed
                ? '受け取りました（前回と中身が変わっています）。'
                : '受け取りました（前回と同じ中身です）。',
        ]);
    }

    /** シートの中身の指紋（100行目＝ECSが書き戻す案件IDは除く）。 */
    private function fingerprintOf(array $rows): string
    {
        unset($rows[$this->idRow - 1]);
        // ⚠ K列（希望）・L列（割合）の名簿はECSが毎朝書く数なので、「変わった」に数えない（2026-11-04）。
        $rows = SheetWishColumn::blankOut($rows);

        return hash('sha256', json_encode(array_values($rows), JSON_UNESCAPED_UNICODE));
    }

    /**
     * 書き戻すIDの表を、いまのシートの中身で確かめてから作る（2026-09-29）。
     *
     * ・前回の対応表の「列 → ID」が、その列のブロックと合う（日付かコンテンツ）→ そのIDを返す
     * ・合わない／その列にブロックが無い → 返さない
     * ・シートの100行目に、そのブロックと合わないIDが書いてある → '' を返す（GASが空にする）
     * 正本の判定＝App\Support\SheetIdCheck。
     *
     * @param  array<int|string, string>  $mapped
     * @return array<string, string>
     */
    private function idsForSheet(array $rows, array $period, array $mapped, array $changes = [], bool $sheetSame = false): array
    {
        $out = [];
        $contents = new ImportContents;
        $cases = MonthlySheetReader::read($rows)['cases'];

        // 同じIDが2か所以上に書いてある＝ブロックをコピーしてIDまで写った（2026-09-30）。
        // 日付とコンテンツが両方合うブロックが1つだけならそこが元＝他（コピー）のIDは消させる。
        // 決められなければ、どれも消さない（取込の下見で人が決める＝取り込むと id_changes で直る）。
        $colsById = [];
        foreach ($cases as $case) {
            $v = trim((string) ($rows[$this->idRow - 1][(int) ($case['col'] ?? -1)] ?? ''));
            if ($v !== '') {
                $colsById[$v][] = $case;
            }
        }
        $copyCols = [];
        foreach ($colsById as $id => $list) {
            if (count($list) < 2 || ! ($p = Project::find($id))) {
                continue;
            }
            $fit = array_values(array_filter($list, fn ($c) => SheetIdCheck::fitsStrict($p,
                MonthlySheetReader::completeDate((string) ($c['fields']['日程'] ?? ''), $period),
                (string) ($c['fields']['コンテンツ'] ?? ''), $contents)));
            if (count($fit) === 1) {
                foreach ($list as $c) {
                    if (($c['col'] ?? null) !== ($fit[0]['col'] ?? null)) {
                        $copyCols[(int) $c['col']] = true;
                    }
                }
            }
        }

        // 同じシートの全ブロック（IDが別のブロックのものか確かめるのに使う・SheetIdCheck::claimedByOther）。
        $blocks = array_map(fn ($c) => [
            'col' => isset($c['col']) ? (int) $c['col'] : null,
            'date' => MonthlySheetReader::completeDate((string) ($c['fields']['日程'] ?? ''), $period),
            'content' => (string) ($c['fields']['コンテンツ'] ?? ''),
            'client' => (string) ($c['fields']['顧客名(代理店名)'] ?? ''),
        ], $cases);

        foreach ($cases as $case) {
            $col = (int) ($case['col'] ?? -1);
            if ($col < 0) {
                continue;
            }
            $date = MonthlySheetReader::completeDate((string) ($case['fields']['日程'] ?? ''), $period);
            $content = (string) ($case['fields']['コンテンツ'] ?? '');
            $client = (string) ($case['fields']['顧客名(代理店名)'] ?? '');

            // ⚠ **シートに書いてあるIDが合っていれば、それが正**（触らない）。
            //   ブロック（列）を並べ替えると、IDはブロックと一緒に動く。一方「前回の列 → ID」の記録は古い位置のまま。
            //   同じ日のブロックどうしを入れ替えると、古い記録のIDも「日付が同じ＝合っている」に見えるので、
            //   記録を先に使うと正しいIDを隣のIDで上書きしてしまう（2026-09-30 に見つけた）。
            $onSheet = trim((string) ($rows[$this->idRow - 1][$col] ?? ''));
            // 取込で「このIDから別の案件へ」つなぎ直した列（手でつないだ等）。まだ古いIDが書いてあれば書き換える。
            // ⚠ 古いIDがもう無い（ブロックが動いた）ときは触らない。
            $chg = $changes[(string) $col] ?? ($changes[$col] ?? null);
            // ⚠ 書き換え先が「ほかの列がはっきり指している案件」なら使わない（2026-12-03 12/4 ヒラクエ）。
            //   古いメモ（0999→0998）が残っていて、BB列の 0999 が毎朝 AR列の 0998 に書き換わり、翌朝空にされていた。
            if (is_array($chg) && $onSheet === (string) ($chg['from'] ?? '')
                && ($toP = Project::find((string) ($chg['to'] ?? '')))
                && ! SheetIdCheck::claimedByOther($toP, $col, $date, $content, $client, $blocks, $contents)) {
                // ⚠ 空だった列（from＝''）は、ブロックが動いて別のブロックになっていないか、日付かコンテンツで確かめる。
                if ($onSheet !== '' || SheetIdCheck::fits($toP, $date, $content, $contents)) {
                    $out[(string) $col] = $toP->id;

                    continue;
                }
            }
            if ($onSheet !== '' && isset($copyCols[$col])) {
                $out[(string) $col] = '';   // コピーで写ったID＝消させる（元のブロックのIDは残る）

                continue;
            }
            if ($onSheet !== '') {
                $p = Project::find($onSheet);
                // 同じ日でも、その案件をシートの別のブロックがしっかり指していれば、ここのIDはずれている（2026-10-19 11/20餅つき）。
                if (! $p || ! SheetIdCheck::fits($p, $date, $content, $contents)
                    || SheetIdCheck::claimedByOther($p, $col, $date, $content, $client, $blocks, $contents)) {
                    $out[(string) $col] = '';   // ずれたID・消した案件のID＝空にさせる
                }

                continue;
            }

            // 100行目が空のときだけ、前回の記録で埋める（日付とコンテンツの両方が合うときだけ）。
            $want = (string) ($mapped[(string) $col] ?? ($mapped[$col] ?? ''));
            $wantP = $want !== '' ? Project::find($want) : null;
            // ⚠ シートが前回の取込から変わっていないなら、記録をそのまま信じる（手でつないだ＝名前が違う行も書く）。
            if ($wantP && ! isset($colsById[$wantP->id])
                && ($sheetSame || SheetIdCheck::fitsStrict($wantP, $date, $content, $contents))) {
                $out[(string) $col] = $wantP->id;
            }
        }

        return $out;
    }

    /**
     * 入力の確かめ。⚠ **必ずJSONで返す**（2026-09-15 に直した）。
     *
     * 【なぜ自前でやるか】
     * `$request->validate()` は、入力が合わないと**画面に戻そうとして転送する**。
     * この入口は機械（GAS）しか叩かないので、転送された先がログイン画面になり、
     * GASには「HTMLが返ってきた」としか分からなかった（2026-09-15 に実際に踏んだ。
     * ログに `<!DOCTYPE html>… ECS ログイン` と出て、何が悪いのか分からなかった）。
     *
     * ⚠ 機械用の入口は、失敗しても必ず機械が読める形で返すこと。
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    /**
     * 縮めた rows（gzip＋base64）を元の配列に戻す。戻せなければ null。
     * ⚠ 元に戻したあとの大きさに上限を付ける（小さい中身を送って巨大にふくらませる悪さを防ぐ）。
     */
    public const UNPACKED_MAX_BYTES = 30 * 1024 * 1024;

    public static function unpackRows(string $packed): ?array
    {
        $bin = base64_decode($packed, true);
        if ($bin === false || $bin === '') {
            return null;
        }
        $json = @gzdecode($bin, self::UNPACKED_MAX_BYTES);
        if ($json === false) {
            return null;
        }
        $rows = json_decode($json, true);

        return is_array($rows) ? $rows : null;
    }

    private function check(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            throw new HttpResponseException(response()->json([
                'ok' => false,
                'message' => '送られてきた中身が合いません：'
                    .implode(' / ', $validator->errors()->all()),
                'errors' => $validator->errors()->toArray(),
            ], 422));
        }

        return $validator->validated();
    }

    /**
     * 毎朝の「まとめ報告」をチャットワークへ1通流す（2026-09-15 baba要望）。
     *
     * 【なぜ月ごとではないか】
     * 届くのは今月〜2027年6月ぶん＝10か月ぶん。月ごとに知らせると毎朝10通になって、
     * 誰も読まなくなる。GAS側で数えてから、**1日1通**にまとめる。
     *
     * ⚠ 知らせに失敗しても 200 を返す（GAS側を止めない）。
     *   受け取りそのものは済んでいるので、チャットに出ないだけの話にする。
     */
    private function handleAccounts(Request $request)
    {
        $data = $this->check($request, [
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.row' => ['required', 'integer', 'min:1'],
            'rows.*.name' => ['nullable', 'string', 'max:255'],
            'rows.*.kana' => ['nullable', 'string', 'max:255'],
            'rows.*.email' => ['nullable', 'string', 'max:255'],
            'rows.*.office' => ['nullable', 'string', 'max:50'],
            'rows.*.note' => ['nullable', 'string', 'max:500'],
        ]);
        $results = AccountRequestIntake::run($data['rows']);

        // 報告を送れなくても、登録と案内は済んでいる＝結果は必ず返す（返さないとチェックが付かない）。
        try {
            $body = AccountRequestIntake::report($results);
            $room = ChatworkRooms::for(ChatworkRooms::ACCOUNT_ISSUE);
            $client = new ChatworkClient;
            if ($body !== null && $room !== '' && $client->hasToken()) {
                $client->postMessage($room, ChatworkMentions::prefix(ChatworkRooms::ACCOUNT_ISSUE, $body));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['ok' => true, 'results' => array_map(
            fn ($r) => ['row' => $r['row'], 'done' => $r['done'], 'sent' => $r['sent'], 'message' => $r['message']], $results)]);
    }

    private function handleReport(Request $request)
    {
        $data = $this->check($request, [
            'office' => ['nullable', 'string', 'max:20'],
            'sent' => ['nullable', 'integer', 'min:0', 'max:999'],
            'changed' => ['nullable', 'integer', 'min:0', 'max:999'],
            'changedPeriods' => ['nullable', 'array', 'max:50'],
            'changedPeriods.*' => ['string', 'max:20'],
            'wrote' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'errors' => ['nullable', 'array', 'max:50'],
            'errors.*' => ['string', 'max:300'],
        ]);

        $posted = SheetSyncNotice::morningReport([
            'office' => trim((string) ($data['office'] ?? '')) ?: '東京',
            'sent' => (int) ($data['sent'] ?? 0),
            'changed' => (int) ($data['changed'] ?? 0),
            'changedPeriods' => array_values($data['changedPeriods'] ?? []),
            'wrote' => (int) ($data['wrote'] ?? 0),
            'errors' => array_values($data['errors'] ?? []),
        ]);

        return response()->json([
            'ok' => true,
            'posted' => $posted,
            'message' => $posted
                ? 'チャットワークに知らせました。'
                : 'チャットワークの設定が無いので、知らせは送っていません（受け取りは済んでいます）。',
        ]);
    }

    /** 受信箱の一覧（人が見る画面）。 */
    public function inbox(Request $request)
    {
        // 拠点のしぼり込みは他の画面と同じ決まり（はじめは自分の拠点）。正本＝OfficeScope。
        // ⚠ ここは filterSingle＝必ずどこか1拠点（「全拠点」は無し）。
        //   受け取ったシートは拠点ごとに別物なので、混ぜて出すと取り違えのもとになる。
        $office = OfficeScope::filterSingle($request);

        $rows = SheetSync::where('office', $office)->orderBy('period')->get();

        return view('sheet_inbox', [
            'rows' => $rows,
            'offices' => OfficeScope::options(),
            'office' => $office,
            // 合言葉を決めていなければ、まだ届かない（画面で理由が分かるように）。
            'ready' => (string) config('ecs.sheet_sync_token') !== '',
        ]);
    }

    /**
     * 読めた案件の数。
     * ⚠ 数え方は MonthlySheetReader の1か所（画面用に別の数え方を作らない）。
     */
    private function countCases(array $rows): int
    {
        if (! MonthlySheetReader::looksLikeMonthlySheet($rows)) {
            return 0;
        }

        return count(MonthlySheetReader::read($rows)['cases']);
    }
}
