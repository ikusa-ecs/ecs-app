<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\Project;
use App\Models\ProjectShare;
use App\Models\SheetSync;
use App\Support\AssignmentRole;
use App\Support\AssignmentStamp;
use App\Support\ClientName;
use App\Support\CsvText;
use App\Support\EcsMaster;
use App\Support\ImportContents;
use App\Support\Headcount;
use App\Support\MonthlySheetReader;
use App\Support\OfficeScope;
use App\Support\PersonLookup;
use App\Support\ProjectFieldLabels;
use App\Support\ProjectImportColumns;
use App\Support\RequiredCountEstimate;
use App\Support\ScheduleMark;
use App\Support\SheetDiff;
use App\Support\SheetIdCheck;
use App\Support\SheetSkipMemory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 過去案件のCSV一括取込（/past-import）。2026-08-24 baba要望。
 *
 * 【これからの案件の取込（/project-import）と何が違うか】
 *  ・アサインも一緒に入れる … CSVの D／MC／OP／スタッフ の列に書かれた氏名を
 *    名簿と突き合わせて assignments に「確定」で登録する。
 *    （/project-import は「その時点ではDが決まっていない」ので取り込まない決まり）
 *  ・案件の状態は「確定」／スタッフに公開済み … 過去の実績なので、本人が自分の
 *    アサイン履歴として見られるようにする（baba確定）。
 *  ・同じ案件は上書き … 取り込み直しができるように。判定は
 *    「開催日・コンテンツ名・顧客名・集合時間」が全部同じかどうか。
 *    1つでも違えば別案件として新しく作る（同じ日・同じコンテンツでも顧客が違えば別案件）。
 *    ⚠ CSVの「No.」列は単なる行番号なので、判定には使わない（baba確認）。
 *
 * 【列の読み替え】
 *  App\Support\ProjectImportColumns を共用する＝アサイン表のリストのシートを
 *  そのままCSVにして入れられる。ECSに対応する項目が無い列は取り込まず、
 *  「取り込まなかった列」として画面に出す。
 */
class PastProjectImportController extends Controller
{
    /**
     * この表の扱い（2026-08-26 baba要望）。
     *
     * 【なぜ2つ要るか】
     * 同じ「アサイン表」を取り込むのに、終わった案件とこれからの案件で入れ方が正反対になる。
     *   ・終わった案件 … 実績なので 確定・公開済み・募集しない／アサインも確定
     *   ・これからの案件 … まだ動くので 調整中・未公開・募集する／アサインは仮
     * これが選べないと「これからの10月のアサイン表を入れると全部確定になってしまう」か
     * 「案件CSV取込では人が入らない」かの二択になる（baba指摘のジレンマ）。
     *
     * ⚠ CSVの読み取りは1か所のまま。切り替わるのは「入れるときの値」だけ。
     */
    /**
     * 取込中に見つかった「コンテンツ台帳に無い名前」（過去の取込のとき）。
     * キー＝名前で重ねて持つ＝同じ名前が何件あっても一覧には1回だけ出す。
     *
     * @var array<string, true>
     */
    private array $newContentNames = [];

    /** シートのコンテンツ名 → 台帳（1回の取込で台帳を読むのは1回だけ）。 */
    private ?ImportContents $importContents = null;

    public const MODE_PAST = '過去';

    public const MODE_FUTURE = 'これから';

    /** 「項目だけ入れる」で、一緒に入れないと中身がずれる項目（2026-10-28）。 */
    private const ONLY_ALSO = [
        'required_count' => ['required_count_min', 'count_tentative'],
        'ikusa_count' => ['ikusa_count_min'],
        'team_count' => ['team_tentative'],
    ];

    /** 取込画面。?sync=番号 が付いていれば、受信箱に届いた中身を読んで開く。 */
    public function show(Request $request)
    {
        // 受信箱から開いたとき（毎朝スプレッドシートから届いたもの）。null＝ふだんの取込画面。
        $sync = $this->syncFromRequest($request);

        // CSVを選んだときの下見（誰が入る／名簿に無い）はサーバーの preview がまとめて返す
        // ＝読み取りの決まりを1か所にするため。画面へ渡すのは「どの拠点の案件として入れるか」だけ。
        return view('past_import', [
            // ⚠ 他拠点のアサイン表を、東京の人が代わりに取り込むことがある（2026-08-25 baba）。
            //   取り込んだ人の拠点で決め打ちにすると、東北の案件が東京の案件として入ってしまう。
            'offices' => OfficeScope::options(),
            'myOffice' => OfficeScope::filterSingle(request()),
            // 終わった案件か、これからの案件か（既定＝今までどおり「過去」）。
            'modePast' => self::MODE_PAST,
            'modeFuture' => self::MODE_FUTURE,
            // ⚠ 受信箱の「今月以降」のシートは、既定を**これからの案件**にする。
            //   過去あつかいで入れると、確定・公開済みになってスタッフ全員に見えてしまう。
            'sync' => $sync,
            // ⚠ ただし**先月以前のシート**は実績なので、既定を「過去」にする（2026-09-16 baba要望）。
            //   2023年からのアサイン表をまとめて取り込むため、受信箱にも過去の月が並ぶようになった。
            //   ここを直さないと、20ファイルぶん毎回「過去」を選び直すことになり、
            //   1回でも選び忘れると**終わった案件がスタッフに「これからの募集」として見えてしまう**。
            'syncIsPast' => $sync !== null && (string) $sync->period < Carbon::now()->format('Y-m'),
        ]);
    }

    /**
     * 受信箱から読むときの1件（?sync=番号／POSTの sync=番号）。
     *
     * ⚠ 見つからない番号は「無かったこと」にする（null）。エラーにすると、
     *   古いURLを開いただけで取込画面そのものが使えなくなる。
     */
    private function syncFromRequest(Request $request): ?SheetSync
    {
        $id = (int) $request->input('sync', 0);

        return $id > 0 ? SheetSync::find($id) : null;
    }

    /**
     * CSVを読んで、過去案件とそのアサインを登録する。
     *
     * 2つの形を自動で見分ける（2026-08-25 baba要望）：
     *   ・list形式   … 1案件＝1行（202601_list のようなシート）
     *   ・月シート形式 … 1案件＝横1ブロック（202701 のような月ごとのシート）
     * どちらも同じ処理に流し込むため、読み取ったあとは「見出し＋値」の形にそろえる。
     */
    /**
     * CSVを読んで「1案件＝1件」の配列にそろえる。取込（import）と下見（preview）の共通部分。
     *
     * 2つの形を自動で見分ける（2026-08-25 baba要望）：
     *   ・list形式   … 1案件＝1行（202601_list のようなシート）
     *   ・月シート形式 … 1案件＝横1ブロック（202701 のような月ごとのシート）
     *
     * ⚠ ここを共通にしているのは、画面の下見とサーバーの取込で結果が食い違わないようにするため。
     *   （以前は画面側にも同じ読み取りをJavaScriptで書いていて、片方だけ直す事故が起きやすかった）
     *
     * @return array{error: ?string, isMonthly: bool, period: ?array{year:int,month:int},
     *               entries: list<array{label:string, header:list<string>, row:list<string>, people:?list<array{name:string,role:string}>}>,
     *               unmapped: list<string>}
     */
    private function readCsv(Request $request): array
    {
        $fail = fn (string $message) => [
            'error' => $message, 'isMonthly' => false, 'period' => null, 'entries' => [], 'unmapped' => [],
            'sync' => null,
        ];

        // ③受信箱から … 毎朝スプレッドシートから届いたもの（2026-09-10 baba要望）。
        // ⚠ ファイルを選ぶ・貼り付けるのと**まったく同じ道**を通す＝読み取りの決まりを増やさない。
        //   届いた中身は「行×列」の形でそのまま持ってあるので、CSVを読んだ結果と同じ形になる。
        $sync = $this->syncFromRequest($request);
        // 案件IDの行は拠点で違う（大阪＝135行目・2026-12-10）。受信箱からならその拠点、そうでなければ取り込み先の拠点。
        $this->idRow = SheetSyncController::idRowFor($sync ? $sync->office : $this->targetOffice($request));

        // 入れ方は2通り（2026-08-27 baba要望）。
        //   ①ファイルを選ぶ … スプレッドシートからCSVで落としたもの
        //   ②貼り付ける   … スプレッドシートでセルをコピーして貼ったもの（タブ区切り）
        // ⚠ 読み取りから先は**まったく同じ道**を通す。ここで分かれるのは「文字をどう取るか」と
        //   「何年何月ぶんか」の決め方だけ＝2つの読み取りを持たない（食い違いの元）。
        // ⚠ 貼り付けた文字は trim しない（2026-08-31）。選んだ範囲の左端が空のセルだと
        //   1行目がタブで始まり、それを削ると**1行目だけ列が1つずれる**＝見出しと中身が食い違う。
        //   空かどうかの判定だけ trim する。（Laravel の自動トリムも bootstrap/app.php で外してある）
        $pasted = (string) $request->input('paste', '');
        $isPaste = trim($pasted) !== '' && $request->file('csv') === null;

        if ($sync !== null) {
            $rows = $sync->rows;
        } elseif ($isPaste) {
            // 貼り付けはタブ区切り。セルの中に改行やカンマが入っていても壊れない。
            $rows = CsvText::rowsPasted($pasted);
        } else {
            // ⚠ 1行ずつ str_getcsv に渡さないこと。備考などのセルに改行が入っていると
            //   行がずれて別の項目を読んでしまう（2026-08-25 に実際に踏んだ）。
            //   CsvText::rows は引用符の中の改行を正しく扱う。文字コードも吸収する。
            $rows = CsvText::rows((string) file_get_contents($request->file('csv')->getRealPath()));
        }

        if (count($rows) < 2) {
            return $fail($isPaste
                ? '貼り付けた中身が1行しかありません。アサイン表の案件のかたまり（縦1列ぶん）を選んでコピーしてください。'
                : 'CSVにデータ行がありません（1行目の見出しのみ、または空です）。');
        }

        $isMonthly = MonthlySheetReader::looksLikeMonthlySheet($rows);
        $entries = [];
        $unmapped = [];

        // 月シートの日程は「9月1日(火)」と年が書かれていないので、年月を別に決める。
        //   ファイル … 名前から読む（落とすと「〇〇 - 202701.csv」のようにシート名が入る・2026-08-25 baba）
        //   貼り付け … 名前が無いので、画面で選んでもらう
        $period = null;
        if ($isMonthly) {
            if ($sync !== null) {
                // 受信箱 … 届いたときにタブ名（202610 など）から決めた年月を持っている。
                $period = MonthlySheetReader::periodFromFilename((string) $sync->period);
            } else {
                $period = $isPaste
                    ? MonthlySheetReader::periodFromFilename((string) $request->input('period'))
                    : MonthlySheetReader::periodFromFilename($request->file('csv')->getClientOriginalName());
            }
        }

        if ($isMonthly && $period === null) {
            return $fail($isPaste
                ? '「何年何月ぶんか」を選んでください。アサイン表の日程には年が書かれていないため、'
                    .'年が分からないと取り込めません。'
                : 'このCSVは月ごとのアサイン表に見えますが、ファイル名から「何年何月ぶんか」が読み取れませんでした。'
                    .'日程に年が書かれていないため、年が分からないと取り込めません。'
                    .'ファイル名にシート名（例：202701）が入るように、スプレッドシートから'
                    .'「ファイル → ダウンロード → カンマ区切り形式」で落としたものをそのままお使いください。');
        }

        if ($isMonthly) {
            // 月シート＝項目名を探して読む（拠点で位置が少し違っても当たるように）。
            $read = MonthlySheetReader::read($rows);
            // ⚠ 同じIDが2か所以上にある＝ブロックをコピーしてIDまで写った（2026-09-30 baba「セールスが行をコピーして作ったら？」）。
            //   左にあるほうを使う、だと、コピーを元より左に置いたときに**コピーが元の案件を上書きする**。
            //   そこで「日付とコンテンツが両方合うブロック」が1つだけならそれが元＝そのブロックだけIDを使う。
            //   決められない（両方合う・どれも合わない）ときは、どのブロックもIDを使わない。
            $this->importContents ??= new ImportContents;
            $colsById = [];
            foreach ($read['cases'] as $case) {
                $sid = $this->ecsIdAt($rows, $case['col'] ?? null);
                if ($sid !== null) {
                    $colsById[$sid][] = $case;
                }
            }
            $dupOwner = [];   // 重なっているID => 使ってよいブロックの列（null＝どこも使わない）
            foreach ($colsById as $sid => $cases) {
                if (count($cases) < 2) {
                    continue;
                }
                $p = Project::find($sid);
                $fit = $p ? array_values(array_filter($cases, fn ($c) => SheetIdCheck::fitsStrict($p,
                    MonthlySheetReader::completeDate((string) ($c['fields']['日程'] ?? ''), $period),
                    (string) ($c['fields']['コンテンツ'] ?? ''), $this->importContents))) : [];
                $dupOwner[$sid] = count($fit) === 1 ? ($fit[0]['col'] ?? null) : null;
            }
            // 同じシートの全ブロック（IDが別のブロックのものか確かめるのに使う・SheetIdCheck::claimedByOther）。
            $blocks = array_map(fn ($c) => [
                'col' => $c['col'] ?? null,
                'date' => MonthlySheetReader::completeDate((string) ($c['fields']['日程'] ?? ''), $period),
                'content' => (string) ($c['fields']['コンテンツ'] ?? ''),
                'client' => (string) ($c['fields']['顧客名(代理店名)'] ?? ''),
            ], $read['cases']);
            foreach ($read['cases'] as $i => $case) {
                $ecsId = $this->ecsIdAt($rows, $case['col'] ?? null);
                $sheetId = $ecsId;   // 100行目に書いてあったそのままのID（あとで「別の案件につなぎ直した」かを見る）
                // 100行目が空なら、ECSが前回の取込で残した「列 → ID」の対応表も使う（2026-09-29）。
                // ⚠ IDがシートに書かれるのは「受け取ったあと」なので、書かれた朝に届いた中身にはまだ入っていない
                //   （P-2026-0315 がこれで新しい案件に見えた）。
                // ⚠ 対応表は列の位置で覚えているだけ（ブロックを入れ替えるとずれる）ので、日付が合うときだけ使う。
                $blockDate = MonthlySheetReader::completeDate((string) ($case['fields']['日程'] ?? ''), $period);
                $blockContent = (string) ($case['fields']['コンテンツ'] ?? '');
                // ⚠ 100行目のIDが「このブロックの案件」として合っているか確かめる（2026-09-29 baba「IDがばらばら」）。
                //   ブロックを足す・並べ替えると、IDが隣のブロックに付いていることがある＝合わないIDは使わない。
                $idMismatch = '';
                if ($ecsId !== null && array_key_exists($ecsId, $dupOwner) && $dupOwner[$ecsId] !== ($case['col'] ?? null)) {
                    $idMismatch = '⚠ 同じID「'.$ecsId.'」がシートの2か所以上にあります（行をコピーしたのかもしれません）。'
                        .'このブロックではIDを使わず、名前で探しました';
                    $ecsId = null;
                }
                if ($ecsId !== null) {
                    $byId = Project::find($ecsId);
                    if ($byId && ! SheetIdCheck::fits($byId, $blockDate, $blockContent, $this->importContents ??= new ImportContents)) {
                        $idMismatch = '⚠ シートの100行目のID「'.$ecsId.'」は別の案件（'
                            .optional($byId->start_date)->format('n/j').'『'.$byId->project_name.'』）を指しているので使いませんでした';
                        $ecsId = null;
                    } elseif ($byId && SheetIdCheck::claimedByOther($byId, $case['col'] ?? null, $blockDate, $blockContent,
                        (string) ($case['fields']['顧客名(代理店名)'] ?? ''), $blocks, $this->importContents)) {
                        // 同じ日でも、そのIDの案件はシートの別のブロックのもの（2026-10-19 11/20餅つき）。
                        $idMismatch = '⚠ シートの100行目のID「'.$ecsId.'」は、シートの別のブロックの案件（'
                            .optional($byId->start_date)->format('n/j').'『'.$byId->project_name.'』）なので使いませんでした';
                        $ecsId = null;
                    }
                }
                // 日付しか合わないIDは🔴で知らせて、はじめは取り込まない（2026-11-02 P-2026-0269 がBBQで上書きされた）。
                // ⚠ 取込で手でつなぎ直した列（id_changes の行き先がこのID）は、名前が違ってもそのまま信じる。
                $idWeak = '';
                if ($ecsId !== null && ($byId ?? null) && SheetIdCheck::onlyDateMatches($byId, $blockDate, $blockContent,
                    (string) ($case['fields']['顧客名(代理店名)'] ?? ''), $this->importContents)) {
                    $chg = $sync !== null && isset($case['col'])
                        ? (($sync->id_changes ?? [])[(string) $case['col']] ?? (($sync->id_changes ?? [])[(int) $case['col']] ?? null))
                        : null;
                    if (! (is_array($chg) && (string) ($chg['to'] ?? '') === $ecsId)) {
                        $idWeak = '🔴 シートの100行目のID「'.$ecsId.'」の案件（'.optional($byId->start_date)->format('n/j')
                            .'『'.$byId->project_name.'』'.($byId->client ? '／'.\App\Support\ClientName::withSama($byId->client) : '').'）とは、日付しか合いません（コンテンツも顧客も違います）。'
                            .'別の案件のIDが残っているかもしれないので、はじめは取り込みません。同じ案件ならチェックを入れてください。'
                            .'違う案件なら「別の案件＝ECSに無いので新しく登録する」を選んでください';
                    }
                }
                if ($ecsId === null && $idMismatch === '' && $sync !== null && isset($case['col'])) {
                    $mapped = (string) (($sync->project_ids ?? [])[(string) $case['col']] ?? (($sync->project_ids ?? [])[(int) $case['col']] ?? ''));
                    // ⚠ そのIDがシートの別のブロックにもう書いてあれば使わない（同じIDを2つのブロックに付けない）。
                    $mp = $mapped !== '' && ! isset($colsById[$mapped]) ? Project::find($mapped) : null;
                    // ⚠ 日付とコンテンツの両方が合うときだけ（同じ日のブロックを入れ替えると、日付だけでは見分けられない）。
                    // ⚠ ただし**前回取り込んでからシートが変わっていない**なら、ブロックは動いていない＝記録をそのまま信じる
                    //   （2026-09-30 baba「IDでつないだのに、また新しい案件と出る」＝手でつないだ行は名前が違うので
                    //    確かめ直すと合わない。IDが100行目に書かれる次の朝までの間も、つないだままにする）。
                    $sheetSame = $sync->applied_at !== null
                        && ($sync->changed_at === null || ! $sync->changed_at->greaterThan($sync->applied_at));
                    if ($mp && ($sheetSame || SheetIdCheck::fitsStrict($mp, $blockDate, $blockContent, $this->importContents))) {
                        $ecsId = $mp->id;
                    }
                }
                $entries[] = [
                    'label' => ($i + 1).'件目',
                    'header' => array_keys($case['fields']),
                    'row' => array_values($case['fields']),
                    'people' => $case['people'],
                    // 「メンバー」と書いてあるだけの空き枠の数（運営人数が空のときに使う）。
                    'slots' => $case['slots'] ?? 0,
                    // ブロックの左端の列（0はじまり）。ECSの案件IDをアサイン表へ
                    // 書き戻すときの目印（2026-09-15 baba要望）。取り込みには使わない。
                    'col' => $case['col'] ?? null,
                    // そのブロックの100行目に書き戻してあるECSの案件ID（2026-09-29 から照合に使う）。
                    'ecsId' => $ecsId,
                    // 100行目のIDが別の案件を指していて使わなかったとき、その知らせ（下見に出す）。
                    'idMismatch' => $idMismatch,
                    // 日付しか合わないIDでつながっている（🔴・はじめは取り込まない）。2026-11-02。
                    'idWeak' => $idWeak,
                    'sheetId' => $sheetId,
                ];
            }
            $unmapped = $read['unknownLabels'];
        } else {
            // list形式＝1行目が見出し。
            $header = array_shift($rows);
            $resolved = ProjectImportColumns::resolve($header);
            $unmapped = $resolved['unmapped'];
            foreach ($rows as $i => $row) {
                if (implode('', array_map('trim', $row)) === '') {
                    continue;
                }
                $entries[] = [
                    'label' => ($i + 2).'行目',
                    'header' => $header,
                    'row' => $row,
                    'people' => null,     // null＝D/MC/OP/スタッフの列から作る
                    'slots' => 0,
                ];
            }
        }

        return [
            'error' => null, 'isMonthly' => $isMonthly, 'period' => $period,
            'sync' => $sync,
            'entries' => $entries, 'unmapped' => $unmapped,
        ];
    }

