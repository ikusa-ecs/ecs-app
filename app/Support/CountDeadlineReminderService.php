<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\CountDeadlineReminderLog;
use App\Models\Person;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * 人数確定リマインド（アサイン人数締切リマインドのECS版）。
 *
 * ねらい：イベント開催の「14日前（2週間前）を迎えた案件」を拾い、
 *   参加人数の確定締め切りを、営業＋D（ディレクター）へチャットワークで知らせる。
 *   Dだけには期限つきタスクも付ける。一度送った案件は二度送らない（重複防止）。
 *
 * GAS版（アサイン表→チャットワーク）との違い：
 *   ・データ源＝スプレッドシートの「引継ぎ先」タブ ではなく ECSの projects テーブル。
 *   ・営業＝projects.sales_owners[0]（氏名）／D＝assignments(role='D') の社員（people）。
 *   ・CWID（チャットワークID）は送信先ルームのメンバー一覧APIから氏名で自動照合する。
 */
class CountDeadlineReminderService
{
    /** イベント何日前から送るか（2週間前＝14）。 */
    public const DAYS_BEFORE = 14;

    /** D（ディレクター）のタスク期限＝実行日から何営業日後か。 */
    public const TASK_BIZ_DAYS = 3;

    public function __construct(private ?ChatworkClient $chatwork = null)
    {
        $this->chatwork = $chatwork ?? new ChatworkClient();
    }

    /**
     * 対象案件を集める（14日前以内・未開催・本番日）。
     * 各案件に「送信済みか（alreadySent）」も付けて返す。表示にも送信にも使う。
     *
     * @return array<int, array<string, mixed>>
     */
    public function collectCases(): array
    {
        $today = Carbon::today();
        $limitDay = $today->copy()->addDays(self::DAYS_BEFORE);

        // コンテンツID → 名前
        $contentNames = Content::pluck('content_name', 'id');

        // 案件ごとの D の名前。assignments(role='D'・キャンセル除く)→people。
        // ⚠ 社員だけでなくスタッフのDもいる（ARENA場所貸しなど・2026-12-09 小沼さん）＝名簿の全員から引く。
        $employeeNames = Person::query()->pluck('name', 'id');
        // ECSにDが居なければ、アサイン表に書いてある名前（名簿に無いAJさんなど）。正本＝SheetDirectorNames。
        $sheetDirectors = SheetDirectorNames::byProject(1);
        $directorByProject = Assignment::where('role', 'D')
            ->where('status', '!=', 'キャンセル')
            ->whereDate('date', '>=', RecentWindow::from()->format('Y-m-d'))   // 3か月より前は使わない（2026-10-09）
            ->get(['project_id', 'staff_id'])
            ->groupBy('project_id')
            ->map(fn ($rows) => $employeeNames[$rows->first()->staff_id] ?? null);

        // 送信済みキー（重複防止）
        $sentKeys = CountDeadlineReminderLog::pluck('dedup_key')->flip();

        $cases = [];
        // ⚠ 3か月より前は読まない（対象は2週間先の案件だけ・過去の取込で何千件にもなるため）。
        $projects = RecentWindow::apply(Project::query())->orderBy('start_date')->get();
        foreach ($projects as $p) {
            // アーカイブ・下書きは対象外
            if (in_array($p->status, ['完了', '下書き'], true)) {
                continue;
            }
            // アサイン不要（IKUSAは運営に入らない・2026-10-09）＝人数を確定する話が無い。
            if ($p->no_assign) {
                continue;
            }
            // 予備日・リハは対象外（人数確定は本番日の話）。空欄＝本番扱い。
            $dateType = (string) ($p->date_type ?? '');
            if ($dateType !== '' && $dateType !== '本番') {
                continue;
            }

            $start = $p->start_date;
            if (! $start) {
                continue;   // 開催日が無い行は無視
            }
            $ev = Carbon::parse($start)->startOfDay();
            if ($ev->lt($today) || $ev->gt($limitDay)) {
                continue;   // 開催済み or まだ14日より先＝対象外
            }

            // 知らせに出すコンテンツ名。複数選んであれば「A・B」と全部つなぐ（正本＝ProjectContentName）。
            // ⚠ 分からないときは空のまま（この下で「コンテンツも企業名も空の行」を飛ばしている）。
            $content = ProjectContentName::of($p, $contentNames, '');
            $client = (string) ($p->client ?? '');
            if ($content === '' && $client === '') {
                continue;   // 空行スキップ
            }

            $sales = is_array($p->sales_owners) ? (string) ($p->sales_owners[0] ?? '') : '';
            $director = (string) ($directorByProject->get($p->id) ?? '');
            if (trim($director) === '') {
                $director = (string) ($sheetDirectors[$p->id] ?? '');
            }

            $wd = ['日', '月', '火', '水', '木', '金', '土'][$ev->dayOfWeek];
            $key = $ev->format('Y/m/d') . '|' . $content . '|' . $client;

            $cases[] = [
                'key' => $key,
                'id' => $p->id,
                'dateStr' => $ev->format('n/j') . '(' . $wd . ')',
                'eventDate' => $ev->format('Y-m-d'),
                'daysLeft' => (int) $today->diffInDays($ev),   // 開催日までの残り日数（0=本日）
                'content' => $content,
                'client' => $client,
                'sales' => trim($sales),
                'director' => trim($director),
                // 拠点ごとに1通ずつ送る（2026-12-09 小沼さん）。登録拠点・空は東京。
                'office' => EventCalendarTitle::office($p),
                'alreadySent' => $sentKeys->has($key),
            ];
        }

        return $cases;
    }

