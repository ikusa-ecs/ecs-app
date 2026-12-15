<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\FinanceReminderLog;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectFinance;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * 収支の未入力リマインド（2026-08-06 baba確定）。
 *
 * ねらい：収支は「イベント終了後3営業日以内」に入れるルールなので、
 *   締切を迎えたのに未入力の案件を拾い、D（ディレクター）へチャットワークで
 *   期限つきタスクを付ける。営業担当にはメッセージで一緒に知らせる。
 *   一度送った案件には二度送らない（finance_reminder_logs で重複防止）。
 *
 * 作りは「人数確定リマインド」（CountDeadlineReminderService）と同じ形にそろえている。
 *   ・氏名→チャットワークID は送信先ルームのメンバー一覧APIで自動照合
 *   ・dry（件数確認）／test（テスト部屋）／live（本番部屋）の3モード
 */
class FinanceReminderService
{
    /** 締切から何日ぶんまで遡って拾うか（古すぎる案件を今さら催促しないための上限）。 */
    public const LOOKBACK_DAYS = 60;

    /** 写真の印の知らせの重複防止キーの頭（finance_reminder_logs.dedup_key＝「photo:根っこの案件ID」）。 */
    public const PHOTO_KEY_PREFIX = 'photo:';

    /** 写真の印のお願い（タスクと本文に入れる1行）。 */
    public const PHOTO_LINE = '📷 写真フォルダに掲載の印（O＝掲載OK／N＝NG／F＝顔NG）を付けてください';

    public function __construct(private ?ChatworkClient $chatwork = null)
    {
        $this->chatwork = $chatwork ?? new ChatworkClient();
    }