    /**
     * 案件登録の「アサイン表から貼り付け」（POST /project-form/paste）。2026-08-27 baba要望。
     *
     * 【何をするか】
     * スプレッドシートで**1案件ぶんのかたまり**を選んでコピーし、案件登録画面に貼ると、
     * 各欄が埋まった状態になる。**登録はしない**（人が見て直してから保存を押す）。
     *
     * 【なぜ登録しないか】
     * 一括取込（この画面）は「まとめて入れる」ためのもの。こちらは「1件だけ足したい」ときのもので、
     * 貼ったあとに手で足す項目（ARENAの詳細など）があるため、フォームに流し込むところまでにする。
     *
     * ⚠ 読み取りは一括取込とまったく同じ道（readCsv → inspect → projectAttributes）を通す。
     *   ここに別の読み取りを書くと、片方だけ直して食い違う（この取込で何度も踏んでいる事故）。
     */
    public function pasteOne(Request $request)
    {
        $request->validate([
            'paste' => ['required', 'string'],
            // 貼り付けはファイル名が無いので「何年何月ぶんか」を画面から受け取る（例 2026-09）。
            'period' => ['nullable', 'string'],
        ]);

        $read = $this->readCsv($request);
        if ($read['error'] !== null) {
            return response()->json(['ok' => false, 'message' => $read['error']]);
        }
        if ($read['entries'] === []) {
            return response()->json([
                'ok' => false,
                'message' => '貼り付けた中身から案件を読み取れませんでした。'
                    .'アサイン表の「日程」「コンテンツ」「顧客名」が入っているかたまりごと選んでコピーしてください。',
            ]);
        }

        // 複数貼られていても、この入口は先頭の1件だけを使う（案件登録は1件ぶんの画面のため）。
        $entry = $read['entries'][0];
        $get = $this->cellReader($entry['header'], $entry['row']);
        $info = $this->inspect($read['period'], $get, [], $entry);

        $attrs = $this->projectAttributes(
            $get, $info['name'], $info['date'], $info['count'],
            $info['client'], $info['meetTime'], OfficeScope::filterSingle($request) ?: '東京'
        );

        // 案件登録フォームの欄名 => 値。
        // ⚠ ここに載せた欄だけが埋まる。案件に欄を足したときは、必要ならここにも1行足す。
        $fields = [
            'start_date' => $info['date'],
            'client' => $attrs['client'] ?? '',
            'location' => $attrs['location'] ?? '',
            'start_time' => $attrs['start_time'] ?? '',
            'end_time' => $attrs['end_time'] ?? '',
            'event_enter_time' => $attrs['event_enter_time'] ?? '',
            'event_start_time' => $attrs['event_start_time'] ?? '',
            'event_end_time' => $attrs['event_end_time'] ?? '',
            'required_count' => $info['count'],
            'guest_count' => $attrs['guest_count'] ?? '',
            'team_count' => $attrs['team_count'] ?? '',
            'format' => $attrs['format'] ?? '',
            'scale' => $attrs['scale'] ?? '',
            'sales_owner' => $attrs['sales_owner'] ?? '',
            'operation_place' => $attrs['operation_place'] ?? '',
            'assembly_type' => $attrs['assembly_type'] ?? '',
            'catering' => $attrs['catering'] ?? '',
            'audio_equipment' => $attrs['audio_equipment'] ?? '',
            'transport' => $attrs['transport'] ?? '',
            'lodging' => $attrs['lodging'] ?? '',
            'staff_role' => $attrs['staff_role'] ?? '',
            'ops_sheet_url' => $attrs['ops_sheet_url'] ?? '',
            'note' => $attrs['note'] ?? '',
            // 名前の違う欄（DBの列名と画面の欄名が違うもの）。
            'content_names' => $info['name'],
            'addtl' => $attrs['category'] ?? '',
            'yomi' => $attrs['yomi'] ?? '',
            'multi' => ($attrs['is_multi'] ?? false) ? 'あり' : '',
        ];

        // 空のものは送らない（画面の既定値を空で上書きしないため）。
        $fields = array_filter($fields, fn ($v) => $v !== null && $v !== '');

        // 貼ったのに入らなかった項目は知らせる（黙って落とすと気づけない）。
        return response()->json([
            'ok' => true,
            'fields' => $fields,
            'people' => array_map(fn ($p) => $p['name'], $entry['people'] ?? []),
            'slots' => $entry['slots'] ?? 0,
            'unmapped' => $read['unmapped'],
            'errors' => $info['errors'],
            'more' => count($read['entries']) - 1,
        ]);
    }

    /**
     * 1件ぶんの中身を取り出して、入れられるかどうかを見る。取込と下見で同じ判定を使う。
     *
     * @return array{name:string, date:string, rawDate:string, count:string, client:?string,
     *               meetTime:?string, errors: list<string>}
     */
    private function inspect(?array $period, callable $get, array $edit = [], ?array $entry = null): array
    {
        // 画面で直した値があれば、そちらを使う（2026-08-25 baba要望）。
        // ⚠ 空にしたのも「直した」＝そのまま空として扱い、必須ならエラーにする
        //   （?? だと「空にした」が無視されてCSVの値に戻ってしまうので array_key_exists で見る）。
        $pick = fn (string $key, string $fallback) => array_key_exists($key, $edit)
            ? trim((string) $edit[$key])
            : $fallback;

        $name = $pick('name', $get('案件名'));
        $rawDate = $pick('date', $get('開催日'));
        // 月シートは年が無いので、ファイル名から読んだ年を補ってから解釈する。
        // 画面で直した日付は「2027-09-01」の形で来るので、そのまま通る。
        $date = ProjectImportColumns::normalizeDate(
            MonthlySheetReader::completeDate($rawDate, $period)
        );
        $count = $pick('count', $get('運営人数'));

        // 運営人数がシートに書かれていないときの「目安」＝アサインされている人＋『メンバー』の空き枠。
        // ⚠ 2026-08-28 baba変更：**この目安で勝手に埋めない。人に聞く。**
        //   以前は黙って埋めていたため、シートに人数が書かれている案件と書かれていない案件が
        //   混ざったときに、書かれていないほうが「並んでいる人数」になってしまい、
        //   気づかないまま取り込まれていた（名古屋の運用として一度は入れたが、やめる）。
        //   画面には目安として出し、空のまま取り込もうとしたら確認する。
        $countGuess = '';
        if ($entry !== null && is_array($entry['people'] ?? null)) {
            $auto = count($entry['people']) + (int) ($entry['slots'] ?? 0);
            if ($auto > 0) {
                $countGuess = (string) $auto;
            }
        }

        // 必須は「案件名」と「開催日」の2つ。
        // ⚠ 運営人数は、これからの案件では必須だが過去案件では空のことがあるので必須にしない
        //   （実績を入れるのが目的なので、人数が分からない過去案件を弾いてしまうと入らない）。
        $errors = [];
        if ($name === '') {
            $errors[] = 'コンテンツ（案件名）が空です';
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! $this->isRealDate($date)) {
            $errors[] = $rawDate !== ''
                ? "日程が読めません（{$rawDate}）。年から入れてください（例 2026-07-20）"
                : '日程が空です（例 2026-07-20）';
        }
        // 「5名」のように単位つきでも、「6〜8人」のような範囲でも読める。数字が1つも無ければエラー。
        if ($count !== '' && Headcount::parse($count)['max'] === null) {
            $errors[] = '運営人数が読めません（例 5 ／ 5名 ／ 6〜8人）';
        }

        return [
            'name' => $name,
            'date' => $date,
            'rawDate' => $rawDate,
            'count' => $count,
            // 運営人数が空のときの目安（並んでいる人＋空き枠）。画面のプレースホルダに出す。
            // ⚠ これで勝手に埋めない＝人が見て入れる（2026-08-28 baba）。
            'countGuess' => $countGuess,
            'client' => ClientName::normalize($pick('client', $get('クライアント'))),
            'meetTime' => $get('集合時間') ?: null,
            'errors' => $errors,
        ];
    }

    /**
     * シートの1件が「ECSのどの案件につながるか」（下見と ecsOnly の共通部分・2026-12-07 に preview から切り出し）。
     *
     * 中身の読み取り（inspect）→ つなぐID（下見で手で入れたID＞100行目のID＞前回の「列→ID」対応表）→
     * 名前での照合（findExisting）、の順。どれも preview がしていたことをそのまま1か所にまとめただけ。
     * ⚠ ここを2つに分けて書かない。「下見ではつながるのに、表に無い案件の一覧にも出る」と、
     *   朝チェックが同じ案件を表に二重に書いてしまう。
     *
     * @return array{get: callable, info: array, found: array{exact: ?Project, similar: ?Project, similarCount: int}}
     */
    private function matchEntry(?array $period, array $entry, array $edit = []): array
    {
        $get = $this->cellReader($entry['header'], $entry['row']);
        $info = $this->inspect($period, $get, $edit, $entry);

        // すでに入っている案件をさがすのは、この1回だけ（重なりの表示と差分の両方で使う）。
        // 手でつなぐ先のECSの案件ID（下見で入れたもの）があれば、シートのIDより優先（2026-09-29）。
        [$useId, $linkError] = $this->linkIdFor($entry, $edit);
        if ($linkError !== null) {
            $info['errors'][] = $linkError;
        }
        $found = $info['errors']
            ? ['exact' => null, 'similar' => null, 'similarCount' => 0]
            : $this->findExisting($info['date'], $info['name'], $info['client'], $info['meetTime'] ?? null, $useId);

        return ['get' => $get, 'info' => $info, 'found' => $found];
    }

    /**
     * 下見（画面でファイルを選んだ瞬間に出す一覧）。登録はしない。
     *
     * なぜサーバーに投げるか＝読み取りの決まりを1か所にするため。
     * 画面のJavaScriptに同じ読み取りをもう1つ書くと、月シート対応のように
     * 片方だけ直して食い違う事故が起きる（CSV取込で実際に起きやすい）。
     */
    public function preview(Request $request)
    {
        return response()->json($this->previewData($request));
    }