    /**
     * リマインドを実行する。
     * $mode = 'dry'（件数だけ・送信しない）/ 'test'（テスト部屋へ）/ 'live'（本番部屋へ）。
     *
     * @return array<string, mixed> 実行サマリ（画面表示用）
     */
    public function run(string $mode): array
    {
        $dryRun = ($mode === 'dry');
        $isTest = ($mode === 'test');
        $modeLabel = $dryRun ? '件数確認' : ($isTest ? 'テスト送信' : '本番送信');

        $token = config('services.chatwork.token');
        // 送り先の部屋は知らせごとに変えられる（2026-09-15 baba要望）。正本＝App\Support\ChatworkRooms。
        // ⚠ ここに部屋番号を書かない。決めていなければ共通の部屋に落ちる。
        $room = ChatworkRooms::for($isTest ? ChatworkRooms::TEST : ChatworkRooms::COUNT_DEADLINE);

        if (! $dryRun && (empty($token) || empty($room))) {
            return [
                'ok' => false,
                'mode' => $mode,
                'modeLabel' => $modeLabel,
                'title' => '⚠️ 未設定',
                'text' => 'APIトークンまたは送り先の部屋が未設定です。'
                    .'トークンは .env の CHATWORK_TOKEN（エンジニア依頼）、'
                    .'部屋は 共通設定 →「チャットワークの送り先」で設定できます。',
                'cases' => [],
                'unknownNames' => [],
            ];
        }

        // 全対象のうち「まだ送っていない」ものだけを送る（表示は全件だが送信は未送信のみ）
        $allCases = $this->collectCases();
        $cases = array_values(array_filter($allCases, fn ($c) => ! $c['alreadySent']));
        $skipSent = count($allCases) - count($cases);

        // 名前→CWID 辞書（ルームメンバーAPIで自動照合）
        // 宛先のCWIDは「名簿の登録（people.chatwork_id）」が正。
        // 登録が無い人だけ、今までどおりルームメンバーの表示名で照合して穴埋めする。
        // 名前の突き合わせは表記ゆれで外れることがあるため、名簿の登録を優先する。
        $registered = ChatworkIds::fromPeople();
        $fromRoom = [];
        $memberError = null;
        if (! empty($token) && ! empty($room)) {
            try {
                foreach ($this->chatwork->roomMembers($room) as $m) {
                    if (isset($m['name'], $m['account_id'])) {
                        $fromRoom[$this->normName($m['name'])] = (string) $m['account_id'];
                    }
                }
            } catch (Throwable $e) {
                $memberError = 'ルームメンバー一覧の取得に失敗：' . $e->getMessage();
            }
        }
        $nameToCwid = ChatworkIds::merge($registered, $fromRoom);

        // タスク期限＝3営業日後 18:00
        $limitDate = $this->addBusinessDays(Carbon::now(), self::TASK_BIZ_DAYS);
        $limitLabel = $limitDate->format('n/j');
        $limitSec = $limitDate->copy()->setTime(18, 0, 0)->timestamp;

        $sent = 0;
        $sendErr = null;
        $taskCount = 0;
        $taskErr = 0;
        $unknownNames = [];

        // 拠点ごとに1通ずつ（2026-12-09 小沼さん「全国で始まったら全国分が飛ぶ」）。
        // ⚠ 送れた拠点の案件だけ「送信済み」にする（1拠点が失敗しても、ほかの拠点は二度送らない）。
        $byOffice = [];
        foreach ($cases as $c) {
            $byOffice[$c['office']][] = $c;
        }

        foreach ($byOffice as $office => $officeCases) {
            $taskTargets = [];   // cwid => ['name'=>..., 'lines'=>[...]]
            $body = $this->buildBody($officeCases, $nameToCwid, $isTest, $unknownNames, $taskTargets, (string) $office);
            if ($dryRun) {
                continue;
            }

            $ok = false;
            try {
                $this->chatwork->postMessage($room, $body);
                $sent++;
                $ok = true;
            } catch (Throwable $e) {
                $sendErr = $e->getMessage();
            }

            foreach ($taskTargets as $cwid => $g) {
                $taskBody = '【参加人数の確定締め切り（開催2週間前／期限 ' . $limitLabel . '）】' . "\n"
                    . 'クライアントからの参加人数の回答状況をご確認ください。未回答ならご督促をお願いします。' . "\n"
                    . implode("\n", $g['lines']);
                try {
                    $this->chatwork->postTask($room, $taskBody, (string) $cwid, $limitSec);
                    $taskCount++;
                } catch (Throwable $e) {
                    $taskErr++;
                }
            }

            // メッセージが送れたときだけ「送信済み」を記録（重複防止）。
            // ※ テスト送信は別部屋への練習なので、本番の重複防止には数えない（本番だけ記録）。
            if ($ok && ! $isTest) {
                $now = Carbon::now();
                foreach ($officeCases as $c) {
                    CountDeadlineReminderLog::firstOrCreate(
                        ['dedup_key' => $c['key']],
                        [
                            'project_id' => $c['id'],
                            'event_date' => $c['eventDate'],
                            'room_id' => $room,
                            'sent_at' => $now,
                        ]
                    );
                }
            }
        }

        return [
            'ok' => $sendErr === null,
            'mode' => $mode,
            'modeLabel' => $modeLabel,
            'title' => '✅ ' . $modeLabel . '完了',
            'room' => $room,
            'isTest' => $isTest,
            'hit' => count($cases),
            'skipSent' => $skipSent,
            'sent' => $sent,
            'sendErr' => $sendErr,
            'taskCount' => $taskCount,
            'taskErr' => $taskErr,
            'limitLabel' => $limitLabel,
            'memberError' => $memberError,
            'unknownNames' => array_keys($unknownNames),
            'cases' => $cases,
        ];
    }