    /**
     * 対象案件を集める＝「開催済み」かつ「収支が未入力」かつ「締切を過ぎている」案件。
     * 締切当日はまだ催促しない（その日いっぱいは猶予）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function collectCases(): array
    {
        $today = Carbon::today();
        $oldest = $today->copy()->subDays(self::LOOKBACK_DAYS);

        $contentNames = Content::pluck('content_name', 'id');
        // ⚠ スタッフのDもいる（ARENA場所貸しなど・2026-12-09 小沼さん）＝名簿の全員から引く。
        $employeeNames = Person::query()->pluck('name', 'id');
        // ECSにDが居なければ、アサイン表に書いてある名前（名簿に無いAJさんなど）。正本＝SheetDirectorNames。
        $sheetDirectors = SheetDirectorNames::byProject(3);

        // 案件ごとのD（キャンセル除く）。
        $directorByProject = Assignment::where('role', 'D')
            ->where('status', '!=', 'キャンセル')
            ->whereDate('date', '>=', RecentWindow::from()->format('Y-m-d'))   // 3か月より前は使わない（2026-10-09）
            ->get(['project_id', 'staff_id'])
            ->groupBy('project_id')
            ->map(fn ($rows) => $employeeNames[$rows->first()->staff_id] ?? null);

        // 収支の入力状況（案件ID→行）。
        $finances = ProjectFinance::all()->keyBy('project_id');

        $sentKeys = FinanceReminderLog::pluck('dedup_key')->flip();

        $cases = [];
        $photoSeen = [];   // この回ですでに写真を知らせることにした根っこの案件
        // ⚠ 3か月より前は読まない（さかのぼるのは LOOKBACK_DAYS＝60日だけ・過去の取込で何千件にもなるため）。
        foreach (RecentWindow::apply(Project::query())->orderBy('start_date')->get() as $p) {
            // 下書きは対象外。キャンセルも催促しない（収支が発生しないため）。
            if (in_array($p->status, ['下書き', 'キャンセル'], true)) {
                continue;
            }
            if (! $p->start_date) {
                continue;
            }

            $ev = Carbon::parse($p->start_date)->startOfDay();
            if ($ev->gte($today)) {
                continue;   // まだ開催前＝収支はまだ入れられない
            }
            if ($ev->lt($oldest)) {
                continue;   // 古すぎる案件は今さら催促しない
            }

            $deadline = FinanceAccess::deadline($p);
            if (! $deadline || $today->lte($deadline)) {
                continue;   // 締切当日まではまだ猶予
            }

            // すでに入力済み（SFから仮に入れた売上だけでは入力済みにしない）
            $filled = FinanceItems::isFilledFinance($finances->get($p->id));
            $financeSent = $sentKeys->has($p->id);

            // 写真フォルダの掲載の印（2026-12-15 小沼さん）。連日イベントはフォルダが1つ＝根っこの案件で1回だけ。
            // 収支の知らせをもう送った案件・写真をもう知らせた案件は、ドライブを見に行かない（二度送らない）。
            $needPhoto = false;
            $photoKey = null;
            if ($filled || ! $financeSent) {
                $holderId = (string) ProjectSeries::rootId($p);
                $photoKey = self::PHOTO_KEY_PREFIX.$holderId;
                if (! $sentKeys->has($photoKey) && ! isset($photoSeen[$holderId])) {
                    $needPhoto = ProjectDriveFolder::photoMarkState($p) === 'missing';
                }
                if ($needPhoto) {
                    $photoSeen[$holderId] = true;
                }
            }
            if ($filled && ! $needPhoto) {
                continue;   // 収支も写真の印もそろっている
            }

            // 知らせに出すコンテンツ名。複数選んであれば「A・B」と全部つなぐ（正本＝ProjectContentName）。
            // 分からないときは今までどおり案件名で代用する。
            $content = ProjectContentName::of($p, $contentNames);

            $sales = is_array($p->sales_owners) ? (string) ($p->sales_owners[0] ?? '') : '';
            $wd = ['日', '月', '火', '水', '木', '金', '土'][$ev->dayOfWeek];

            $cases[] = [
                // 案件1件につき1回（重複防止キー）。写真だけの知らせは「photo:根っこの案件ID」。
                'key' => $filled ? $photoKey : $p->id,
                'kind' => $filled ? 'photo' : 'finance',   // photo＝収支は入っていて写真の印だけ無い
                'needPhoto' => $needPhoto,
                'photoKey' => $needPhoto ? $photoKey : null,
                'id' => $p->id,
                'dateStr' => $ev->format('n/j') . '(' . $wd . ')',
                'eventDate' => $ev->format('Y-m-d'),
                'deadline' => $deadline->format('Y-m-d'),
                'deadlineStr' => $deadline->format('n/j'),
                'daysLate' => (int) $deadline->diffInDays($today),   // 締切から何日過ぎたか
                'content' => $content,
                'client' => (string) ($p->client ?? ''),
                'office' => EventCalendarTitle::office($p),   // 拠点ごとに1通ずつ送る（空は東京）
                'sales' => trim($sales),
                'director' => trim((string) ($directorByProject->get($p->id) ?: ($sheetDirectors[$p->id] ?? ''))),
                'alreadySent' => $filled ? false : $financeSent,   // 写真だけの案件は、送ったものはここに来ない
            ];
        }

        return $cases;
    }

    /**
     * リマインドを実行する。
     * $mode = 'dry'（件数だけ）/ 'test'（テスト部屋へ）/ 'live'（本番部屋へ）。
     *
     * @return array<string, mixed>
     */
    public function run(string $mode): array
    {
        $dryRun = ($mode === 'dry');
        $isTest = ($mode === 'test');
        $modeLabel = $dryRun ? '件数確認' : ($isTest ? 'テスト送信' : '本番送信');

        $token = config('services.chatwork.token');
        // 送り先の部屋は知らせごとに変えられる（2026-09-15 baba要望）。正本＝App\Support\ChatworkRooms。
        $room = ChatworkRooms::for($isTest ? ChatworkRooms::TEST : ChatworkRooms::FINANCE);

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

        // タスク期限＝実行日の翌営業日 18:00（もう締切を過ぎているので短く区切る）。
        $limitDate = WorkDays::add(Carbon::now(), 1);   // 土日祝を飛ばす（2026-12-09）
        $limitLabel = $limitDate->format('n/j');
        $limitSec = $limitDate->copy()->setTime(18, 0, 0)->timestamp;

        $sent = 0;
        $sendErr = null;
        $taskCount = 0;
        $taskErr = 0;
        $unknownNames = [];

        // 拠点ごとに1通ずつ（2026-12-09 小沼さん「全国で始まったら全国分が飛ぶ」）。
        // ⚠ 送れた拠点の案件だけ「送信済み」にする。
        $byOffice = [];
        foreach ($cases as $c) {
            $byOffice[$c['office']][] = $c;
        }

        foreach ($byOffice as $office => $officeCases) {
            $taskTargets = [];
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
                $taskBodies = [];
                if ($g['lines'] !== []) {
                    $taskBodies[] = '【収支の入力をお願いします（期限 ' . $limitLabel . '）】' . "\n"
                        . 'イベント終了後3営業日以内が収支入力の締切です。下記の案件が未入力です。' . "\n"
                        . 'ECSの「収支入力」から、売上と経費を入れてください。' . "\n"
                        . ($g['photo'] ? self::PHOTO_LINE . '（📷 の付いた案件）' . "\n" : '')
                        . implode("\n", $g['lines']);
                }
                if ($g['photoLines'] !== []) {
                    // 収支はもう入っていて、写真の印だけ無い案件（2026-12-15 小沼さん・印を付けるのはD）
                    $taskBodies[] = '【写真フォルダに掲載の印をお願いします（期限 ' . $limitLabel . '）】' . "\n"
                        . self::PHOTO_LINE . '。' . "\n"
                        . '案件のドライブのフォルダの中の「写真」フォルダの名前の後ろに付けます（例：写真_O）。' . "\n"
                        . implode("\n", $g['photoLines']);
                }
                foreach ($taskBodies as $taskBody) {
                    try {
                        $this->chatwork->postTask($room, $taskBody, (string) $cwid, $limitSec);
                        $taskCount++;
                    } catch (Throwable $e) {
                        $taskErr++;
                    }
                }
            }

            // メッセージが送れたときだけ「送信済み」を記録（本番だけ＝テストは練習なので数えない）。
            if ($ok && ! $isTest) {
                $now = Carbon::now();
                foreach ($officeCases as $c) {
                    // 収支の知らせに写真の1行も入れたときは、写真のキーも残す（あとで写真だけ二度送らないため）
                    foreach (array_unique(array_filter([$c['key'], $c['photoKey'] ?? null])) as $key) {
                        FinanceReminderLog::firstOrCreate(
                            ['dedup_key' => $key],
                            [
                                'project_id' => $c['id'],
                                'event_date' => $c['eventDate'],
                                'deadline' => $c['deadline'],
                                'room_id' => $room,
                                'sent_at' => $now,
                            ]
                        );
                    }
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
     * 送信本文を組み立てる（未入力の案件を1通にまとめる）。
     * 副作用：$unknownNames（CWID未取得の氏名）と $taskTargets（Dごとのタスク行）を埋める。
     */
    private function buildBody(array $cases, array $nameToCwid, bool $isTest, array &$unknownNames, array &$taskTargets, string $office = ''): string
    {
        if (count($cases) === 0) {
            return $isTest ? "🧪 これはテスト送信です\n" : '';
        }

        // 見た目の正本＝App\Support\ReminderMessage（2026-12-09 小沼さん「見にくい」）。
        // 収支を入れるのは D なので **D ごと**にまとめる（メンションは見出しに1回だけ）。
        // D が決まっていない・チャットワークIDが無い（スタッフさん・AJさん）ときは営業さんにまとめ、タスクも営業さんへ。
        $groups = [];
        foreach ($cases as $x) {
            $dId = $x['director'] !== '' ? ($nameToCwid[$this->normName($x['director'])] ?? '') : '';
            $sId = $x['sales'] !== '' ? ($nameToCwid[$this->normName($x['sales'])] ?? '') : '';

            $label = $dId
                ? '👤 D '.ReminderMessage::who($x['director'], $dId)
                : '👤 営業 '.ReminderMessage::who($x['sales'], $sId, '未記入');
            $isPhotoOnly = ($x['kind'] ?? 'finance') === 'photo';
            $line = '・'.$x['dateStr'].'開催　'.ReminderMessage::caseName($x['content'], $x['client'])."\n"
                .($isPhotoOnly
                    ? '　📷 写真の印がまだです（収支は入力ずみ）'
                    : '　⚠ 締切 '.$x['deadlineStr'].'（'.$x['daysLate'].'日すぎ）'.(! empty($x['needPhoto']) ? '　📷 写真の印も' : ''));
            $line .= $dId
                ? '　営業 '.($x['sales'] !== '' ? $x['sales'].'さん' : '未記入')
                : '　D '.($x['director'] !== '' ? $x['director'].'さん' : '未定');
            $groups[$label][] = $line;

            if (! $dId && $x['director'] !== '') {
                $unknownNames[$x['director']] = true;
            }
            if (! $sId && $x['sales'] !== '') {
                $unknownNames[$x['sales']] = true;
            }

            $to = $dId ?: $sId;
            if ($to) {
                if (! isset($taskTargets[$to])) {
                    $taskTargets[$to] = ['name' => $dId ? $x['director'] : $x['sales'], 'lines' => [], 'photoLines' => [], 'photo' => false];
                }
                $taskLine = '・' . $x['dateStr'] . ' ' . $x['content']
                    . ($x['client'] !== '' ? '／' . \App\Support\ClientName::withSama($x['client']) : '');
                if ($isPhotoOnly) {
                    $taskTargets[$to]['photoLines'][] = $taskLine;
                } else {
                    $taskTargets[$to]['lines'][] = $taskLine . (! empty($x['needPhoto']) ? '　📷' : '');
                    $taskTargets[$to]['photo'] = $taskTargets[$to]['photo'] || ! empty($x['needPhoto']);
                }
            }
        }
        $photoOnly = count(array_filter($cases, fn ($x) => ($x['kind'] ?? 'finance') === 'photo'));
        $anyPhoto = count(array_filter($cases, fn ($x) => ! empty($x['needPhoto']))) > 0;
        $title = $photoOnly === count($cases)
            ? '📷 写真フォルダの印のお願い（'.count($cases).'件）'
            : '💰 収支の入力のお願い（'.count($cases).'件）';

        // 共通設定で選んだ「この知らせで毎回メンションする人」（2026-09-17 baba要望）は枠の上に。
        return ReminderMessage::build(
            $isTest,
            ChatworkMentions::head(ChatworkRooms::FINANCE),
            ReminderMessage::officeTag($office).$title,
            array_merge(
                $photoOnly === count($cases) ? [] : [
                    '下の案件の収支がまだ入っていません（締切＝イベント終了後3営業日）。',
                    'ECSの「収支入力」から、売上と経費の入力をお願いします🙏',
                    url('/mypage-finance'),
                ],
                $anyPhoto ? [self::PHOTO_LINE.'（📷 の付いた案件・ドライブの案件フォルダの中の「写真」フォルダの名前の後ろに。例：写真_O）'] : [],
            ),
            $groups,
            ['📌 Dさん（Dが決まっていない案件は営業さん）に'.($photoOnly === count($cases) ? '「写真の印」' : ($photoOnly > 0 ? '「収支の入力」「写真の印」' : '「収支の入力」')).'のタスク（期限つき）もお付けします。よろしくお願いします😊'],
        );
    }

    /** 氏名を照合用に正規化（全角/半角スペース・空白を除去）。 */
    private function normName(string $s): string
    {
        // 正規化のしかたの正本は App\Support\ChatworkIds（名簿側と同じ揃え方にするため）。
        return ChatworkIds::normName($s);
    }
}