    /**
     * 下見の中身（画面へ返すJSONと同じ形の配列）。
     * ⚠ 差分チェック（/diff-check・正本＝App\Support\SheetDiffCheck）もここを呼ぶ＝下見の決まりを2つにしない（2026-12-17）。
     */
    public function previewData(Request $request): array
    {
        $request->validate([
            // 入れ方は3通り＝ファイルを選ぶ／貼り付ける／受信箱から（2026-09-10 で3つ目を追加）。
            'csv' => ['required_without_all:paste,sync', 'file', 'mimes:csv,txt'],
            'paste' => ['required_without_all:csv,sync', 'nullable', 'string'],
            // 受信箱の番号（毎朝スプレッドシートから届いたもの）。
            'sync' => ['nullable', 'integer'],
            // 貼り付けのときだけ要る「何年何月ぶんか」（例 2026-09）。
            'period' => ['nullable', 'string'],
            // 画面の表で直した内容（JSON）。直していなければ空。
            'edits' => ['nullable', 'string'],
        ]);

        $edits = $this->editsFromRequest($request);
        // ⚠ 下見と取込で判定を必ずそろえる（片方だけ直すと「入るはずが入らない」になる）。
        //   終わった案件のときだけ、キャンセルの印が付いたものを取り込まない。
        $mode = $this->targetMode($request);
        // 差分を出すために「入れる中身」を作るので、拠点も取込と同じ決め方で持つ。
        // ⚠ 登録拠点そのものは差分にしない（シートに書かれていない＝画面で選ぶ値なので、
        //   混ぜると毎回「変わります」と出て本当の差分が埋もれる。正本＝SheetDiff）。
        $office = $this->targetOffice($request);
        // ECSが正の日の「空欄だけ埋める」を頼まれたか（人が押した画面だけ・毎朝の自動取込は送らない・2026-12-21）。
        $fillAsked = EcsMaster::fillRequested($request);

        $read = $this->readCsv($request);
        if ($read['error'] !== null) {
            return ['ok' => false, 'message' => $read['error']];
        }

        $people = PersonLookup::index();
        $rows = [];
        $missingNames = [];
        $ambiguousNames = [];
        $unknownRoles = [];
        // 前に「取り込まない」にした案件と、そのときの差分の指紋（2026-10-21・正本＝SheetSkipMemory）。
        $skipMemory = SheetSkipMemory::all();

        foreach ($read['entries'] as $i => $entry) {
            $edit = $edits[$i] ?? [];
            // どのECSの案件につながるか（中身の読み取り＋IDと名前での照合）。
            // ⚠ つなぎ方は matchEntry の1か所＝「ECSにあるのに表に無い案件」（ecsOnly）とも同じ答えにする。
            ['get' => $get, 'info' => $info, 'found' => $found] = $this->matchEntry($read['period'], $entry, $edit);

            // 誰が入るかも先に見せる（登録してから「名簿に無い」と分かると直すのに時間がかかるため）。
            $miss = [];
            $dup = [];
            $unknown = [];
            $assignments = $this->onePerPerson($entry['people'] === null
                ? $this->assignmentsFromColumns($get, $people, $miss, $dup)
                : $this->assignmentsFromPeople($entry['people'], $people, $miss, $dup, $unknown));

            foreach (array_keys($miss) as $n) {
                $missingNames[$n] = true;
            }
            foreach (array_keys($dup) as $n) {
                $ambiguousNames[$n] = true;
            }
            foreach ($unknown as $r) {
                $unknownRoles[$r] = true;
            }

            // 取込を押したら「ECSの中身が実際にどう変わるか」（2026-09-10 baba要望）。
            //
            // 【なぜ要るか】ECSとアサイン表の二重管理をしていて、どこまで反映したかが分からない。
            //   「上書き」と出ていても、中身がECSと同じなのか違うのかはこれまで分からなかった。
            //
            // ⚠ 入れる中身を作るのは**取込とまったく同じ projectAttributes**。
            //   画面用にここで作り直さない（作り直すと「変化なし」と出たのに書き換わる事故になる）。
            $diff = ['kind' => 'new', 'changes' => [], 'people' => ['add' => [], 'remove' => [], 'role' => []]];
            $memo = null;
            $staffOnly = false;
            $willCancel = false;
            // この日から先はECSが正（2026-12-16 小沼さん決定・正本＝EcsMaster。取込と同じ判定）。
            $ecsMaster = ! $info['errors'] && EcsMaster::applies($office, (string) $info['date']);
            // ECSが正の日でも、人が押した取込で、ECSにある案件なら「空欄だけ埋める」（2026-12-21 小沼さん決定）。
            $ecsFill = false;
            if (! $info['errors']) {
                $attrs = $this->projectAttributes($get, $info['name'], (string) $info['date'], $info['count'],
                    $info['client'], $info['meetTime'] ?? null, $office, $mode, $assignments !== [],
                    $this->countFor($get, $info['name'], $info['count']));
                $target = SheetDiff::target($found, $edit);
                $kept = $this->keepOnUpdate($target, $attrs, $info['name'], $get);
                $diffDate = $info['date'];
                $ecsFill = $ecsMaster && $fillAsked && $target !== null;
                if ($ecsFill) {
                    // ⚠ 取込（runImport）と同じ絞り方・同じ日付＝下見と取込を食い違わせない。
                    $kept = EcsMaster::fillBlanks($target, $kept);
                    $diffDate = optional($target->start_date)->format('Y-m-d') ?? $info['date'];
                }
                // 今日〜ECSが正の前の日で、ECSにある案件は、スタッフはECSが正＝表からは入れない
                // （2026-12-21 小沼さん「取込側もスタッフは止めてECSを正に」・正本＝EcsMaster::staffOnly。取込と同じ判定）。
                //   ECSにまだ無い案件（新しく作る）は、今までどおり表の人で作る。
                $staffOnly = $target !== null && EcsMaster::staffOnly($office, (string) $info['date']);
                $diff = SheetDiff::forCase($kept, $target, $staffOnly ? [] : $assignments, $diffDate, $ecsFill || $staffOnly || ! empty($edit['addOnly']));
                // この取込でECSの案件がキャンセルになるか（2026-11-16）。すでにキャンセルの案件は出さない
                // （毎朝「キャンセルになります」と出続けないように）。
                $willCancel = ($kept['is_cancelled'] ?? false) === true && ! ($target && $target->is_cancelled);

                // 前回「取り込まない」にした案件か（2026-10-21）。覚えるのは「変わります」の案件だけ。
                // remembered＝前回と同じ差分→画面ではじめから外す／changedSince＝前回外したあとアサイン表が変わった→いつもどおり見せる。
                if ($target !== null && $diff['kind'] === 'changed') {
                    $fp = SheetSkipMemory::fingerprint($diff);
                    $was = $skipMemory[(string) $target->id] ?? null;
                    $memo = [
                        'target' => (string) $target->id,
                        'fp' => $fp,
                        'remembered' => $was === $fp,
                        'changedSince' => $was !== null && $was !== $fp,
                    ];
                }
            }

            // 他の拠点の案件か（2026-11-16 小沼さん決定・正本＝otherOffice。取込と同じ判定）。
            $other = self::otherOffice($get('持ち主の拠点'), $office);

            $rows[] = [
                // 何件目か＝画面で直した内容を、取り込みのときに同じ案件へ当てるための鍵。
                'index' => $i,
                // ECSが正の案件（true＝表の値でECSを書き換えない。表にだけある案件は、セールスにマイページから登録してもらう）。
                'ecsMaster' => $ecsMaster,
                // ECSが正の案件で「空欄だけ埋める」で取り込める（ECSにある案件・人が押した取込だけ・2026-12-21）。
                // diff はもう「埋まる欄＋足す人」だけ＝何も無ければ same。
                'ecsFill' => $ecsFill,
                // 今日〜ECSが正の前の日（東京は1/31まで）＝スタッフはECSが正で、足すだけ（2026-12-21 小沼さん）。
                'staffOnly' => $staffOnly,
                'staffOnlyNote' => $staffOnly ? 'スタッフはECSが正（表からは入れない）' : '',
                // 「この件は取り込まない」に印を付けたかどうか（確かめ直しても印が消えないように返す）。
                // どの拠点か決められない案件は、人がチェックを入れる（takeOther）まで取り込まない。
                'skip' => ! empty($edit['skip']) || ($ecsMaster && ! $ecsFill)
                    || ($other !== null && $other['kind'] === 'ambiguous' && empty($edit['takeOther'])),
                // 他の拠点の案件（other＝取り込まない／ambiguous＝人が見て選ぶ）。null＝今までどおり。
                'otherOffice' => $other,
                // キャンセルの印が付いていて取り込まない案件（終わった案件のときだけ）。
                // ⚠ 取込側と同じ判定にしている。画面では灰色にして「キャンセル」と出す。
                'cancelled' => $mode !== self::MODE_FUTURE && $this->sheetCancelled($get),
                // これからの案件で、取り込むとECSの案件がキャンセルになる（2026-11-16 小沼さん決定）。
                'willCancel' => $willCancel,
                // すでに入っている案件との重なり（2026-09-01 baba要望）。
                // ⚠ 判定は findExisting の1か所（下見と取込で同じ）。画面で判定し直さない。
                'dup' => $this->dupInfo($info, $found, $edit),
                // ECSの案件IDでつながっているか（sheet＝シートの100行目／manual＝下見で手で入れた）。
                // どのECSの案件につながったか・何でつながったか（2026-09-30 baba「変わりますなのにIDでつながってない？」）。
                //   manual＝下見で手で入れたID／sheet＝シートの100行目のID／name＝名前（コンテンツ・顧客名）で見つけた。
                //   ⚠ name のときは、取り込むと次の朝そのIDがシートの100行目に書かれる＝次からは sheet になる。
                'link' => (function () use ($edit, $entry, $found, $info) {
                    $t = $info['errors'] ? null : SheetDiff::target($found, $edit);
                    $by = '';
                    if ($t !== null) {
                        $by = ($edit['linkId'] ?? '') !== '' ? 'manual'
                            : ((($entry['ecsId'] ?? null) !== null && $t->id === $entry['ecsId']) ? 'sheet' : 'name');
                    }

                    // 「新しく登録する」を選ばなければ、どの案件につながるか（選び直せるように出す・2026-10-09）。
                    $base = $info['errors'] ? null : SheetDiff::target($found, array_diff_key($edit, ['forceNew' => true]));

                    return [
                        'by' => $by,
                        'id' => (string) ($edit['linkId'] ?? ''),
                        'project' => $t ? $t->id.'『'.$t->project_name.'』'.optional($t->start_date)->format('n/j') : '',
                        'forceNew' => ! empty($edit['forceNew']),
                        'base' => $base ? $base->id.'『'.$base->project_name.'』'.optional($base->start_date)->format('n/j') : '',
                    ];
                })(),
                // 同じ日にECSにある案件（「🆕 新しい案件」の行で、選ぶだけでつなげるように・2026-09-30 baba要望）。
                // ⚠ 選んだものは linkId と同じ扱い（手でIDを入れたのと同じ）。候補を出すだけで勝手にはつながない。
                'sameDay' => $info['errors'] || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $info['date']) ? [] :
                    Project::whereDate('start_date', $info['date'])->orderBy('start_time')->orderBy('id')->limit(30)
                        ->get(['id', 'project_name', 'client', 'start_time', 'office', 'date_type'])
                        ->map(fn (Project $p) => [
                            'id' => $p->id,
                            'label' => $p->id.'『'.$p->project_name.'』'
                                .(trim((string) $p->client) !== '' ? \App\Support\ClientName::withSama($p->client) : '顧客名なし')
                                .(trim((string) $p->start_time) !== '' ? '・集合'.$p->start_time : '')
                                .(($p->date_type ?? '本番') !== '本番' ? '・'.$p->date_type : '')
                                .(($p->office ?? '') !== '' ? '・'.$p->office : ''),
                        ])->values()->all(),
                // 取込で書き換わる項目・人（new＝新規／changed＝変わる／same＝変化なし）。
                'diff' => $diff,
                // 前回「取り込まない」にしたか（null＝覚える対象ではない）。正本＝SheetSkipMemory。
                'skipMemo' => $memo,
                'label' => $entry['label'],
                'date' => $info['date'],
                'name' => $info['name'],
                'client' => $info['client'],
                'count' => $info['count'],
                // 運営人数が空のときの目安（並んでいる人＋空き枠）。⚠ 勝手には入れない。
                'countGuess' => $info['countGuess'] ?? '',
                'people' => count($assignments),
                'missing' => array_keys($miss),
                'idMismatch' => (string) ($entry['idMismatch'] ?? ''),
                // 手でIDを入れた・別の案件にしたときは出さない（人がもう決めた）。
                'idWeak' => ($edit['linkId'] ?? '') === '' && empty($edit['forceNew']) ? (string) ($entry['idWeak'] ?? '') : '',
                'ambiguous' => array_keys($dup),
                'errors' => $info['errors'],
            ];
        }