    /**
     * 送信本文を組み立てる（案件を1通にまとめる）。
     * 副作用：$unknownNames（CWID未取得の氏名）と $taskTargets（Dごとのタスク行）を埋める。
     */
    private function buildBody(array $cases, array $nameToCwid, bool $isTest, array &$unknownNames, array &$taskTargets, string $office = ''): string
    {
        if (count($cases) === 0) {
            return $isTest ? "🧪 これはテスト送信です\n" : '';
        }

        // 見た目の正本＝App\Support\ReminderMessage（2026-12-09 小沼さん「見にくい」）。
        // ⚠ 毎朝届くのはほぼ同じ日付（ちょうど2週間後）なので、日付ではなく**営業さんごと**にまとめる
        //   （小沼さん「営業さんごとに分けるとか」）。営業さんへのメンションは見出しに1回だけ。
        $groups = [];
        foreach ($cases as $x) {
            $sId = $x['sales'] !== '' ? ($nameToCwid[$this->normName($x['sales'])] ?? '') : '';
            $dId = $x['director'] !== '' ? ($nameToCwid[$this->normName($x['director'])] ?? '') : '';

            $label = '👤 営業 '.ReminderMessage::who($x['sales'], $sId, '未記入');
            $groups[$label][] = '・'.$x['dateStr'].'（あと'.$x['daysLeft'].'日）　'
                .ReminderMessage::caseName($x['content'], $x['client'])."\n"
                .'　D '.ReminderMessage::who($x['director'], $sId === $dId ? '' : $dId);

            if (! $sId && $x['sales'] !== '') {
                $unknownNames[$x['sales']] = true;
            }
            if (! $dId && $x['director'] !== '') {
                $unknownNames[$x['director']] = true;
            }

            // タスクは D に。D が決まっていない・チャットワークIDが無い（スタッフさん・AJさん）ときは営業さんに
            // （2026-12-09 小沼さん）。
            $to = $dId ?: $sId;
            if ($to) {
                if (! isset($taskTargets[$to])) {
                    $taskTargets[$to] = ['name' => $dId ? $x['director'] : $x['sales'], 'lines' => []];
                }
                $taskTargets[$to]['lines'][] = '・' . $x['dateStr'] . ' ' . $x['content']
                    . ($x['client'] !== '' ? '／' . $x['client'] : '');
            }
        }

        // 共通設定で選んだ「この知らせで毎回メンションする人」（2026-09-17 baba要望）は枠の上に。
        return ReminderMessage::build(
            $isTest,
            ChatworkMentions::head(ChatworkRooms::COUNT_DEADLINE),
            ReminderMessage::officeTag($office).'📣 参加人数の確定のお願い（開催2週間前・'.count($cases).'件）',
            [
                'クライアントに【参加人数】の回答状況をご確認ください。',
                'まだ回答がなければ、ご督促をお願いします🙏',
            ],
            $groups,
            ['📌 Dさん（Dが決まっていない案件は営業さん）に「参加人数の確定」のタスク（期限つき）もお付けします。よろしくお願いします😊'],
        );
    }

    /** 氏名を照合用に正規化（全角/半角スペース・空白を除去）。 */
    private function normName(string $s): string
    {
        // 正規化のしかたの正本は App\Support\ChatworkIds（名簿側と同じ揃え方にするため）。
        return ChatworkIds::normName($s);
    }

    /** 営業日をn日加算（土日を飛ばす。祝日は未対応）。 */
    private function addBusinessDays(Carbon $from, int $n): Carbon
    {
        $d = $from->copy()->startOfDay();
        $added = 0;
        while ($added < $n) {
            $d->addDay();
            if (! $d->isWeekend()) {
                $added++;
            }
        }

        return $d;
    }
}