        return [
            'ok' => true,
            'isMonthly' => $read['isMonthly'],
            // 「ECSが正」の言い方（例「東京は2月1日以降」。その拠点に決まりが無ければ空）。画面のことわり書き用（2026-12-21）。
            'ecsMasterLabel' => EcsMaster::label($office) === '' ? '' : $office.'は'.EcsMaster::label($office),
            'rows' => $rows,
            'unmapped' => $read['unmapped'],
            'missing' => array_keys($missingNames),
            'ambiguous' => array_keys($ambiguousNames),
            'unknownRoles' => array_keys($unknownRoles),
        ];
    }

    /**
     * 「ECSにあるのに、アサイン表のどこにも無い案件」（GET /past-import/ecs-only・2026-12-07 小沼さん）。
     *
     * 【なぜ要るか】毎朝の差分は「表→ECS」の向きしか見ていない。ECSで先に登録した案件（Salesforceから等）が
     *   アサイン表に書かれないままだと、表だけ見て動く人が案件に気づけない。朝チェックのスクリプトがこれを読んで、
     *   表の空き箱に書き込む。登録はしない（読むだけ）。
     *
     * 【「表にある」の決め方】その月の受信箱の最新の中身を、**下見とまったく同じつなぎ方（matchEntry）**で照らす。
     *   どれかのブロックにつながった案件は「ある」。
     * ⚠ 名前が違うだけで表にある案件（8月の「ARENA貸し出し」と「ARENA場所貸し(用途記入)」）を二重に書くのが一番の事故。
     *   そこで次のものは items（書いてよい）ではなく similar（人が見る）に回す：
     *     ・同じ日に、同じ顧客名（株式会社・様などの書き方違いは無視）のブロックが表にある
     *     ・表の100行目に、その案件のIDがもう書いてある（日付やコンテンツが合わず、つながらなかったもの）
     *
     * 対象：その拠点で登録した案件（拠点が空は東京あつかい）・今日以降・キャンセルでない・
     *   他の拠点に巻き取られていない（巻き取られた案件は相手の拠点が運営する＝この表に書く案件ではない）。
     *   リハ・前日設営・予備日・連日イベントの2日目などは、表でも1日＝1ブロックで書くので、ほかの案件と同じに扱う。
     */
    public function ecsOnly(Request $request)
    {
        $request->validate([
            'office' => ['nullable', 'string', 'max:20'],
            'from' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'to' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $office = trim((string) $request->query('office', '')) ?: OfficeScope::DEFAULT_OFFICE;
        if (! in_array($office, OfficeScope::options(), true)) {
            return response()->json(['ok' => false, 'message' => '知らない拠点名です：'.$office], 422);
        }

        // 範囲（既定＝今月から3か月先まで）。⚠ 1回に見るのは12か月まで（受信箱の中身を毎月読み直すので重い）。
        $from = Carbon::createFromFormat('Y-m-d', ($request->query('from') ?: Carbon::today()->format('Y-m')).'-01')->startOfDay();
        $to = Carbon::createFromFormat('Y-m-d', ($request->query('to') ?: $from->copy()->addMonths(3)->format('Y-m')).'-01')->startOfDay();
        if ($to->lessThan($from)) {
            return response()->json(['ok' => false, 'message' => 'to が from より前です。'], 422);
        }
        $months = [];
        for ($m = $from->copy(); $m->lessThanOrEqualTo($to) && count($months) < 12; $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        $syncs = SheetSync::where('office', $office)->whereIn('period', $months)->get()->keyBy('period');

        // ── 表の側：その月の全ブロックを、下見と同じつなぎ方で照らす ──
        $linked = [];     // つながった案件ID => true
        $onIdRow = [];    // 100行目に書いてあるID => [月, 列]（つながらなかったものを similar に回すため）
        $blocks = [];     // 日付 => list<[顧客のキー, 列, 月]>
        foreach ($syncs as $ym => $sync) {
            // ⚠ 下見と同じ入口（readCsv）を通す＝受信箱の番号を渡すだけ。読み方を別に持たない。
            $read = $this->readCsv(new Request(['sync' => $sync->id]));
            if ($read['error'] !== null || ! $read['isMonthly']) {
                continue;
            }
            foreach ($read['entries'] as $entry) {
                ['info' => $info, 'found' => $found] = $this->matchEntry($read['period'], $entry);
                $t = SheetDiff::target($found);
                if ($t !== null) {
                    $linked[(string) $t->id] = true;
                }
                if (($entry['sheetId'] ?? null) !== null) {
                    $onIdRow[(string) $entry['sheetId']] = [$ym, $entry['col'] ?? null];
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $info['date'])) {
                    $blocks[$info['date']][] = [ImportContents::clientKey($info['client']), $entry['col'] ?? null, $ym];
                }
            }
        }

        // ── ECSの側 ──
        $today = Carbon::today()->format('Y-m-d');
        $start = max($today, $from->format('Y-m-d'));
        $end = $to->copy()->endOfMonth()->format('Y-m-d');
        $query = Project::query()->notCancelled()
            ->whereDate('start_date', '>=', $start)
            ->whereDate('start_date', '<=', $end)
            ->where(function ($q) use ($office) {
                $q->where('office', $office);
                if ($office === OfficeScope::DEFAULT_OFFICE) {
                    $q->orWhereNull('office')->orWhere('office', '');
                }
            });
        OfficeScope::hideTakenOver($query, $office);
        $projects = $query->orderBy('start_date')->orderBy('start_time')->orderBy('id')->get();

        $out = [];
        foreach ($months as $ym) {
            if (! isset($syncs[$ym])) {
                continue;
            }
            $sync = $syncs[$ym];
            $out[$ym] = [
                'sync' => $sync->id,
                'tab' => (string) $sync->tab,
                // ⚠ 受信箱は元のスプレッドシートのIDを持っていない（GASが送ってこない）。ファイル名（book）だけ返す。
                'spreadsheetId' => null,
                'book' => (string) ($sync->book ?? ''),
                'receivedAt' => optional($sync->received_at)->toIso8601String(),
                'items' => [],
                'similar' => [],
            ];
        }

        $people = [];   // people.id => 氏名（何度も引かないための控え）
        foreach ($projects as $p) {
            $date = optional($p->start_date)->format('Y-m-d');
            $ym = substr((string) $date, 0, 7);
            if (! isset($out[$ym]) || isset($linked[(string) $p->id])) {
                continue;   // 受信箱にその月が無い（missing で知らせる）／表にある
            }
            $label = $p->id.'『'.$p->project_name.'』'
                .(trim((string) $p->client) !== '' ? \App\Support\ClientName::withSama($p->client) : '顧客名なし')
                .'・'.(trim((string) $p->office) ?: OfficeScope::DEFAULT_OFFICE);

            // 名前違いで表にある「かもしれない」もの＝書かずに人に見せる。
            if (isset($onIdRow[(string) $p->id])) {
                [$idYm, $idCol] = $onIdRow[(string) $p->id];
                $out[$ym]['similar'][] = ['id' => $p->id, 'date' => $date, 'label' => $label, 'col' => $idCol,
                    'tab' => $idYm, 'reason' => '表の100行目にこの案件のIDがある（日付かコンテンツが違うブロック）'];

                continue;
            }
            $key = ImportContents::clientKey($p->client);
            $sameClient = $key === '' ? null : collect($blocks[$date] ?? [])->first(fn ($b) => $b[0] === $key);
            if ($sameClient !== null) {
                $out[$ym]['similar'][] = ['id' => $p->id, 'date' => $date, 'label' => $label, 'col' => $sameClient[1],
                    'tab' => $sameClient[2], 'reason' => '同じ日に同じ顧客名のブロックが表にある（名前違いの同じ案件かもしれない）'];

                continue;
            }

            $out[$ym]['items'][] = [
                'id' => $p->id,
                'date' => $date,
                'label' => $label,
                'fields' => $this->sheetFieldsFor($p),
                'members' => $this->sheetMembersFor($p, $people),
            ];
        }

        return response()->json([
            'ok' => true,
            'office' => $office,
            'months' => (object) $out,
            // 範囲内なのに受信箱にタブが届いていない月（＝照らせないので何も出していない）。
            'missing' => array_values(array_filter($months, fn ($ym) => ! isset($syncs[$ym]))),
        ]);
    }

    /**
     * 「表にもある案件で、ECSの値を表に書き戻す欄」（GET /past-import/ecs-to-sheet・2026-12-16 小沼さん）。
     *
     * 【なぜ】移動車両はECSが正（12/9）。ECSは号数つき（IKUSAカー1号など＝車の空き /gear とつながっている）。
     *   これまでは「取込で上書きしない」だけだったので、表には古い車・号数なしが残り、表を見る人が迷っていた。
     *   朝チェックのスクリプトがこれを読んで、表の箱の「移動方法」の欄にECSの値を書く。登録はしない（読むだけ）。
     *
     * 【何を返すか】下見と同じつなぎ方（matchEntry）で表のブロックにつながった案件のうち、
     *   ECSに移動車両が入っていて、表の値と違うもの。ECSが空なら書かない（表の値を消さない）。
     * 対象：今日以降の案件（終わった案件の表は直さない）。
     */
    public function ecsToSheet(Request $request)
    {
        $request->validate([
            'office' => ['nullable', 'string', 'max:20'],
            'from' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'to' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $office = trim((string) $request->query('office', '')) ?: OfficeScope::DEFAULT_OFFICE;
        if (! in_array($office, OfficeScope::options(), true)) {
            return response()->json(['ok' => false, 'message' => '知らない拠点名です：'.$office], 422);
        }
        $from = Carbon::createFromFormat('Y-m-d', ($request->query('from') ?: Carbon::today()->format('Y-m')).'-01')->startOfDay();
        $to = Carbon::createFromFormat('Y-m-d', ($request->query('to') ?: $from->copy()->addMonths(3)->format('Y-m')).'-01')->startOfDay();
        if ($to->lessThan($from)) {
            return response()->json(['ok' => false, 'message' => 'to が from より前です。'], 422);
        }
        $months = [];
        for ($m = $from->copy(); $m->lessThanOrEqualTo($to) && count($months) < 12; $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $today = Carbon::today()->format('Y-m-d');
        // 比べるときは空白のゆれを無視する（「IKUSAカー 1号」と「IKUSAカー1号」を同じに見る）。
        $key = fn ($v) => preg_replace('/\s+/u', '', mb_convert_kana(trim((string) $v), 'as'));

        $syncs = SheetSync::where('office', $office)->whereIn('period', $months)->get()->keyBy('period');
        $out = [];
        foreach ($syncs as $ym => $sync) {
            $out[$ym] = ['sync' => $sync->id, 'tab' => (string) $sync->tab, 'book' => (string) ($sync->book ?? ''), 'items' => []];
            // ⚠ 下見と同じ入口・同じつなぎ方。読み方を別に持たない。
            $read = $this->readCsv(new Request(['sync' => $sync->id]));
            if ($read['error'] !== null || ! $read['isMonthly']) {
                continue;
            }
            foreach ($read['entries'] as $entry) {
                ['get' => $get, 'info' => $info, 'found' => $found] = $this->matchEntry($read['period'], $entry);
                $t = SheetDiff::target($found);
                if ($t === null || $t->is_cancelled || ($entry['col'] ?? null) === null) {
                    continue;
                }
                $date = optional($t->start_date)->format('Y-m-d');
                if ($date === null || $date < $today) {
                    continue;
                }
                $ecs = trim((string) $t->transport);
                $sheet = trim((string) $get('移動車両'));
                if ($ecs === '' || $key($ecs) === $key($sheet)) {
                    continue;
                }
                $out[$ym]['items'][] = [
                    'id' => $t->id,
                    'date' => $date,
                    'label' => $t->id.'『'.$t->project_name.'』'.optional($t->start_date)->format('n/j'),
                    'col' => $entry['col'],
                    'field' => '移動方法',
                    'sheet' => $sheet,
                    'ecs' => $ecs,
                ];
            }
        }

        return response()->json([
            'ok' => true,
            'office' => $office,
            'months' => (object) $out,
            'missing' => array_values(array_filter($months, fn ($ym) => ! isset($syncs[$ym]))),
        ]);
    }

    /**
     * ECSの案件 → アサイン表に書く値（見出しは MonthlySheetReader の項目名に合わせる）。
     *
     * ⚠ 書いたものを翌朝そのまま取り込んでも差分が出ない形にする（＝取込の読み方の逆）。
     *   ・運営人数が「仮」の案件は空にする（数字を書くと、次の取込で「仮」が外れてしまう）。
     *   ・リハ・前日設営・予備日は、コンテンツ名に印を付ける（取込は日程種別をコンテンツ名の印から読む）。
     *   ・備考の先頭は必ず「ECSから作成」。取込はこの印を外してから比べる（stripEcsMark）。
     *
     * ⚠ 案件を保存したときにすぐ表を書き直す係（App\Support\SheetWriteBack）もここを使う＝public static
     *   （2026-12-21 小沼さん「ECSでの更新は自動でアサイン表に転記してほしい」）。書く値の決まりを2か所に持たない。
     *
     * @return array<string, string>
     */
    public static function sheetFieldsFor(Project $p): array
    {
        $name = (string) $p->project_name;
        $kind = (string) ($p->date_type ?? '本番');
        $markOf = ['リハ日' => 'リハ', '前日設営' => '前日設営', '予備日' => '予備日'];
        if (isset($markOf[$kind]) && ScheduleMark::detect($name) === null) {
            $name .= '('.$markOf[$kind].')';
        }

        // 時刻でない言葉（「終日」「午前」「午後」など）は、その文字のまま書く（2026-12-21 小沼さん「終日も表にかいてほしい」）。
        //   取込は表の「集合時間」を文字のまま読むので、書いたものを取り込んでも差分は出ない。
        $timeOrWord = function ($v): string {
            $raw = trim((string) $v);

            return ProjectImportColumns::normalizeTime($raw) ?: $raw;
        };
        $start = $timeOrWord($p->start_time);
        $end = $timeOrWord($p->end_time);
        // 拘束＝集合から解散まで（取込では読まない欄。表を見る人のため）。日をまたぐときは24時間足す。
        // ⚠ 両方が時刻のときだけ計算する（「終日」などは計算できない）。
        $bound = '';
        $isClock = fn (string $s): bool => (bool) preg_match('/^\d{1,2}:\d{2}$/', $s);
        if ($isClock($start) && $isClock($end)) {
            [$sh, $sm] = array_map('intval', explode(':', $start));
            [$eh, $em] = array_map('intval', explode(':', $end));
            $min = ($eh * 60 + $em) - ($sh * 60 + $sm);
            if ($min < 0) {
                $min += 24 * 60;
            }
            $bound = intdiv($min, 60).':'.str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT);
        }

        $count = $p->count_tentative ? '' : Headcount::label(
            $p->required_count_min !== null ? (int) $p->required_count_min : null,
            $p->required_count !== null ? (int) $p->required_count : null
        );
        $note = trim((string) $p->note);

        return [
            '日程' => optional($p->start_date)->format('Y/m/d') ?? '',
            'コンテンツ' => $name,
            '案件規模' => (string) ($p->scale ?? ''),
            '営業担当' => implode('、', array_filter((array) ($p->sales_owners ?? []), fn ($s) => trim((string) $s) !== '')),
            '顧客名(代理店名)' => (string) ($p->client ?? ''),
            '運営場所' => (string) ($p->operation_place ?? ''),
            '集合' => $start,
            '解散' => $end,
            '拘束' => $bound,
            '入場' => ProjectImportColumns::normalizeTime((string) $p->event_enter_time) ?: '',
            '開始' => ProjectImportColumns::normalizeTime((string) $p->event_start_time) ?: '',
            '終了' => ProjectImportColumns::normalizeTime((string) $p->event_end_time) ?: '',
            // ECSに「顧客の担当者名」の欄は無い。
            '顧客(代理店)担当名' => '',
            '人数' => $p->guest_count !== null ? $p->guest_count.'名' : '',
            'チーム数' => $p->team_count !== null ? (string) $p->team_count : '',
            '運営人数' => $count !== '' ? $count.'名' : '',
            '会場住所(〒なし)' => (string) ($p->location ?? ''),
            '備考' => self::ECS_MADE_MARK.($note !== '' ? '／'.$note : ''),
        ];
    }

    /**
     * 案件の日にアサインされている人 → 表に書く「氏名＋P列」。
     *
     * ・氏名は名簿の名前そのまま（★などの飾りは付けない）。取込は空白を落とした名簿の名前で照合する
     *   （PersonLookup）ので、これがいちばん確実に当たる。「【社】」のような頭書きは取込が読まないので付けない。
     * ・P列は役割コード（D・SD・MC・OP・FC・CK・SP・RP）。取込（AssignmentRole::fromLabel）はコードをそのまま読む。
     *   コードとして読めない役割の人は出さない（表に書くと、取込で別の役割に読み替わる）。
     * ・取り消し（キャンセル）の行は出さない。
     *
     * @param  array<string, string>  $people  people.id => 氏名（呼ぶ側で使い回す控え）
     * @return list<array{name: string, role: string}>
     */
    private function sheetMembersFor(Project $p, array &$people): array
    {
        $date = optional($p->start_date)->format('Y-m-d');
        if ($date === null) {
            return [];
        }
        $rows = Assignment::where('project_id', $p->id)
            ->whereDate('date', $date)
            ->where(fn ($q) => $q->where('status', '!=', 'キャンセル')->orWhereNull('status'))
            ->orderBy('id')
            ->get(['staff_id', 'role']);

        $order = array_flip([AssignmentRole::D, AssignmentRole::SD, AssignmentRole::MC, AssignmentRole::OP,
            AssignmentRole::FC, AssignmentRole::CK, AssignmentRole::SP, AssignmentRole::RP]);
        $out = [];
        foreach ($rows as $a) {
            $role = (string) $a->role;
            if (! AssignmentRole::isValid($role) || AssignmentRole::fromLabel($role) !== $role) {
                continue;
            }
            $id = (string) $a->staff_id;
            if (! array_key_exists($id, $people)) {
                $people[$id] = PersonLookup::displayName((string) (\App\Models\Person::whereKey($id)->value('name') ?? ''));
            }
            if ($people[$id] === '') {
                continue;
            }
            $out[] = ['name' => $people[$id], 'role' => $role, 'o' => $order[$role] ?? 99];
        }
        usort($out, fn ($x, $y) => $x['o'] <=> $y['o']);

        return array_map(fn ($m) => ['name' => $m['name'], 'role' => $m['role']], $out);
    }

    /**
     * ECSが表に書いた案件の、備考の先頭の印（2026-12-07）。
     * ⚠ 取込・差分では外してから比べる（stripEcsMark）。外さないと、ECSの備考に「ECSから作成」が入り、
     *   毎朝「備考が変わります」の差分が出続ける。
     */
    public const ECS_MADE_MARK = 'ECSから作成';

    /**
     * ECSで外した人を、表の備考に残すときの印（2026-12-21 小沼さん「スタッフは備考に移動にしよう」）。
     * ECSで案件を保存すると、GASが表の箱を書き直す（App\Support\SheetWriteBack）。そのとき、表にいて
     * ECSにいない人は名前の欄から消して、備考の終わりに「【ECSにいない人】山田 太郎・佐藤 花子」の1行で残す。
     * ⚠ 取込・差分では外してから比べる（stripEcsMark）。外さないと、ECSの備考にこの行が入ってしまう。
     */
    public const NOT_IN_ECS_MARK = '【ECSにいない人】';

    /**
     * 表の備考から、ECSが書いた印を外す。印が無ければそのまま。
     *   ・先頭の「ECSから作成」（と直後の「／」）
     *   ・「【ECSにいない人】…」の行（どこにあっても・その行の終わりまで）（2026-12-21）
     * ⚠ 取込・下見・差分・空欄うめはみな noteWithMarks を通る＝ここ1か所で外す。
     */
    public static function stripEcsMark(string $note): string
    {
        $note = (string) preg_replace('/[ \t\x{3000}]*'.preg_quote(self::NOT_IN_ECS_MARK, '/').'[^\r\n]*(\r?\n)?/u', '', $note);
        $note = rtrim($note);

        return (string) preg_replace('/^\s*'.preg_quote(self::ECS_MADE_MARK, '/').'\s*[／\/]?\s*/u', '', $note);
    }

    /**
     * CSVを読んで、過去案件とそのアサインを登録する。
     * 読み取りは readCsv（下見と同じ）。ここは登録だけを行う。
     */
    public function import(Request $request)
    {
        $r = $this->runImport($request);
        if ($r['error'] !== null) {
            return redirect('/past-import')->with('import_error', $r['error']);
        }

        return redirect('/past-import')
            ->with('status', $r['status'])
            ->with('past_missing', $r['missing'])
            // 台帳に無かったコンテンツ名（過去の取込のみ。足していないので必ず知らせる）。
            ->with('past_new_contents', $r['newContents'])
            ->with('past_ambiguous', $r['ambiguous'])
            ->with('past_unknown_roles', $r['unknownRoles']);
    }

    /**
     * 取込の本体。画面へ戻す前の結果を配列で返す（error＝読めなかったときの文・それ以外は null）。
     * ⚠ 差分チェック（/diff-check・正本＝App\Support\SheetDiffCheck）もここを呼ぶ＝取込の門と検証を2つにしない（2026-12-17）。
     *
     * @return array{error: ?string, status: string, missing: list<string>, newContents: list<string>,
     *               ambiguous: list<string>, unknownRoles: list<string>, created: int, updated: int, skipped: int, errors: list<string>}
     */
    public function runImport(Request $request): array
    {
        $request->validate([
            // 入れ方は3通り＝ファイルを選ぶ／貼り付ける／受信箱から（2026-09-10 で3つ目を追加）。
            'csv' => ['required_without_all:paste,sync', 'file', 'mimes:csv,txt'],
            'paste' => ['required_without_all:csv,sync', 'nullable', 'string'],
            // 受信箱の番号（毎朝スプレッドシートから届いたもの）。
            'sync' => ['nullable', 'integer'],
            // 貼り付けのときだけ要る「何年何月ぶんか」（例 2026-09）。
            'period' => ['nullable', 'string'],
            // どの拠点の案件として入れるか（画面で選ぶ）。未指定は自分の拠点。
            'office' => ['nullable', 'string'],
            // 画面の表で直した内容（JSON）。直していなければ空。
            'edits' => ['nullable', 'string'],
            // 終わった案件（過去）か、これからの案件か。
            'mode' => ['nullable', 'string'],
        ]);

        $office = $this->targetOffice($request);
        $mode = $this->targetMode($request);
        $edits = $this->editsFromRequest($request);
        // ECSが正の日の「空欄だけ埋める」を頼まれたか（人が押した画面だけ・毎朝の自動取込は送らない・2026-12-21）。
        $fillAsked = EcsMaster::fillRequested($request);

        $read = $this->readCsv($request);
        if ($read['error'] !== null) {
            return ['error' => $read['error'], 'status' => '', 'missing' => [], 'newContents' => [], 'ambiguous' => [],
                'unknownRoles' => [], 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        }

        $isMonthly = $read['isMonthly'];
        $entries = $read['entries'];
        $unmapped = $read['unmapped'];
        $period = $read['period'];
        $unknownRoles = [];

        // 名簿の索引は1回だけ作って使い回す（案件ごとに引くと重いため）。
        $people = PersonLookup::index();

        // 巻き取り・ヘルプの相手の拠点（画面で選ぶ）。空＝これまでどおり備考の文字だけ。
        $shareOffice = $this->shareOffice($request, $office);

        $created = 0;
        $updated = 0;
        $assignCount = 0;
        $shared = 0;
        $skipped = 0;
        $cancelled = [];        // キャンセルの印が付いていて取り込まなかった案件（終わった案件のとき）
        $otherOffices = [];     // 他の拠点の案件なので取り込まなかった案件（2026-11-16・otherOffice）
        $ecsMasterSkipped = []; // ECSが正の日なので取り込まなかった案件（2026-12-16・EcsMaster）
        $estimated = [];        // 運営人数が空だったので「仮」で入れた案件（黙って入れない・2026-09-09）
        $errors = [];
        $missingNames = [];     // 名簿に無かった人
        $ambiguousNames = [];   // 同姓同名で決められなかった人
        // 「シートの何列目の案件が、ECSのどのIDになったか」（2026-09-15 baba要望）。
        // ⚠ これをアサイン表へ書き戻すと、次の朝からは同じ案件だと機械が確実に分かる
        //   （いまは日付・コンテンツ・お客様名で当てているので、書き直されるとズレる）。
        $idsByColumn = [];
        $idChanges = [];   // 100行目のIDと違う案件につないだ列 {列: {from, to}}（2026-09-30）
        // リハ・予備日・前日設営のうち、これから本番を探す案件のID。
        $needParent = [];

        foreach ($entries as $i => $entry) {
            $edit = $edits[$i] ?? [];
            $get = $this->cellReader($entry['header'], $entry['row']);

            // 他の拠点の案件（2026-11-16 小沼さん決定・正本＝otherOffice。下見と同じ判定）。
            // ⚠ 「取り込まない」のチェックより先に見る＝結果に「他の拠点の案件」として出す（黙って捨てない）。
            //   どの拠点か決められない案件は、人が下見でチェックを入れた（takeOther）ときだけ入れる。
            $other = self::otherOffice($get('持ち主の拠点'), $office);
            $otherBlocked = $other !== null && ($other['kind'] === 'other' || empty($edit['takeOther']));
            // ⚠ ただし「人を足すだけ」でつなぐ先を指定した行は通す（2026-12-16 小沼さん）。
            //   他の拠点の案件にヘルプで入った人を、その案件に足すため。項目には触らず、だれも外さない。
            if ($otherBlocked && ! empty($edit['addOnly']) && ! empty($edit['linkId'])) {
                $otherBlocked = false;
            }

            // 「この件は取り込まない」に印が付いていれば、まるごと飛ばす。
            if (! empty($edit['skip']) && ! $otherBlocked) {
                $skipped++;
                // 「変わります」の案件を外した＝そのときの差分を覚える。次も同じ中身なら最初から外す（2026-10-21）。
                if (isset($edit['keepTarget'], $edit['keepFp']) && Project::whereKey($edit['keepTarget'])->exists()) {
                    SheetSkipMemory::remember($edit['keepTarget'], $edit['keepFp'], Auth::id() !== null ? (string) Auth::id() : null);
                }

                continue;
            }

            // ⚠ 「キャンセル」の印が付いた**終わった案件**は取り込まない（2026-09-01 baba要望）。
            //   実施していないので、履歴に残す意味がない（アサインまで入ると出勤数にも混ざる）。
            //   これまでは備考に【キャンセル】を付けて「イベント数に数えない」で入れていた。
            // ⚠ **これからの案件は今までどおり入れる。** これから中止になるかもしれない案件は、
            //   画面で状況を追いたいため（キャンセルの印は備考に残る）。
            //   2026-11-16 から、これからの案件は案件そのものもキャンセル（is_cancelled）にする（projectAttributes）。
            // ⚠ 黙って捨てない。何件・どの案件を飛ばしたかを必ず知らせる。
            if ($mode !== self::MODE_FUTURE && $this->sheetCancelled($get)) {
                $cancelled[] = $entry['label'].'（'.($get('コンテンツ') ?: $entry['label']).'）';

                continue;
            }

            if ($otherBlocked) {
                $otherOffices[] = $entry['label'].'（'.($get('開催日') !== '' ? $get('開催日').' ' : '')
                    .($get('案件名') ?: $entry['label']).'・'
                    .($other['kind'] === 'other'
                        ? implode(MonthlySheetReader::OWNER_SEP, $other['owners']).'の案件'
                        : 'どの拠点か決められない＝'.implode(MonthlySheetReader::OWNER_SEP, $other['owners'])).'）';

                continue;
            }

            // 中身を取り出して、入れられるかどうかを見る（下見の画面とまったく同じ判定）。
            // 画面で直した値があれば、そちらを使う。
            $info = $this->inspect($period, $get, $edit, $entry);
            if ($info['errors']) {
                $errors[] = $entry['label']."（{$info['name']}）：".implode('／', $info['errors']);

                continue;
            }

            // この日から先はECSが正（2026-12-16 小沼さん決定・正本＝EcsMaster。下見と同じ判定）。
            // ⚠ 毎朝の自動取込（空欄だけ埋めるの印なし）は今までどおり何も入れない。
            //   人が押した取込は、ECSにある案件だけ「空欄だけ埋める」（2026-12-21 小沼さん決定・下の $ecsFill）。
            // ⚠ 黙って捨てない。何件・どれを入れなかったかを結果に出す。
            $ecsMaster = EcsMaster::applies($office, (string) $info['date']);
            if ($ecsMaster && ! $fillAsked) {
                $ecsMasterSkipped[] = $entry['label'].'（'.$info['date'].' '.$info['name'].'）';

                continue;
            }

            $name = $info['name'];
            $date = $info['date'];
            $client = $info['client'];
            $meetTime = $info['meetTime'];

            // この案件に入れるアサイン（氏名＋役割コード）。案件の状態を決めるのに人数を使うので先に作る。
            $assignments = $this->onePerPerson($entry['people'] === null
                ? $this->assignmentsFromColumns($get, $people, $missingNames, $ambiguousNames)
                : $this->assignmentsFromPeople($entry['people'], $people, $missingNames, $ambiguousNames, $unknownRoles));

            // 運営人数（空欄なら「仮」で置く・2026-09-09 baba決定＝案件のCSV取込と同じにする）。
            // ⚠ 黙って入れない。どの案件に何名を、どう出したかを取込後のメッセージに出す。
            $head = $this->countFor($get, $name, $info['count']);
            // ⚠ ECSが正の日は「仮」の人数を入れない（EcsMaster::fillBlanks が外す）ので、知らせにも出さない。
            if ($head['tentative'] && ! $ecsMaster) {
                $estimated[] = $entry['label']."（{$name}）：{$head['max']}名 ← {$head['reason']}";
            }

            $attrs = $this->projectAttributes($get, $name, $date, $info['count'], $client, $meetTime,
                $office, $mode, $assignments !== [], $head);

            // 同じ案件があるか。⚠ 探し方の正本は findExisting（下見とまったく同じものを使う）。
            //   「似ているだけ」の案件を上書きするかどうかは、下見で人が選んだ印（asNew）で決める。
            [$useId, $linkError] = $this->linkIdFor($entry, $edit);
            if ($linkError !== null) {
                // ⚠ 手で入れたIDが見つからないときは、新しく作らずに止める（打ち間違いで二重にしない）。
                $errors[] = $entry['label']."（{$name}）：".$linkError;

                continue;
            }
            $found = $this->findExisting($date, $name, $client, $meetTime, $useId);
            // ⚠ どの案件に上書きするかの決め方は SheetDiff::target の1か所にまとめてある。
            //   下見（差分の表示）と取込がここで食い違うと、「変化なし」と出した案件を
            //   別の案件に上書きする、という最悪の事故になる。
            $existing = SheetDiff::target($found, $edit);
            // ECSが正の日で、ECSにまだ無い案件は作らない（今までどおり・マイページから登録してもらう・2026-12-21）。
            if ($ecsMaster && $existing === null) {
                $ecsMasterSkipped[] = $entry['label'].'（'.$date.' '.$name.'）';

                continue;
            }
            // 上書きのときに書き換えないもの（顧客名の書き方・台帳に無い名前のコンテンツ）を外す。
            $attrs = $this->keepOnUpdate($existing, $attrs, $name, $get);
            // ECSが正の日＝「空欄だけ埋める」（2026-12-21 小沼さん決定・正本＝EcsMaster::fillBlanks。下見と同じ絞り方）。
            //   ・ECSが空の欄だけ入れる／日付はECSのまま（アサインを別の日へ動かさない）／人は足すだけ（下の $addOnly）
            $ecsFill = $ecsMaster;   // ここまで来た＝人が押した取込で、ECSにある案件
            if ($ecsFill) {
                $attrs = EcsMaster::fillBlanks($existing, $attrs);
                $date = optional($existing->start_date)->format('Y-m-d') ?? $date;
            }
            // 項目だけ入れる（2026-10-28）。チェックを付けた項目だけを、上書きする案件に入れる。
            // ⚠ 新しく作らない（一部の項目だけで案件を新規にすると、中身が欠けたまま残る）。
            // ⚠ 'staff' に印が無ければ、アサインには触らない（人はそのまま）。
            if (isset($edit['only'])) {
                $keep = $this->onlyFields($edit['only']);
                if ($existing === null) {
                    $errors[] = $entry['label']."（{$name}）：項目だけ入れるには、上書きする案件が必要です（新しくは作りません）";

                    continue;
                }
                if ($keep === []) {
                    $errors[] = $entry['label']."（{$name}）：入れる項目が1つも選ばれていません";

                    continue;
                }
                $attrs = array_intersect_key($attrs, array_flip($keep));
                if (! in_array('start_date', $keep, true)) {
                    $date = optional($existing->start_date)->format('Y-m-d') ?? $date;
                }
                if (! in_array('staff', $keep, true)) {
                    $assignments = [];
                }
            }
            // 今日〜ECSが正の前の日で、ECSにある案件は、スタッフを表から入れない（2026-12-21 小沼さん
            // 「取込側もスタッフは止めてECSを正に」・正本＝EcsMaster::staffOnly。下見と同じ判定）。
            //   毎朝の自動取込もここを通る。ECSにまだ無い案件（新しく作る）は、今までどおり表の人で作る。
            if ($existing !== null && EcsMaster::staffOnly($office, (string) $info['date'])) {
                $assignments = [];
            }
            // 取り込んだ＝もう「外している」案件ではない（2026-10-21・正本＝SheetSkipMemory）。
            if ($existing !== null) {
                SheetSkipMemory::forget((string) $existing->id);
            }

            // アサインの状態＝これからの案件は「仮」（まだ動かせるように・2026-08-26 baba選択）。
            $assignStatus = $mode === self::MODE_FUTURE ? '仮' : '確定';

            // シートの「巻き取り／ヘルプ」の印（無ければ空文字）。
            $crossKind = $get('拠点間の関わり');
            // ⚠ ECSが正の日（空欄だけ埋める）は、拠点・巻き取りの記録も変えない（下見に出ない変更をしない・2026-12-21）。
            $crossPlan = $crossKind !== '' && ! $ecsFill ? self::crossPlan($get('拠点間の元'), $get('拠点間の先'), $office, $shareOffice) : null;

            $isFuture = $mode === self::MODE_FUTURE;
            // 「人を足すだけ」＝消さない・今いる人の行は書き換えない（2026-12-16 小沼さん）。
            // ECSが正の日の「空欄だけ埋める」も、人は足すだけ（2026-12-21 小沼さん「ECSにいない人だけ足す」）。
            // 今日〜ECSが正の前の日も、人は足すだけ（2026-12-21 小沼さん「足すだけにする」・正本＝EcsMaster::staffOnly。下見と同じ判定）。
            //   毎朝の自動取込もここを通る＝表への書き込みが遅れた・古い表を取り込んだときに、ECSのアサインが消えない。
            $addOnly = ! empty($edit['addOnly']) || $ecsFill || EcsMaster::staffOnly($office, (string) $info['date']);

            // ECSの案件IDをアサイン表へ書き戻すための目印（2026-09-15 baba要望）。
            // 「どの列の案件が、ECSのどのIDになったか」をここで拾って、あとで受信箱に残す。
            $seriesCol = $entry['col'] ?? null;
            $sheetIdHere = $entry['sheetId'] ?? null;

            DB::transaction(function () use ($existing, $attrs, $date, $assignments, $assignStatus, $isFuture,
                $crossKind, $crossPlan, $shareOffice, $office, $seriesCol, $sheetIdHere, $addOnly, $ecsFill, &$idChanges, &$created, &$updated, &$assignCount, &$shared,
                &$idsByColumn, &$needParent) {
                if ($existing) {
                    // ⚠ 公開の状態（staff_published）は、読み込み直しでは触らない（2026-08-28 baba報告）。
                    //   スタッフを1人足すためにアサイン表を読み込み直しただけで**公開が取り消され**、
                    //   募集がスタッフの画面から消えていた。公開の入口は公開ボードの1つだけ、
                    //   という決まりに合わせる（案件登録の上書き更新も同じく触っていない）。
                    //
                    // ⚠ ただし「過去」で入れてしまったものを「これから」で入れ直したときだけは、
                    //   非公開に戻す。過去あつかいは公開済みで入るので、そのままだと
                    //   **これからの案件のクライアント名・会場がスタッフ全員に見えたまま**になる。
                    //   見分け方＝過去で入った案件は「募集しない」かつ「確定」になっている。
                    // ⚠ 公開ボードで一度「公開」にした案件は、過去あつかいで入ったものではない（2026-10-26 0483：
                    //   日別ボードで「募集しない」にした確定案件を、取り込みが過去扱いして非公開に戻していた）。
                    $wasPastImport = ! (bool) $existing->is_recruiting && (string) $existing->status === '確定'
                        && empty($existing->published_offices);
                    if (! ($isFuture && $wasPastImport)) {
                        unset($attrs['staff_published']);
                    }
                    $oldDate = optional($existing->start_date)->format('Y-m-d');
                    $existing->fill($attrs)->save();

                    // 100行目のIDで結び付いて、シートで日程が変わっていたとき（2026-09-29）。
                    // その案件のアサインも新しい日へ移す（古い日に人が取り残されないように）。
                    // ⚠ 新しい日にもう同じ人がいれば、古い日のほうを消す（同じ案件×人×日は1行＝unique）。
                    if ($oldDate !== null && $oldDate !== $date) {
                        foreach (Assignment::where('project_id', $existing->id)->whereDate('date', $oldDate)->get() as $old) {
                            $clash = Assignment::where('project_id', $existing->id)
                                ->where('staff_id', $old->staff_id)->whereDate('date', $date)->exists();
                            $clash ? $old->delete() : $old->update(['date' => $date]);
                        }
                    }
                    $project = $existing;
                    $updated++;
                } else {
                    $project = Project::create($attrs + ['id' => $this->nextProjectId($date)]);
                    $created++;
                }

                // どの列の案件が、ECSのどのIDになったか（アサイン表への書き戻し用）。
                // ⚠ 取り込んだ結果そのものを残す＝あとで探し直さない。
                //   探し直すと「似ている別の案件」のIDを書き戻してしまうことがある。
                if ($seriesCol !== null) {
                    $idsByColumn[(int) $seriesCol] = $project->id;
                    // シートの100行目とは違う案件につないだ（手でつなぎ直した・ずれたIDを使わなかった）。
                    // ⚠ 毎朝の書き戻しは「シートのIDが合っていれば触らない」ので、ここで記録しないと書き換わらない。
                    // ⚠ 100行目が空の列も記録する（from＝''）。空の列は毎朝「日付とコンテンツが両方合うか」で確かめるので、
                    //   名前が違う（＝手でつないだ）案件のIDが書かれないままだった（2026-09-30 baba「IDでつないだのに書かれない」）。
                    if (($sheetIdHere ?? '') !== $project->id) {
                        $idChanges[(string) $seriesCol] = ['from' => (string) ($sheetIdHere ?? ''), 'to' => $project->id];
                    }
                }

                // リハ・予備日・前日設営は、全部入れ終わってから本番に紐づける（下のまとめ処理）。
                // ⚠ ここで探さない。リハが本番より先に並んでいると、その時点ではまだ本番が無い。
                // ⚠ ECSが正の日（空欄だけ埋める）は本番へのつなぎもしない（下見に出ない変更をしない・2026-12-21）。
                if (! $ecsFill && ($project->date_type ?? '本番') !== '本番' && empty($project->parent_project_id)) {
                    $needParent[] = $project->id;
                }

                // 巻き取り・ヘルプを「拠点間の関わり」として記録する（2026-08-28 baba要望）。
                // ⚠ シートに「他拠点」としか書かれていない側は、画面で選んだ相手の拠点を使う。
                //   選んでいなければ、これまでどおり備考の文字だけ（勘で拠点を決めない）。
                // 向き＝[持ち主, 巻き取る側]（正本 crossPlan・2026-11-09）。持ち主が取り込んだ拠点と違えば
                // 案件の登録拠点を持ち主にする（他拠点→東＝名古屋の案件を東京が巻き取る）。
                if ($crossPlan !== null) {
                    [$owner, $taker] = $crossPlan;
                    $kind = str_contains($crossKind, '巻き取り') ? '巻き取り' : 'ヘルプ';
                    if ((string) $project->office !== $owner) {
                        $project->office = $owner;
                        $project->save();
                    }
                    // 前に逆向きで記録したもの（持ち主の拠点への関わり）は意味が無いので消す。
                    ProjectShare::where('project_id', $project->id)->where('office', $owner)->delete();
                    ProjectShare::updateOrCreate(
                        ['project_id' => $project->id, 'office' => $taker],
                        ['kind' => $kind, 'created_by' => Auth::id()]
                    );
                    $shared++;
                }

                // その案件のこの取込ぶんは作り直す（取り込み直しで二重にならないように）。
                // ⚠ 消すのは「この取込が入れる役割」で、しかも「この日」だけ。
                //   他の画面で入れた役割や、同じ案件の別の日は消さない。
                $roles = $addOnly ? [] : array_values(array_unique(array_column($assignments, 'role')));
                // 消す前に「確定していた人」を覚えておく（2026-10-08 baba「確定してた人も仮になっちゃうのはやめてほしい」）。
                // ⚠ 作り直すと、ECSで確定にした人までシートの取込で「仮」に戻っていた。
                //   シートにまだ並んでいる人は、確定と「誰がいつ確定したか」をそのまま引き継ぐ。
                $wasConfirmed = [];
                // 同じく「人ごとの備考」も覚えておく（2026-11-30 小沼さん）。
                // ⚠ 作り直すと、ECSで書いた備考（アサイン表の「備考」列）が取込のたびに消えていた。
                //   シートの備考が空の人は、ECSの備考をそのまま引き継ぐ。
                $wasRemark = [];
                if ($roles) {
                    $old = Assignment::where('project_id', $project->id)
                        ->whereDate('date', $date)
                        ->whereIn('role', $roles);
                    foreach ((clone $old)->get() as $o) {
                        if ($o->status === '確定') {
                            $wasConfirmed[(string) $o->staff_id] = $o->only(['assigned_by', 'assigned_at', 'confirmed_by', 'confirmed_at']);
                        }
                        if (trim((string) $o->remark) !== '') {
                            $wasRemark[(string) $o->staff_id] = (string) $o->remark;
                        }
                    }
                    $old->delete();
                    // まとめて消したぶんは Assignment の見張りを通らない＝Dを外したとき用に、写しの合わせ直しを予約する。
                    \App\Support\DirectorSync::queueRefresh($project->id);
                }

                foreach ($assignments as $a) {
                    // 備考の決まり（2026-11-30 小沼さん）：シートに書いてあればシートのとおり、空ならECSにあった備考を残す。
                    $remark = isset($a['remark']) ? $a['remark'] : ($wasRemark[(string) $a['id']] ?? null);
                    // 同じ案件×同じ人×同じ日は1行（unique）。取り違え防止でIDで入れる。
                    // 「誰がいつ確定したか」の記録は AssignmentStamp が正本（2026-08-20）。
                    // ⚠ 既存行を探すときは whereDate で「日付部分」だけ照合する。
                    //   DBには「2027-09-01 00:00:00」の形で入るので、文字列の完全一致だと
                    //   取りこぼして新規作成→重複エラーになる（2026-08-25 に実際に踏んだ既知の罠）。
                    $row = Assignment::where('project_id', $project->id)
                        ->where('staff_id', $a['id'])
                        ->whereDate('date', $date)
                        ->first();
                    if ($row && $addOnly) {
                        continue;   // 足すだけ＝もういる人はECSのまま（役割・備考・状態を変えない）
                    }
                    if ($row) {
                        // 確定している人は仮に戻さない（役割だけシートに合わせる）。
                        $status = $row->status === '確定' ? '確定' : $assignStatus;
                        // 読めない役割の書き方（BKなど）は担当メモへ。ECSで書いたメモがあれば上書きしない。
                        $memo = isset($a['note']) && trim((string) $row->note) === '' ? ['note' => $a['note']] : [];
                        // 備考はシートに書いてあるときだけ上書き（空なら行に残っている備考に触らない）。
                        $memo += isset($a['remark']) ? ['remark' => $a['remark']] : [];
                        $row->update(['role' => $a['role'], 'status' => $status] + $memo
                            + AssignmentStamp::forUpdate($row, $status));
                    } elseif (isset($wasConfirmed[(string) $a['id']])) {
                        Assignment::create([
                            'project_id' => $project->id,
                            'staff_id' => $a['id'],
                            'date' => $date,
                            'role' => $a['role'],
                            'status' => '確定',
                            'note' => $a['note'] ?? null,
                            'remark' => $remark,
                        ] + $wasConfirmed[(string) $a['id']]);
                    } else {
                        Assignment::create([
                            'project_id' => $project->id,
                            'staff_id' => $a['id'],
                            'date' => $date,
                            'role' => $a['role'],
                            'status' => $assignStatus,
                            'note' => $a['note'] ?? null,
                            'remark' => $remark,
                        ] + AssignmentStamp::forCreate($assignStatus));
                    }
                    $assignCount++;
                }
            });
        }

        // リハ・予備日・前日設営を「紐づく本番」につなぐ（2026-09-15 baba要望）。
        // ⚠ **全部入れ終わってからまとめて探す。**
        //   リハが本番より先に並んでいると、その時点ではまだ本番が入っていないため。
        // ⚠ **1件に決められないものは紐づけない。**黙って正しくない本番にぶら下げると、
        //   誰も気づけない。決められなかったものは一覧にして知らせる。
        $linked = 0;
        $unlinked = [];
        foreach (array_unique($needParent) as $childId) {
            $child = Project::find($childId);
            if (! $child || ! empty($child->parent_project_id)) {
                continue;
            }

            $parent = ScheduleMark::findParent(
                (string) $child->project_name,
                $child->client,
                (string) ($child->office ?? ''),
                optional($child->start_date)->format('Y-m-d') ?? '',
                $child->id
            );

            $label = ($child->start_date ? $child->start_date->format('n/j') : '日付なし')
                .'『'.($child->project_name ?: '（名称未定）').'』'
                .'（'.($child->date_type ?: '本番').'）';

            if ($parent === null) {
                $unlinked[] = $label;

                continue;
            }

            $child->parent_project_id = $parent->id;
            $child->save();
            $linked++;
        }

        // 受信箱から取り込んだときは「いつ反映したか」を残す（2026-09-10）。
        // ⚠ これが「どこまで反映したか」の記録になる。受信箱の一覧では、これと
        //   「シートの中身が変わった日時」を比べて、見るべき月に印を付ける
        //   （見方の正本＝App\Models\SheetSync::needsAttention）。
        if ($read['sync'] !== null) {
            $read['sync']->forceFill([
                'applied_at' => Carbon::now(),
                'applied_by' => Auth::id(),
                // ECSの案件IDをアサイン表へ書き戻すための対応表（2026-09-15 baba要望）。
                // 「シートの何列目 → ECSのID」。毎朝GASが受け取って、アサイン表の
                // **100行目**（表の下の空いているところ）に書き込む。
                // ⚠ 行を増やさない＝既存のレイアウトを壊さない、という baba の指定。
                // ⚠ 前回の記録に**足していく**（2026-09-30）。取り込まなかった行（「✅ 変化なし」でチェックが外れた行など）の
                //   記録まで消していたので、チェック0件で取り込むと、手でつないだIDが全部わからなくなっていた。
                'project_ids' => array_replace((array) ($read['sync']->project_ids ?? []), array_map('strval', $idsByColumn)) ?: null,
                'id_changes' => array_replace((array) ($read['sync']->id_changes ?? []), $idChanges) ?: null,
            ])->save();
        }

        return [
            'error' => null,
            'status' => $this->buildMessage($isMonthly, $created, $updated, $assignCount, $skipped, $errors, $unmapped, $mode, $shared, $cancelled, $estimated, $linked, $unlinked, $otherOffices, $office, $ecsMasterSkipped),
            'missing' => array_keys($missingNames),
            'newContents' => array_keys($this->newContentNames),
            'ambiguous' => array_keys($ambiguousNames),
            'unknownRoles' => array_values(array_unique($unknownRoles)),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * 「見出し＋値」から、ECSの正式な項目名で値を取り出す関数を作る。
     * 読み替え（日程→開催日 など）は ProjectImportColumns が正本。
     */
    private function cellReader(array $header, array $row): callable
    {
        $map = ProjectImportColumns::resolve($header)['map'];

        return function (string $name) use ($map, $row) {
            $i = $map[$name] ?? null;
            $value = ($i !== null && isset($row[$i])) ? trim((string) $row[$i]) : '';
            if ($value === '') {
                return '';
            }
            if (in_array($name, ProjectImportColumns::TIME_COLUMNS, true)) {
                return ProjectImportColumns::normalizeTime($value) ?: $value;
            }

            return $value;
        };
    }

    /**
     * list形式のアサイン＝D／MC／OP／スタッフ の列に書かれた氏名から作る。
     * ⚠ 「スタッフ」列は役割が書かれていないので FC として入れる（baba確定）。
     *
     * @return list<array{id:string, role:string}>
     */
    private function assignmentsFromColumns(callable $get, array $people, array &$missing, array &$ambiguous): array
    {
        $out = [];
        foreach (ProjectImportColumns::ASSIGN_COLUMNS as $column => $role) {
            $cell = $get($column);
            if ($cell === '') {
                continue;
            }
            $found = PersonLookup::resolveNames($cell, $people);
            foreach ($found['missing'] as $n) {
                $missing[$n] = true;
            }
            foreach ($found['ambiguous'] as $n) {
                $ambiguous[$n] = true;
            }
            foreach ($found['ids'] as $id) {
                $out[] = ['id' => $id, 'role' => $role];
            }
        }

        return $out;
    }

    /**
     * 月シート形式のアサイン＝1人ずつ「氏名＋役割」が書かれているのでそのまま使う。
     * list形式より正確に入る（list は「スタッフ」列がまとめて FC になる）。
     *
     * ⚠ 知らない役割の書き方（BK・赤サポ など）は、**FCとして入れて、書いてあったとおりを担当メモに残す**
     *   （2026-10-19 baba決定。それまでは「入れずに知らせる」だったが、11/25 橘さん（BK＝バンカー）のように
     *    アサイン表にいる人がECSから黙って外れていた）。一覧で知らせるのは今までどおり。
     *   役割が空欄のときは「現場」として FC で入れる（誰が入ったかは残したいため）。
     *
     * remark＝シートの人ごとの備考（空でないときだけ。2026-11-30 小沼さん）。
     *
     * @return list<array{id:string, role:string, note?:string, remark?:string}>
     */
    private function assignmentsFromPeople(array $rows, array $people, array &$missing,
        array &$ambiguous, array &$unknownRoles): array
    {
        $out = [];
        foreach ($rows as $person) {
            $found = PersonLookup::resolveNames($person['name'], $people);
            foreach ($found['missing'] as $n) {
                $missing[$n] = true;
            }
            foreach ($found['ambiguous'] as $n) {
                $ambiguous[$n] = true;
            }
            if ($found['ids'] === []) {
                continue;
            }

            $raw = trim((string) ($person['role'] ?? ''));
            $note = '';
            if ($raw === '') {
                $role = AssignmentRole::FC;      // 役割が空＝現場として残す
            } else {
                $role = AssignmentRole::fromLabel($raw);
                if ($role === null) {
                    $unknownRoles[] = $raw;      // 知らない書き方＝知らせる
                    // 「D・OP」「運動会SD」などは役割を推し量る。それでも読めなければFC。
                    // どちらも人は落とさず、書いてあったとおりを担当メモに残す（2026-10-19 baba）。
                    $role = AssignmentRole::guessFromLabel($raw) ?? AssignmentRole::FC;
                    $note = $raw;
                }
            }

            // 人ごとの備考（2026-11-30 小沼さん）。空のときは入れない＝取込でECSの備考を消さないため。
            // ⚠ assignments.remark は255文字まで（MySQLで入りきらずに止まらないよう切る）。
            $remark = mb_substr(trim((string) ($person['remark'] ?? '')), 0, 255);

            // 1マスに複数人が書いてあって複数IDに分かれたときは、全員に同じ備考を入れる。
            foreach ($found['ids'] as $id) {
                $out[] = ['id' => $id, 'role' => $role]
                    + ($note !== '' ? ['note' => $note] : [])
                    + ($remark !== '' ? ['remark' => $remark] : []);
            }
        }

        return $out;
    }

    /**
     * 運営人数を決める（最大・最少・仮かどうか）。
     *
     * 【2026-09-09 baba決定】シートの運営人数が空のときは、**案件のCSV取込とまったく同じやり方**で
     * 「仮」の人数を入れる（それまでは空＝0のままだった）。
     *
     * 【なぜ】運営人数が0だと、アプリ中の「必要◯名／あと◯名」がぜんぶ0になり、
     * **足りているように見えて**自動アサインの対象からも外れる。気づかないまま人が足りないのが一番こわい。
     *
     * ⚠ 出し方の正本は App\Support\RequiredCountEstimate（コンテンツの必要人数→参加人数から規模→最少5名）。
     *   ここにも画面にも計算を書き写さない。
     * ⚠ 「メンバー欄に並んでいる人数」では埋めない（2026-08-28 baba）。それは実際に入った人の数で、
     *   必要人数ではない。書いてある案件と書いていない案件が混ざったときに気づけなくなる。
     * ⚠ 入れた数は必ず「仮」（count_tentative）にする。セールスが入れた本当の数と見分けが付かなくなるため。
     *
     * @return array{max:?int, min:?int, tentative:bool, reason:string}
     */
    private function countFor(callable $get, string $name, string $count): array
    {
        $max = Headcount::parse($count)['max'];
        if ($max !== null) {
            return ['max' => $max, 'min' => Headcount::parse($count)['min'], 'tentative' => false, 'reason' => ''];
        }

        $guests = ($g = Headcount::guestCount($get('お客様人数'))) === null ? '' : (string) $g;
        $est = RequiredCountEstimate::for(
            $this->resolveContentIds($name),
            $get('案件規模') ?: null,
            $guests !== '' ? (int) $guests : null
        );

        return ['max' => $est['count'], 'min' => null, 'tentative' => true, 'reason' => $est['reason']];
    }

    /**
     * 1行 → projects に入れる値。
     *
     * 通常の取込と同じ読み替えを使う。「過去」と「これから」で変わるのは末尾の4つだけ
     * （状態・公開・募集・確度）。読み取りは共通のまま。
     */
    private function projectAttributes(callable $get, string $name, string $date,
        string $count, ?string $client, ?string $meetTime, string $office,
        string $mode = self::MODE_PAST, bool $hasPeople = false, ?array $estimate = null): array
    {
        $guests = ($g = Headcount::guestCount($get('お客様人数'))) === null ? '' : (string) $g;
        $teams = $this->digits($get('チーム数'));
        $future = $mode === self::MODE_FUTURE;

        // コンテンツ名に「リハ」などの印が付いていたら、日程種別として読み取る
        // （2026-09-15 baba「リハはコンテンツ名にリハって書いてあることが多い」）。
        // ⚠ 月ごとのアサイン表には「日程種別」の欄が無いので、ここでしか分からない。
        // ⚠ 印を外した名前を使う。外さないと
        //   ①コンテンツ台帳に「綱引き大会(リハ)」という新しいコンテンツが増える
        //   ②本番と名前が違うので紐づけられない。
        // 正本＝App\Support\ScheduleMark。
        $mark = ScheduleMark::detect($name);
        if ($mark !== null) {
            $name = $mark['clean'];
        }
        // 運営人数（空欄なら「仮」で置く）。⚠ 出し方は countFor の1か所（画面にも書き写さない）。
        $head = $estimate ?? $this->countFor($get, $name, $count);

        // コンテンツ（複数可・台帳には足さない・2026-09-29）。正本＝ImportContents。
        $contents = $this->contentsOf($name);

        return [
            // 案件名＝コンテンツ名を「・」でつないだもの（案件登録の画面と同じ作り方）。
            'project_name' => implode('・', $contents['names']),
            // 登録拠点＝画面で選んだ拠点（既定は取り込んだ人の拠点）。
            // ⚠ ここが空だと案件一覧の拠点しぼりに引っかからず、誰にも見えない案件になる。
            // ⚠ 他拠点のアサイン表を代わりに取り込むことがあるので、取り込んだ人の拠点で
            //   決め打ちにしない（東北の案件が東京の案件として入ってしまう・2026-08-25 baba）。
            'office' => $office,
            // ⚠ 取込では台帳に足さない（過去もこれからも・2026-09-29 baba）。台帳に無い名前は単発として names に残る。
            'content_ids' => $contents['ids'],
            'content_names' => $contents['names'],
            'category' => $get('区分') ?: null,
            'yomi' => $get('確度') ?: '確定',
            'scale' => $get('案件規模') ?: null,
            // 募集するか。過去案件はしない（スタッフ画面に「募集中」として出さないため）。
            // これからの案件は募集する＝ただしシートに「メンバー募集なし」と書いてあれば しない。
            // ⚠ 募集ONだけではスタッフに見えない（公開ボードで公開して初めて出る）。
            'is_recruiting' => $future && $get('スタッフ募集') !== '募集しない',
            'is_multi' => $get('複数案件') === 'あり',
            // 日程種別＝シートに欄があればそれ、無ければコンテンツ名の印から読む、どちらも無ければ本番。
            // ⚠ 紐づく本番（parent_project_id）はここでは決めない。取り込みが全部終わってから
            //   まとめて探す（リハが本番より先に並んでいると、その時点ではまだ本番が無いため）。
            'date_type' => $get('日程種別') ?: ($mark['kind'] ?? '本番'),
            'sales_owners' => $get('営業担当') ? [$get('営業担当')] : null,
            'format' => $get('実施形態') ?: null,
            'online_tool' => $get('オンラインツール') ?: null,
            'broadcast' => $get('配信種別') ?: null,
            'operation_place' => $get('運営場所') ?: null,
            'client' => $client,
            'agency' => $get('代理店名') ?: null,
            'staff_role' => $get('担当体制') ?: null,
            'start_date' => $date,
            'start_time' => $meetTime,
            'end_time' => $get('解散時間') ?: null,
            'event_enter_time' => $get('イベント入場') ?: null,
            'event_start_time' => $get('イベント開始') ?: null,
            'event_end_time' => $get('イベント終了') ?: null,
            'location' => $get('会場住所') ?: null,
            'is_outdoor' => $get('屋内外') ? ($get('屋内外') === '屋外') : null,
            'lodging' => $get('宿泊') ?: null,
            'assembly_type' => $get('集合形式') ?: null,
            // ⚠ 数字だけ抜き出すと「6〜8」が「68」になる。範囲の読み取りは Headcount が正本。
            // ⚠ シートが空欄のときは「仮」の人数が入る（2026-09-09 baba決定。countFor を見ること）。
            'required_count' => $head['max'],
            'required_count_min' => $head['min'],
            // 空欄から出した仮の人数か（案件一覧に「仮」と出る／あとで人が本当の数を入れる）。
            'count_tentative' => $head['tentative'],
            'guest_count' => $guests !== '' ? (int) $guests : null,
        ] + (
            // 運営人数が「0」＝IKUSAは運営に入らない＝アサイン不要（2026-10-09 baba）。
            // 1名以上なら人を入れる案件に戻す。⚠ 空欄（仮の人数）のときは触らない＝ECSで付けた印を消さない。
            $head['tentative'] ? [] : ['no_assign' => (int) $head['max'] === 0]
        ) + [
            'team_count' => $teams !== '' ? (int) $teams : null,
            'is_repeat' => $get('リピート') === 'あり',
            'alcohol' => $get('お酒') ? ($get('お酒') === 'あり') : null,
            'catering' => $get('ケータリング') ?: null,
            // 旧い名前（SANWA・クラシックプロ大など）は今の名前（サンワ・CLASSIC PRO大）で受ける（12/3）
            'audio_equipment' => \App\Support\OfficeOptions::renameOld('audio_equipment', $get('音響機材') ?: null),
            'transport' => $get('移動車両') ?: null,
            'pub_logo' => $get('ロゴ') ?: null,
            'pub_camera' => $get('カメラ') ?: null,
            'pub_article' => $get('事例記事') ?: null,
            'pub_video' => $get('動画') ?: null,
            'goods_owner_id' => $this->personIdByName($get('物品担当')),
            'ops_sheet_url' => $get('運営シートURL') ?: null,
            'prep_line_created' => $this->isDone($get('準備:LINE作成')),
            'prep_line_sent' => $this->isDone($get('準備:LINE概要送付')),
            'prep_line_double_check' => $this->isDone($get('準備:LINEダブルチェック')),
            'prep_handover' => $this->isDone($get('準備:引き継ぎ')),
            'prep_script' => $this->isDone($get('準備:台本')),
            'note' => $this->noteWithMarks($get),
            // キャンセルの案件は「イベント数に数えない」で入れる（実施していないため。2026-08-26 baba要望）。
            // ⚠ 案件の状態（status）は 未着手/調整中/確定/完了 の4つしか無いので、キャンセルは
            //   ここと備考で表す。数え方の正本は App\Support\EventCount（null＝自動／false＝数えない）。
            // 「営業案件」もイベント数に数えない（体験会・EXPO と同じ扱い。2026-08-27 baba）。
            'count_as_event' => ($this->sheetCancelled($get) || $get('イベント数') === '数えない') ? false : null,
            // 案件の状態。過去の実績＝確定。これから＝まだ動くので「調整中」（人が1人も
            // 入っていなければ「未着手」）＝アサインが必要な案件として日別ボードにも出る。
            'status' => $future ? ($hasPeople ? '調整中' : '未着手') : '確定',
            // スタッフに見せるか。過去の実績＝公開済み（本人が自分の履歴として見られるように）。
            // ⚠ これからの案件は**未公開**で入れる（2026-08-26 baba選択）。取り込んだ瞬間に
            //   クライアント名・会場までスタッフ全員に見えてしまうため。公開の入口は
            //   公開ボードの「公開する」1つだけ、という決まりを崩さない（2026-08-20）。
            'staff_published' => ! $future,
        ] + (
            // これからの案件でシートにキャンセルの印がある＝ECSの案件もキャンセルにする（2026-11-16 小沼さん決定）。
            // ⚠ 印が無いときは**列ごと入れない**＝is_cancelled に触らない。ECSで手でキャンセルにした案件を、
            //   取込が勝手に「実施」へ戻さないため（戻すのは人が「実施に戻す」で行う）。
            // ⚠ 終わった案件はキャンセルの印があると取り込まない（import の手前で飛ばす）ので、ここは通らない。
            $future && $this->sheetCancelled($get) ? ['is_cancelled' => true] : []
        );
    }

    /**
     * シートに「キャンセル」の印があるか（2026-11-16）。
     * ⚠ 判定はここ1か所。下見・取込（飛ばす／案件をキャンセルにする）・イベント数・備考で同じものを使う。
     */
    /** 他の拠点の案件を飛ばす判定をしない取込先（東京の表は今までどおり・otherOffice）。 */
    private const OTHER_OFFICE_CHECK_OFF = ['東京'];

    private function sheetCancelled(callable $get): bool
    {
        return $get('キャンセル') !== '';
    }

    /**
     * 取込先の拠点と、シートの印から読んだ「案件の持ち主の拠点」が違うか（2026-11-16 小沼さん決定）。
     * ⚠ 判定はここ1か所。下見（灰色・理由）と取込（飛ばす・結果に出す）で同じものを使う。
     *
     * 【なぜ】名古屋の表には、ヘルプ・巻き取りで関わった東京・大阪などの案件も載っている。
     *   そのまま入れると、東京で取込済みの案件に当たって東京側のアサインを消して入れ直すか、二重登録になる。
     *
     *   null … 飛ばさない（持ち主が読めない・取込先と同じ）＝今までどおり
     *   other … 持ち主がはっきり別の拠点＝取り込まない（人が選んでも入れない）
     *   ambiguous … 候補が複数で取込先も含む（「イベント阪名福（巻き取り）」）＝勝手に決めない。
     *               はじめは取り込まない。人が下見でチェックを入れたときだけ入れる（edits の takeOther）。
     * ⚠ 東京の表の矢印（「東→他拠点」）は持ち主の拠点として読まない（MonthlySheetReader::ownerFromMark）。
     *
     * @return array{kind: 'other'|'ambiguous', owners: list<string>, note: string}|null
     */
    public static function otherOffice(string $owner, string $office): ?array
    {
        // ⚠ 東京として取り込むときは飛ばさない＝東京の表の動きは今までどおり（2026-11-16）。
        //   東京の表（2025年）にも「イベント阪名福（巻き取り）」「イベント阪名福（ヘルプのみ）」「イベント福」が載っていて、
        //   東京の表では「東京の案件を地方の拠点が巻き取った・手伝った」の意味で、東京の案件として取込済みのため。
        if (in_array($office, self::OTHER_OFFICE_CHECK_OFF, true)) {
            return null;
        }
        $owners = array_values(array_filter(array_map('trim', explode(MonthlySheetReader::OWNER_SEP, $owner)), fn ($o) => $o !== ''));
        if ($owners === [] || $office === '' || $owners === [$office]) {
            return null;
        }
        $names = implode(MonthlySheetReader::OWNER_SEP, $owners);
        if (count($owners) >= 2 && in_array($office, $owners, true)) {
            return ['kind' => 'ambiguous', 'owners' => $owners,
                'note' => '⚠ どの拠点の案件か決められません（シートの印＝'.$names.'）。はじめは取り込みません。'
                    .$office.'の案件なら、チェックを入れてください'];
        }

        return ['kind' => 'other', 'owners' => $owners,
            'note' => '他の拠点の案件なので取り込みません（'.$names.'の案件）'];
    }

    /**
     * 備考＝シートの備考に、月シートの「日程の上の印」を足したもの（2026-08-26 baba要望）。
     *
     * 【なぜ備考なのか】
     * ・キャンセル … 案件の状態（status）に「キャンセル」が無い。作るとアサイン画面の
     *   進み方（未着手→調整中→確定→公開）まで作り直しになるので、いまは備考＋
     *   「イベント数に数えない」で表す。
     * ・巻き取り／ヘルプ … 本来は拠点間共有（project_shares）に入れるものだが、
     *   **どの拠点から来たのかがシートに書かれていない**。勘で拠点を決めると拠点別の集計が
     *   狂うので、備考に書き残すだけにする。
     *
     * ⚠ 毎回シートから作り直すので、取り込み直しても同じ文字が二重に増えることはない。
     */
    private function noteWithMarks(callable $get): ?string
    {
        $marks = [];
        if ($this->sheetCancelled($get)) {
            $marks[] = 'キャンセル';
        }
        if ($get('拠点間の関わり') !== '') {
            $marks[] = self::crossNote($get('拠点間の関わり'), $get('拠点間の元'), $get('拠点間の先'));
        }
        // 「営業案件」＝イベント数に数えないもの。数えない理由が案件を見て分かるように残す
        // （実施形態が空で入るので、備考が無いと「入れ忘れ」に見える）。
        if ($get('イベント数') === '数えない') {
            $marks[] = '営業案件（イベント数に数えない）';
        }

        // ECSが表に書いた案件の印「ECSから作成／」は外す（2026-12-07）。
        // ⚠ 外さないとECSの備考に印が入り、翌朝から毎日「備考が変わります」の差分が出る。
        $note = trim(self::stripEcsMark($get('備考')));
        $head =$marks ? '【'.implode('・', $marks).'】' : '';

        return ($head.$note) ?: null;
    }

    /**
     * 画面の表で直した内容を受け取る（2026-08-25 baba要望）。
     *
     * 【なぜ「直した分だけ」を送るのか】
     * CSVそのものは今までどおりサーバーが読む。画面から送るのは「上書きする値」だけにして、
     * 読み取りの決まりを増やさない。⚠ 画面にもう1つ読み取りを書くと、片方だけ直して
     * 食い違う事故が起きる（この画面で実際に起きやすい）。
     *
     * 形： {"0":{"date":"2027-09-01","name":"謎解き","client":"〇〇株式会社","count":"5","skip":false}, ...}
     * 鍵は「CSVの何件目か」（0から数える）。
     *
     * @return array<int, array{date?:string,name?:string,client?:string,count?:string,skip?:bool}>
     */
    private function editsFromRequest(Request $request): array
    {
        $raw = $request->input('edits');
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];   // 壊れていたら「直していない」と同じ扱い＝CSVのまま取り込む
        }

        $edits = [];
        foreach ($decoded as $index => $edit) {
            if (! is_array($edit) || ! is_numeric($index)) {
                continue;
            }
            $clean = [];
            foreach (['date', 'name', 'client', 'count'] as $key) {
                if (array_key_exists($key, $edit) && is_scalar($edit[$key])) {
                    $clean[$key] = (string) $edit[$key];
                }
            }
            if (! empty($edit['skip'])) {
                $clean['skip'] = true;
                // 外した「変わります」の案件と、そのときの差分の指紋（下見が返したもの・2026-10-21）。
                $kt = is_scalar($edit['keepTarget'] ?? null) ? mb_substr(trim((string) $edit['keepTarget']), 0, 40) : '';
                $kf = is_scalar($edit['keepFp'] ?? null) ? (string) $edit['keepFp'] : '';
                if ($kt !== '' && preg_match('/^[0-9a-f]{32}$/', $kf)) {
                    $clean['keepTarget'] = $kt;
                    $clean['keepFp'] = $kf;
                }
            }
            // 「似た案件があるけれど、別の案件として新しく登録する」（2026-09-01 baba要望）。
            // ⚠ 印が無いときは上書き＝二重登録を増やさない側に倒す。
            if (! empty($edit['asNew'])) {
                $clean['asNew'] = true;
            }
            // 「つながった案件は別物＝ECSに無いので新しく登録する」（2026-10-09 baba）。正本＝SheetDiff::target。
            if (! empty($edit['forceNew'])) {
                $clean['forceNew'] = true;
            }
            // どの拠点の案件か決められない案件を、人が見て「取り込む」と決めた（2026-11-16）。正本＝otherOffice。
            if (! empty($edit['takeOther'])) {
                $clean['takeOther'] = true;
            }
            // 項目だけ入れる（2026-10-28）。チェックを付けた変更の項目名（案件の項目名・'staff'＝スタッフの変更）。
            // ⚠ 印が無い＝これまでどおり行まるごと。
            if (isset($edit['only']) && is_array($edit['only'])) {
                $only = [];
                foreach (array_slice($edit['only'], 0, 60) as $field) {
                    if (! is_string($field)) {
                        continue;
                    }
                    // 差分の表の日本語名（「お客様人数」「スタッフ」）も受け付ける。列名に直して使う。
                    if ($field === 'スタッフ') {
                        $field = 'staff';
                    } elseif (! preg_match('/^[a-z_]{1,40}$/', $field)) {
                        $field = (string) ProjectFieldLabels::keyForLabel($field);
                    }
                    if (preg_match('/^[a-z_]{1,40}$/', $field)) {
                        $only[] = $field;
                    }
                }
                $clean['only'] = array_values(array_unique($only));
            }
            // 「人を足すだけ」（2026-12-16 小沼さん・大阪の表）。ECSにいる人は外さない・役割も備考も変えない。
            // ⚠ 案件の項目には触らない＝only は「スタッフ」だけにそろえる（上書きする案件が要る）。
            if (! empty($edit['addOnly'])) {
                $clean['addOnly'] = true;
                $clean['only'] = ['staff'];
            }
            // 手でつなぐECSの案件ID（2026-09-29）。
            // ⚠ 形がおかしくても捨てない＝linkIdFor で「見つかりません」と止める（黙って新しい案件にしない）。
            if (isset($edit['linkId']) && is_scalar($edit['linkId'])) {
                $link = mb_substr(strtoupper(trim((string) $edit['linkId'])), 0, 40);
                if ($link !== '') {
                    $clean['linkId'] = $link;
                }
            }
            if ($clean !== []) {
                $edits[(int) $index] = $clean;
            }
        }

        return $edits;
    }

    /**
     * 取り込んだ案件を「どの拠点の案件」として入れるか。
     *
     * 画面で選んだ拠点。選ばれていない・知らない拠点名のときは自分の拠点にする
     * （知らない名前をそのまま入れると、案件一覧の拠点しぼりに引っかからず
     *   誰にも見えない案件になってしまうため）。
     */
    /**
     * この表の扱い（過去／これから）。
     * ⚠ 知らない値が来たら「過去」にする＝今までの動きを既定にして、事故のときに
     *   「未公開で入って誰にも見えない」より「今までどおり」に倒す。
     */
    private function targetMode(Request $request): string
    {
        return trim((string) $request->input('mode', '')) === self::MODE_FUTURE
            ? self::MODE_FUTURE
            : self::MODE_PAST;
    }

    private function targetOffice(Request $request): string
    {
        $sent = trim((string) $request->input('office', ''));

        if ($sent !== '' && in_array($sent, OfficeScope::options(), true)) {
            return $sent;
        }

        return OfficeScope::filterSingle($request);
    }

    /**
     * 巻き取り・ヘルプの「相手の拠点」（2026-08-28 baba要望）。
     *
     * ⚠ シートには「巻き取り」「ヘルプ」としか書かれておらず、**どの拠点からかが書かれていない**。
     *   勘で決めると拠点別の集計が狂うので、取込の画面で選んでもらう。
     *   選んでいなければ空を返す＝これまでどおり備考に文字を残すだけにする。
     * ⚠ 取込先の拠点と同じものは受け付けない（自分に頼む印は作らない）。
     */
    /**
     * 備考に残す拠点間の印の言い方（2026-11-09 小沼さん）。
     *   ・先（巻き取る側）が拠点名で分かる＝「名古屋巻き取り」（他拠点からこちらへ来たもの以外）
     *   ・先が「他拠点」＝「他拠点に巻き取り」（こちらの案件を他拠点に巻き取ってもらう）
     *   ・それ以外（他拠点→東・向きが読めない）＝「他拠点から巻き取り」（これまでどおり）
     */
    public static function crossNote(string $kind, string $from, string $to): string
    {
        $other = MonthlySheetReader::OTHER_OFFICE;
        if ($to === $other) {
            return $other.'に'.$kind;
        }
        if ($to !== '' && $from !== $other && $from !== '') {
            return $to.$kind;
        }

        return $other.'から'.$kind;
    }

    /**
     * 拠点間の関わりの向き＝[案件の持ち主の拠点, 巻き取る・手伝う拠点]。決められなければ null。
     *   ・シートに両方の拠点名がある（東⇒名）→ そのまま
     *   ・片方が「他拠点」→ そこを画面で選んだ相手の拠点に、拠点名が無い側を取り込んだ拠点にする
     *   ・どちらも読めない（他拠点東 以外の古い書き方）→ 他拠点→取り込んだ拠点 とみなす
     * ⚠ 2026-11-09 まではいつも「持ち主＝取り込んだ拠点・巻き取る側＝選んだ相手」で記録していたため、
     *   「他拠点→東」が逆向き（東京の案件を名古屋が巻き取る）になっていた。
     *
     * @return array{0: string, 1: string}|null
     */
    public static function crossPlan(string $from, string $to, string $office, string $shareOffice): ?array
    {
        $other = MonthlySheetReader::OTHER_OFFICE;
        $pick = fn (string $v, string $fallback) => $v === $other ? $shareOffice : ($v !== '' ? $v : $fallback);
        if ($from === '' && $to === '') {
            $from = $other;
        }
        $owner = $pick($from, $office);
        $taker = $pick($to, $office);
        if ($owner === '' || $taker === '' || $owner === $taker) {
            return null;
        }

        return [$owner, $taker];
    }

    private function shareOffice(Request $request, string $ownOffice): string
    {
        $sent = trim((string) $request->input('share_office', ''));

        if ($sent === '' || $sent === $ownOffice) {
            return '';
        }

        return in_array($sent, OfficeScope::options(), true) ? $sent : '';
    }

    /**
     * 同じ人が同じ案件に2回出てきたら1行にまとめる（後に書かれている役割を採用）。
     *
     * なぜ要るか＝assignments は「案件×人×日」で1行と決まっている（unique）。
     * アサイン表で同じ人が2か所に書かれていることがあるので、ここでまとめておかないと
     * 「5件入れました」と出るのに実際は2件、のように数が合わなくなる。
     *
     * @param  list<array{id:string, role:string}>  $assignments
     * @return list<array{id:string, role:string}>
     */
    private function onePerPerson(array $assignments): array
    {
        $byId = [];
        foreach ($assignments as $a) {
            $byId[$a['id']] = $a;
        }

        return array_values($byId);
    }

    /**
     * 「項目だけ入れる」で選ばれた項目名に、一緒に入れるべき項目を足す（2026-10-28）。
     */
    private function onlyFields(array $only): array
    {
        $fields = [];
        foreach ($only as $field) {
            $fields[] = $field;
            foreach (self::ONLY_ALSO[$field] ?? [] as $more) {
                $fields[] = $more;
            }
        }

        return array_values(array_unique($fields));
    }

    /**
     * 「5名」「10チーム」「50名」から数字だけ取り出す。数字が無ければ空文字。
     *
     * なぜ要るか＝月ごとのアサイン表は「5名」「10チーム」のように単位つきで書かれている
     * （list形式は数字だけ）。どちらでも読めるようにする（2026-08-25）。
     * ⚠ 数字を全部つなげない＝最初の数だけ（2026-10-22・お客様人数が「150…」→「1503」になっていた）。
     *   読み方の正本＝Headcount::firstNumber。
     */
    private function digits(string $value): string
    {
        $n = \App\Support\Headcount::firstNumber($value);

        return $n === null ? '' : (string) $n;
    }

    /** 「済」「○」などが入っていれば「やった」と見なす。 */
    private function isDone(string $value): bool
    {
        return in_array($value, ['済', '○', '◯', '✓', '有', 'あり', 'はい', '1', 'yes', 'OK'], true);
    }

    /**
     * コンテンツ名 → content_ids。
     *
     * ⚠ **過去の取込では、台帳に無い名前を台帳に足さない**（2026-09-16 baba決定）。
     *   理由＝2023年からのアサイン表には昔の表記ゆれ（全角/半角・「(リハ)」付き・略称）が
     *   そのまま入っていて、足すとコンテンツ台帳が使いものにならなくなる。
     *   足さなかった名前は案件に文字として残り（content_names）、画面では「単発」と出る。
     *   取込のあとに一覧で知らせるので、必要なものだけ手で台帳に足して入れ直せる。
     *
     * ⚠ **これからの案件（毎朝の受信箱）は今までどおり台帳に足す。**
     *   こちらは「これから動く新しいコンテンツ」なので、台帳に無いほうが困る。
     *
     * @param  bool  $createMissing  台帳に無い名前を台帳に足すか（過去＝false／これから＝true）
     */
    private function resolveContentIds(string $name): array
    {
        return $this->contentsOf($name)['ids'];
    }

    /**
     * シートのコンテンツ欄 → 台帳のコンテンツ（複数可）。正本＝App\Support\ImportContents。
     *
     * ⚠ **2026-09-29 から、取込では「これから」の案件でも台帳に足さない**（baba「コンテンツは量産しないでほしい」）。
     *   「謎パ・格付けバトル」のように複数書いてある欄を、まるごと1つの新しいコンテンツにしていたため。
     *   台帳に無い名前はその案件だけの単発として残し、取込のあとに一覧で知らせる（黙って落とさない）。
     *
     * @return array{ids: list<string>, names: list<string>, unknown: list<string>}
     */
    private function contentsOf(string $name, bool $remember = true): array
    {
        $this->importContents ??= new ImportContents;
        // 「(リハ)」などの印は外してから探す（保存する案件名も外したもの＝比べるときも同じにする）。
        $mark = ScheduleMark::detect($name);
        if ($mark !== null) {
            $name = $mark['clean'];
        }
        $r = $this->importContents->resolve($name);
        if ($remember) {
            foreach ($r['unknown'] as $u) {
                $this->newContentNames[$u] = true;
            }
        }

        return $r;
    }

    /** 案件IDを発番（P-西暦-連番）。 */
    private function nextProjectId(string $startDate): string
    {
        $prefix = 'P-'.Carbon::parse($startDate)->year.'-';
        $maxSeq = Project::where('id', 'like', $prefix.'%')->get()
            ->map(fn ($p) => (int) substr($p->id, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }

    /** 氏名 → 名簿のID（1人に決まるときだけ）。物品担当に使う。 */
    private function personIdByName(string $name): ?string
    {
        if (trim($name) === '') {
            return null;
        }
        $found = PersonLookup::resolveNames($name, PersonLookup::index());

        return $found['ids'][0] ?? null;
    }

    /** YYYY-MM-DD が実在する日付か。 */
    private function isRealDate(string $date): bool
    {
        [$y, $m, $d] = array_pad(explode('-', $date), 3, '0');

        return checkdate((int) $m, (int) $d, (int) $y);
    }

    /**
     * 下見の1行ぶんの「すでに入っている案件との重なり」（2026-09-01 baba要望）。
     *
     * @return array{kind:string, asNew:bool, was:string, now:string, count:int}
     *   kind: ''＝新しい案件／'same'＝完全に同じ（黙って上書き）／'similar'＝似ている（人に聞く）
     */
    private function dupInfo(array $info, array $found, array $edit): array
    {
        $none = ['kind' => '', 'asNew' => false, 'was' => '', 'now' => '', 'count' => 0];
        if ($info['errors']) {
            return $none;   // そもそも入れられない行は聞かない
        }

        if ($found['exact']) {
            return ['kind' => 'same', 'asNew' => false, 'was' => '', 'now' => '', 'count' => 0];
        }
        if (! $found['similar']) {
            return $none;
        }

        $old = $found['similar'];
        // 何が違うのかが分かるように、案件名・顧客名も並べる（2026-09-29 から名前・顧客の書き方違いも「似ている」に入るため）。
        $fmt = fn ($nm, $cl, $t, $n) => (trim((string) $nm) !== '' ? $nm : '（名称未定）')
            .'／'.(trim((string) $cl) !== '' ? $cl : '顧客名なし')
            .'／集合 '.(trim((string) $t) !== '' ? $t : '未定')
            .'／運営人数 '.(trim((string) $n) !== '' ? $n : '未入力');

        return [
            'kind' => 'similar',
            'asNew' => ! empty($edit['asNew']),
            'was' => $fmt($old->project_name, $old->client, $old->start_time, $old->required_count),
            'now' => $fmt($info['name'], $info['client'], $info['meetTime'] ?? '', $info['count']),
            'count' => $found['similarCount'],
        ];
    }

    /**
     * すでに入っている同じ案件をさがす（2026-09-01 baba要望で作り直し）。
     *
     * 【なぜ2段階にしたか】
     * それまでは「開催日・コンテンツ名・顧客名・**集合時間**」が全部同じときだけ同じ案件とみなしていた。
     * ⚠ そのため、**シートで集合時間や運営人数を直してから取り込み直すと、別の案件として増えていた**
     *   （babaの報告：「2回取り込んでも上書きのはずなのに、同じ案件がちょこちょこ混ざっていた」）。
     *
     * 【いまの決まり】
     *  ・exact   … 開催日・コンテンツ名・顧客名・集合時間が全部同じ → 黙って上書き（今までどおり）
     *  ・similar … 開催日・コンテンツ名・顧客名は同じで、**集合時間だけ違う** → 下見で人に聞く
     *
     * ⚠ 勝手に上書きしない理由＝**同じ日・同じお客様・同じコンテンツで、午前と午後の2本立て**という
     *   本物の別案件がありうる。潰すとアサインごと消えるので、人が選べるようにする。
     * ⚠ 似た案件が2件以上あるときは、いちばん古いもの（先に登録されたもの）を候補にする。
     *
     * 【2026-09-29 に足したこと】（baba「差分取込で、案件登録してあるのに新しい案件になる」）
     *  ・シートの100行目に**ECSの案件ID**があれば、まずそれで決める（毎朝書き戻しているのに使っていなかった）。
     *    ⚠ ただし日付が違えば使わない（列を入れ替えたなどで別の案件のIDが残っていることがある）。
     *  ・コンテンツ名と顧客名は**書き方の違いを無視して**比べる
     *    （コンテンツ＝全角半角・空白・並び順／顧客＝株式会社・（株）・様・空白。正本＝ImportContents）。
     *    ECSで先に登録した案件は「コンテンツ台帳の名前」「株式会社つきの顧客名」になっていて、
     *    シートの書き方と1文字違うだけで新しい案件にしていた。
     *  ・同じ日で「顧客が同じ＋コンテンツが一部重なる」「コンテンツが同じ＋どちらかの顧客が空」も
     *    **似ている案件**として下見で人に聞く（黙って上書きしない＝午前・午後の2本立てがありうる）。
     *
     * @return array{exact: ?Project, similar: ?Project, similarCount: int}
     */
    private function findExisting(?string $date, string $name, ?string $client, ?string $meetTime, ?string $ecsId = null): array
    {
        if (! $date || $name === '') {
            return ['exact' => null, 'similar' => null, 'similarCount' => 0];
        }

        // ① シートに書き戻したECSの案件ID（100行目）＝**IDがあれば必ず同じ案件**（2026-09-29 baba
        //   「アサイン表で取り込んでるIDで管理してるなら同じものって紐づけられるようにしたい」）。
        //   日付・コンテンツ・顧客名が変わっていても、そのIDの案件に上書きする（日程変更もそのまま直る）。
        //   ⚠ そのIDの案件がECSに無い（消した）ときだけ、名前で探す。
        //   ⚠ 同じシートで同じIDが2か所にあるときは、2か所目からはIDを使わない（ecsIdAt の呼び出し側で外す）。
        if ($ecsId !== null && $ecsId !== '') {
            $byId = Project::find($ecsId);
            if ($byId) {
                return ['exact' => $byId, 'similar' => null, 'similarCount' => 0];
            }
        }

        // ⚠ 日付は「2026-01-20 00:00:00」の形で保存されるので、where ではなく whereDate で探す
        //   （where だと一致せず、取り込み直すたびに案件が増えてしまう。既知の罠）。
        $sameDayList = Project::whereDate('start_date', $date)->orderBy('id')->get();

        // ⚠ 時間は「08:00」でも「8:00」でも同じものとして比べる。
        //   保存されるのは整えたあとの「8:00」なので、シートの「08:00」とそのまま比べると
        //   **同じCSVを入れ直しただけで「似た案件」と出てしまう**（正本＝ProjectImportColumns::normalizeTime）。
        $hm = fn ($t) => ProjectImportColumns::normalizeTime((string) $t);
        $want = $hm($meetTime);

        // コンテンツの中身（名前の集まり）と顧客名を、書き方の違いを無視した形にそろえる。
        $keysOf = function (array $names): array {
            $k = explode('|', ImportContents::namesKey($names));

            return array_values(array_filter($k, fn ($s) => $s !== ''));
        };
        $wantNames = $keysOf($this->contentsOf($name, false)['names']);
        $wantClient = ImportContents::clientKey($client);
        $namesOfProject = function (Project $p) use ($keysOf): array {
            $names = is_array($p->content_names) && $p->content_names !== []
                ? $p->content_names
                : $this->contentsOf((string) $p->project_name, false)['names'];

            return $keysOf($names);
        };

        $same = [];     // コンテンツも顧客も同じ（書き方の違いだけ）
        $near = [];     // 似ている（人に聞く）
        foreach ($sameDayList as $p) {
            $pNames = $namesOfProject($p);
            $pClient = ImportContents::clientKey($p->client);
            $namesEq = $pNames === $wantNames;
            $overlap = array_intersect($pNames, $wantNames) !== [];
            $clientEq = $pClient === $wantClient;

            if ($namesEq && $clientEq) {
                $same[] = $p;
            } elseif (($clientEq && $wantClient !== '' && $overlap)
                || ($namesEq && ($pClient === '' || $wantClient === ''))) {
                $near[] = $p;
            }
        }
        $same = collect($same);

        $exact = $same->first(fn (Project $p) => $hm($p->start_time) === $want);
        $others = $same->filter(fn (Project $p) => $hm($p->start_time) !== $want)
            ->concat($near)->values();

        return [
            'exact' => $exact,
            'similar' => $exact ? null : $others->first(),
            'similarCount' => $others->count(),
        ];
    }

    /**
     * すでにある案件に上書きするときに、**書き換えないもの**を外す（2026-09-29）。
     *
     *  ・顧客名：書き方の違いだけ（株式会社の有無など）なら、ECSの書き方を残す。
     *  ・コンテンツ：シートに台帳に無い名前が混ざっているときは、ECSのコンテンツを残す
     *    （ECSで正しく選んである案件を、シートの表記ゆれで単発に変えてしまわないため）。
     * ⚠ 下見（差分の表示）と取込で必ずこれを通す＝「変化なし」と出たのに書き換わる事故を防ぐ。
     */
    private function keepOnUpdate(?Project $target, array $attrs, string $name, ?callable $get = null): array
    {
        if ($target === null) {
            return $attrs;
        }

        // ⚠ **シートが空欄のところは、ECSの値を消さない**（2026-09-29 baba「ECSで登録してるものは？」）。
        //   月ごとのアサイン表には無い欄が多い（日程種別・実施形態・準備のチェック など）。空欄をそのまま
        //   上書きすると、ECSで入れた値が取り込むたびに消えていた。消したいときはECSの画面で消す。
        foreach ($attrs as $k => $v) {
            if ($v === null || $v === '' || $v === []) {
                unset($attrs[$k]);
            }
        }
        // 「あり／済」のときだけ入る印は、シートに書いていない（false）ならECSのままにする。
        foreach (['is_multi', 'is_repeat', 'prep_line_created', 'prep_line_sent', 'prep_line_double_check',
            'prep_handover', 'prep_script'] as $k) {
            if (($attrs[$k] ?? null) === false) {
                unset($attrs[$k]);
            }
        }
        // 取込が決めている既定の値（シートに書いてあるわけではない）は、すでにある案件では使わない：
        //   状態・募集するか＝ECSの画面（日別ボード・公開ボード）で動かすもの／拠点＝巻き取り・ヘルプの案件がある。
        unset($attrs['office']);
        // ⚠ ただし「過去」で入れてしまった案件を「これから」で入れ直したときは、状態・募集を切り替える
        //   （入れ直しで直せる、という今までの決まり。見分け方＝募集しない＋確定。公開の扱いと同じ）。
        $wasPastImport = ! (bool) $target->is_recruiting && (string) $target->status === '確定';
        $toFuture = in_array((string) ($attrs['status'] ?? ''), ['調整中', '未着手'], true);
        if (! ($wasPastImport && $toFuture)) {
            unset($attrs['is_recruiting']);
            // 状態：これからの案件（調整中／未着手）はECSのまま。終わった案件の取込（確定）は、
            //   まだ未着手・調整中のものだけ確定にする（ECSで「完了」にしたものを確定に戻さない）。
            if (($attrs['status'] ?? null) !== '確定' || in_array((string) $target->status, ['確定', '完了'], true)) {
                unset($attrs['status']);
            }
        }
        // 確度＝シートに書いてあるときだけ（空欄だと「確定」になるため）。
        if ($get !== null && trim((string) $get('確度')) === '') {
            unset($attrs['yomi']);
        }
        // 運営人数＝シートが空欄で「仮」の数を出したときは、ECSに人数が入っていればそちらを残す。
        if (! empty($attrs['count_tentative']) && $target->required_count !== null) {
            unset($attrs['required_count'], $attrs['required_count_min'], $attrs['count_tentative']);
        }
        if (ImportContents::clientKey($target->client) === ImportContents::clientKey($attrs['client'] ?? null)) {
            unset($attrs['client']);
        }
        if ($this->contentsOf($name, false)['unknown'] !== []) {
            unset($attrs['project_name'], $attrs['content_ids'], $attrs['content_names']);
        }
        // 音響機材・移動車両は、ECSに入っていればECSが正（2026-12-09 小沼さん）。ECSは号数つき（サンワ1号・IKUSAカー1号など＝
        //   車・音響の空き /gear とカレンダーでつながっている）、アサイン表は号数を書かない＝取り込むと号数が消えていた。
        //   ECSが空のときだけシートの値を入れる。
        foreach (['audio_equipment', 'transport'] as $k) {
            if (trim((string) $target->{$k}) !== '') {
                unset($attrs[$k]);
            }
        }
        // 日程種別（本番／前日設営／予備日／リハ日）は、シートが「本番以外」と言っているときだけ直す（2026-09-29 baba報告）。
        // ⚠ 月ごとのアサイン表には日程種別の欄が無い＝何も書いていなければ「本番」になる。そのまま上書きすると、
        //   ECSで「前日設営」と登録した案件（例 11/2 板橋区）が取り込むたびに本番へ戻っていた。
        if (($attrs['date_type'] ?? '本番') === '本番') {
            unset($attrs['date_type']);
        }

        return $attrs;
    }

    /**
     * この件をどのECSの案件IDでつなぐか（2026-09-29 baba「IDで紐づけを手動でも行えるように」）。
     * 下見で手で入れたID（edits の linkId）＞ シートの100行目のID。
     * 手で入れたIDがECSに無いときはエラーの文を返す（新しく作ってしまわないように）。
     *
     * @return array{0: ?string, 1: ?string}  [使うID, エラーの文]
     */
    private function linkIdFor(array $entry, array $edit): array
    {
        $manual = strtoupper(trim((string) ($edit['linkId'] ?? '')));
        if ($manual === '') {
            return [$entry['ecsId'] ?? null, null];
        }
        if (! Project::whereKey($manual)->exists()) {
            return [null, 'つなぐ先のECSの案件ID「'.$manual.'」が見つかりません（打ち間違いがないか確かめてください）'];
        }

        return [$manual, null];
    }

    /** アサイン表で案件IDが書いてある行（東京など＝100・大阪＝135）。読み取りの最初に決める。 */
    private int $idRow = SheetSyncController::ID_ROW;

    /** シートの案件IDの行（ECSが書き戻した案件ID・ふつう100行目）から、そのブロックのIDを読む。無ければ null。 */
    private function ecsIdAt(array $rows, ?int $col): ?string
    {
        if ($col === null) {
            return null;
        }
        $v = trim((string) ($rows[$this->idRow - 1][$col] ?? ''));

        return preg_match('/^P-\d{4}-\d+$/', $v) === 1 ? $v : null;
    }

    /** 画面に出す結果のメッセージ。 */
    private function buildMessage(bool $isMonthly, int $created, int $updated, int $assignCount,
        int $skipped, array $errors, array $unmapped, string $mode = self::MODE_PAST, int $shared = 0,
        array $cancelled = [], array $estimated = [], int $linked = 0, array $unlinked = [],
        array $otherOffices = [], string $office = '', array $ecsMasterSkipped = []): string
    {
        $future = $mode === self::MODE_FUTURE;
        $msg = $isMonthly
            ? '月ごとのアサイン表として読みました。'
            : 'list形式（1案件＝1行）として読みました。';
        $msg .= ($future ? 'これからの案件' : '過去案件')."を{$created}件 新しく登録しました";
        if ($updated > 0) {
            $msg .= "（同じ案件だった{$updated}件は上書きしました）";
        }
        $msg .= '。アサインは'.$assignCount.'件を「'.($future ? '仮' : '確定').'」で入れました。';
        if ($future) {
            $msg .= ' この案件はまだ未公開です＝スタッフには見えていません。'
                .'公開ボードで人数を整えてから「公開する」を押してください。';
        }

        if ($shared > 0) {
            $msg .= " 巻き取り・ヘルプの印が付いていた{$shared}件に、拠点間の関わりを記録しました。";
        }

        if ($skipped > 0) {
            $msg .= " 「取り込まない」に印を付けた{$skipped}件は入れていません。";
        }

        // リハ・予備日・前日設営の紐づけ（2026-09-15）。
        // ⚠ できたものも、できなかったものも必ず出す（黙って紐づけない・黙って放置しない）。
        if ($linked > 0) {
            $msg .= " リハ・予備日・前日設営の{$linked}件を、紐づく本番につなぎました。";
        }
        if ($unlinked) {
            $msg .= ' ⚠ 次の'.count($unlinked).'件は、紐づく本番を決められなかったので**つないでいません**'
                .'（本番が見つからないか、同じような本番が複数あります）。'
                .'案件の編集画面で「紐づく本番案件」を選んでください：'
                .implode(' / ', array_slice($unlinked, 0, 10))
                .(count($unlinked) > 10 ? ' ほか'.(count($unlinked) - 10).'件' : '').'。';
        }

        // ⚠ キャンセルは黙って捨てない。何件・どれを飛ばしたかを必ず出す
        //   （「取り込んだはずの案件が無い」と探すことになるため）。
        if ($cancelled) {
            $msg .= ' キャンセルの印が付いていた'.count($cancelled).'件は取り込みませんでした：'
                .implode(' / ', $cancelled)
                .'（実施していないため。入れたい場合は、シートのキャンセルの印を外してください）';
        }

        // ⚠ 他の拠点の案件も黙って捨てない（2026-11-16 小沼さん決定）。
        if ($otherOffices) {
            $msg .= ' 他の拠点の案件'.count($otherOffices).'件は取り込みませんでした：'
                .implode(' / ', $otherOffices)
                .'（'.($office !== '' ? $office.'の' : '').'表に載っている、ヘルプ・巻き取りで関わった案件です。'
                .'その拠点で登録するため。どの拠点か決められない案件は、'.($office !== '' ? $office : 'この拠点').'の案件なら下見でチェックを入れてから取り込んでください）';
        }

        // ⚠ ECSが正の日の案件も黙って捨てない（2026-12-16 小沼さん決定・EcsMaster）。
        if ($ecsMasterSkipped) {
            $msg .= ' '.EcsMaster::label($office).'の案件'.count($ecsMasterSkipped).'件は取り込みませんでした：'
                .implode(' / ', array_slice($ecsMasterSkipped, 0, 10))
                .(count($ecsMasterSkipped) > 10 ? ' ほか'.(count($ecsMasterSkipped) - 10).'件' : '')
                .'（'.$office.'は'.EcsMaster::label($office).'はECSが正です。中身はECSの画面で直してください。'
                .'表にだけある案件は、マイページから案件を登録してもらってください）';
        }

        // ⚠ 仮で入れた人数は黙って入れない。どの案件に何名を、どう出したかを必ず出す
        //   （2026-09-09 baba決定。あとから本当の数に直せるように「仮」と分かるようにしている）。
        if ($estimated) {
            $msg .= ' 運営人数が空だった'.count($estimated).'件は「仮」で入れました（案件一覧に「仮」と出ます。決まったら直してください）：'
                .implode(' / ', $estimated);
        }

        if ($errors) {
            $msg .= ' エラー'.count($errors).'件は取り込みませんでした：'.implode(' / ', $errors);
        }
        if ($unmapped) {
            $msg .= ' ※ 取り込まなかった項目：'.implode('・', $unmapped)
                .'（ECSに対応する項目がありません。必要なら教えてください）';
        }

        return $msg;
    }
}
