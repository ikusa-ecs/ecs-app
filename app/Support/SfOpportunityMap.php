<?php

namespace App\Support;

use App\Models\Content;
use App\Models\Person;
use App\Models\SfProduct;

/**
 * Salesforce（SF）の商談（Opportunity）の中身 → ECSの案件の項目 の読み替えの正本（2026-11-16）。
 *
 * 【ここだけ直せばよい作り】
 *   SFの項目名（API参照名）はすべてこのクラスの定数 F_*** に集めてある。
 *   SF側で項目が作られたら・名前が変わったら、ここの定数と読み替えだけ直す（画面やテーブルは直さない）。
 *   受信箱（sf_inbox_items.payload）には SF から来たままのJSONが入っている。
 *
 * 【受け取る中身の形】SF の REST API（SOQL の結果1件）と同じ形を想定：
 *   {
 *     "Id": "006...", "Name": "…", "StageName": "Aヨミ", "Amount": 3000000,
 *     "Account": {"Name": "…"}, "Owner": {"Email": "…"},
 *     "kaisaibi__c": "2027-01-20", "kaisainissu__c": 1, "ninzu__c": 50,
 *     "tantokyoten__c": "東京オフィス", "uriagegata__c": "中型", "dairiten__r": {"Name": "…"},
 *     "Videochat__c": "zoom",
 *     "Event_Format__c": "リアル", "Staff_Required__c": 6, "Venue_Address__c": "…", …（未確定・下記）
 *     "OpportunityLineItems": {"totalSize": 1, "records": [
 *        {"Quantity": 1, "Product2Id": "01t…", "PricebookEntry": {"Product2": {"Id": "01t…", "Name": "…"}}}
 *     ]}
 *   }
 *
 * ⚠ 案件を作る中身（toProjectAttributes）と、受信箱の下見（preview）は必ず同じ読み替えを通す
 *   （下見と登録で中身が食い違わないように）。
 */
final class SfOpportunityMap
{
    // ── 確認ずみの項目（調査結果 A・B・E で実物を確認）──
    public const F_ID = 'Id';                          // 商談Id（18桁）
    public const F_NAME = 'Name';                      // 商談名
    public const F_STAGE = 'StageName';                // フェーズ（Aヨミ・受注 など）
    public const F_AMOUNT = 'Amount';                  // 金額（税込）※登録時に税抜きにして収支の売上へ「仮」で入れる（SfInboxRegister::prefillRevenue。2026-12-04）
    public const F_ACCOUNT = 'Account.Name';           // お客様名（null のことがある）
    public const F_OWNER_EMAIL = 'Owner.Email';        // 担当営業のメール
    public const F_DATE = 'kaisaibi__c';               // 開催日（YYYY-MM-DD・複数日は初日・空のことがある）
    public const F_DAYS = 'kaisainissu__c';            // 開催日数（数値）
    public const F_GUEST = 'ninzu__c';                 // 参加人数（数値・小数もありうる・複数日は合計）
    public const F_OFFICE = 'tantokyoten__c';          // 担当拠点（「東京オフィス」など）
    public const F_SCALE = 'uriagegata__c';            // 売上型＝案件規模（小型/中型/大型＝ECSと同じ文字）
    public const F_AGENCY = 'dairiten__r.Name';        // 代理店名（dairiten__c は参照なので名前は __r.Name で読む）
    public const F_ONLINE_TOOL = 'Videochat__c';       // オンラインツール（既存項目を流用・C-0a）

    // ── SFに新しく作った項目（2026-12-01 あつしさんが名前を確認ずみ。下の「未確定」の字は当時の名残）──
    //    時間の4つは時刻型ではなく文字（例 10:00）。ECS_Note__c はSFの画面では「アサイン備考」。
    public const F_FORMAT = 'Event_Format__c';         // 未確定：実施形態（リアル/リアルロング/オンライン/ARENA場所貸し/体験会）
    public const F_STAFF = 'Staff_Required__c';        // 未確定：運営人数
    // 会場は商談の kaijoanken__c（会場への参照）からたどって読む（2026-12-01 あつしさん回答）。
    // 会場が未入力・住所が空の商談もある＝そのときは null で届く。
    public const F_VENUE_NAME = 'kaijoanken__r.Name';          // 会場名
    public const F_VENUE = 'kaijoanken__r.kaijojusho__c';      // 会場の住所
    public const F_TEAMS = 'Team_Count__c';            // 未確定：チーム数
    public const F_MEET = 'Meet_Time__c';              // 未確定：集合時間（テキスト）
    public const F_LEAVE = 'Leave_Time__c';            // 未確定：解散時間（テキスト）
    public const F_EVENT_START = 'Event_Start_Time__c'; // 未確定：イベント開始（テキスト）
    public const F_EVENT_END = 'Event_End_Time__c';    // 未確定：イベント終了（テキスト）
    // 申込情報（お客様がWebフォームで送った申込書・moushikomijoho__c）。商談の apply_info__c からたどる（2026-12-04 あつしさん回答）。
    // 商談の時間・会場・人数はまだ入力ルールが無く空が多いので、商談が空のときだけここから埋める（商談に入っていれば商談が優先）。
    // ⚠ 連携ユーザーに申込情報の権限が無いと検索全体がエラーになる＝SfPull は失敗したら申込情報なしで読み直す。
    public const F_APPLY_START = 'apply_info__r.event_start_time__c';      // 開始時間
    public const F_APPLY_END = 'apply_info__r.event_finish_time__c';       // 終了時間
    public const F_APPLY_PLACE = 'apply_info__r.event_place_name__c';      // 実施場所名
    public const F_APPLY_ADDRESS = 'apply_info__r.event_place_address__c'; // 実施場所住所
    public const F_APPLY_GUEST = 'apply_info__r.participants_number__c';   // 参加人数

    /** 申込情報から読む項目（SfPull が検索文に足す）。 */
    public const APPLY_FIELDS = [self::F_APPLY_START, self::F_APPLY_END, self::F_APPLY_PLACE, self::F_APPLY_ADDRESS, self::F_APPLY_GUEST];

    public const F_LODGING = 'Lodging__c';             // 未確定：宿泊（無/前泊有/一部前泊有/後泊あり/前後泊あり＝ECSと同じ文字）
    public const F_INOUT = 'Indoor_Outdoor__c';        // 未確定：屋内・屋外
    public const F_NOTE = 'ECS_Note__c';               // 未確定：備考（ECSへ渡す）

    // ── 商品（明細）──
    public const F_LINES = 'OpportunityLineItems.records';
    // ⚠ 未確定：商品Idの読み方。調査で試したSOQL（E-1）は商品名しか取っていない。
    //   本番のSOQLには Product2Id（または PricebookEntry.Product2.Id）を足してもらう前提。
    public const F_LINE_PRODUCT_ID = 'Product2Id';
    public const F_LINE_PRODUCT_ID_ALT = 'PricebookEntry.Product2.Id';
    public const F_LINE_PRODUCT_NAME = 'PricebookEntry.Product2.Name';

    /**
     * ⚠ 未確定：フェーズ → ECSの確度（ヨミ）。ECSの選択肢は 確定/Aヨミ/Bヨミ/Cヨミ。
     *   SFのフェーズの全種類はまだ確かめていない。表に無いフェーズは空のまま（推測しない）。
     */
    private const STAGE_TO_YOMI = [
        '受注' => '確定',
        '終了' => '確定',
        'Aヨミ' => 'Aヨミ',
        'Bヨミ' => 'Bヨミ',
        'Cヨミ' => 'Cヨミ',
    ];

    /** オンラインツール：SFの値（小文字にして引く）→ ECSの値。null＝ツールなし。（C-0a） */
    private const ONLINE_TOOLS = [
        'zoom' => 'zoom',
        'teams' => 'Teams',
        'webex' => 'webex',
        'meet' => 'meet',
        'rebako' => 'rebako',
        'remo' => 'remo',
        '利用無し' => null,
    ];

    /** 複数日の商談で、まとめて作る日数の上限。これを超えたら初日だけ作る（日数の打ち間違いで案件が大量にできないように）。 */
    public const MAX_SERIES_DAYS = 14;

    private const LODGINGS = ['無', '前泊有', '一部前泊有', '後泊あり', '前後泊あり'];

    /** 「Account.Name」のような書き方で、入れ子の中身を取り出す。無ければ null。 */
    public static function get(array $payload, string $path): mixed
    {
        $cur = $payload;
        foreach (explode('.', $path) as $key) {
            if (! is_array($cur) || ! array_key_exists($key, $cur)) {
                return null;
            }
            $cur = $cur[$key];
        }

        return $cur;
    }

    private static function text(array $payload, string $path): ?string
    {
        $v = self::get($payload, $path);
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = preg_replace('/\A[\s\x{3000}]+|[\s\x{3000}]+\z/u', '', (string) $v) ?? '';

        return $s !== '' ? $s : null;
    }

    private static function int(array $payload, string $path): ?int
    {
        $v = self::get($payload, $path);
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return null;
        }

        return (int) round((float) $v);   // 数値型は小数が来うる＝整数にそろえる
    }

    /**
     * 申込情報の時刻を「13:00」の形にそろえる。SFの時刻型は「13:00:00.000Z」、文字なら「13:00」「13時」などが来うる。
     * 読めない形はそのまま返す（捨てずに人が見て直せるように）。
     */
    private static function clock(?string $s): ?string
    {
        if ($s === null) {
            return null;
        }
        $t = mb_convert_kana($s, 'n');
        if (preg_match('/\A(\d{1,2})(?::|時)(\d{2})?/u', $t, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) ($m[2] ?? 0));
        }

        return $s;
    }

    /**
     * 商品の明細 → 対応表で引いた結果。
     *
     * @return list<array{sf_id: ?string, name: string, handling: string, content_id: ?string, content_name: ?string}>
     *   handling＝content（つながった）／ignore（無視）／pending（未対応）／unknown（対応表に無い）
     */
    public static function products(array $payload): array
    {
        $lines = self::get($payload, self::F_LINES);
        if (! is_array($lines)) {
            return [];
        }

        $ids = [];
        foreach ($lines as $line) {
            $id = is_array($line) ? (self::text($line, self::F_LINE_PRODUCT_ID) ?? self::text($line, self::F_LINE_PRODUCT_ID_ALT)) : null;
            if ($id !== null) {
                $ids[] = $id;
            }
        }
        $byId = SfProduct::whereIn('sf_product_id', $ids)->get()->keyBy('sf_product_id');

        $out = [];
        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }
            $id = self::text($line, self::F_LINE_PRODUCT_ID) ?? self::text($line, self::F_LINE_PRODUCT_ID_ALT);
            $name = self::text($line, self::F_LINE_PRODUCT_NAME);

            $row = $id !== null ? $byId->get($id) : null;
            // ⚠ Idが来ていないとき（調査時のSOQLの形）だけ、括弧つきフルネームの完全一致で引く。
            //   フルネームは205件で重ならない（重なるのは括弧を外したとき＝D-3）。
            if ($row === null && $id === null && $name !== null) {
                $row = SfProduct::where('name', $name)->first();
            }

            $item = [
                'sf_id' => $id ?? $row?->sf_product_id,
                'name' => $name ?? $row?->name ?? ($id ?? '（名前のない商品）'),
                'handling' => 'unknown',
                'content_id' => null,
                'content_name' => null,
                'with_asoken' => false,
            ];
            if ($row) {
                $item['handling'] = $row->handling;
                if ($row->handling === SfProduct::CONTENT && $row->content_id) {
                    $content = Content::find($row->content_id);
                    if ($content) {
                        $item['content_id'] = $content->id;
                        $item['content_name'] = $content->content_name;
                        $item['with_asoken'] = (bool) $row->with_asoken;
                    } else {
                        // つないだコンテンツが台帳から消えていたら、未対応あつかいに戻して目立たせる
                        $item['handling'] = SfProduct::PENDING;
                    }
                } elseif ($row->handling === SfProduct::CONTENT) {
                    $item['handling'] = SfProduct::PENDING;
                }
            }
            $out[] = $item;
        }

        return $out;
    }

    /** 担当営業のメール → 名簿の名前（1人に決まるときだけ）。 */
    public static function salesOwnerName(?string $email): ?string
    {
        $email = trim((string) $email);
        if ($email === '') {
            return null;
        }
        $hits = Person::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->pluck('name');

        return $hits->count() === 1 ? $hits->first() : null;
    }

    /**
     * 受信箱・マイページの商談の並び順＝開催日が近い順（2026-12-04 小沼さん）。開催日が空・読めないものはいちばん下。
     * 同じ開催日どうしは、渡された順（＝受け取りが新しい順）のまま。
     *
     * @param  \Illuminate\Support\Collection<int, array{p: ?array}>  $rows
     */
    public static function sortByEventDate(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        return $rows->sortBy(fn ($r) => (string) ($r['p']['date'] ?? '') !== '' ? '0'.$r['p']['date'] : '1')->values();
    }

    /** 担当営業のメール → 名簿で1人に決まればその人の拠点（ECSの拠点名のときだけ）。決まらなければ null。 */
    public static function salesOwnerOffice(?string $email): ?string
    {
        $email = trim((string) $email);
        if ($email === '') {
            return null;
        }
        $hits = Person::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->pluck('office');
        $office = $hits->count() === 1 ? trim((string) $hits->first()) : '';

        return in_array($office, SfOffice::ECS_OFFICES, true) ? $office : null;
    }

    /**
     * 受信箱の下見（ECSに入れるとこうなる）。画面と登録の両方がこれを使う。
     *
     * @return array<string, mixed>
     */
    public static function preview(array $payload): array
    {
        $warnings = [];

        $date = self::text($payload, self::F_DATE);
        if ($date !== null && ! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
            $warnings[] = "開催日が読めません（{$date}）。";
            $date = null;
        }

        $officeRaw = self::text($payload, self::F_OFFICE);
        $office = SfOffice::toEcs($officeRaw);
        // SFの担当拠点が空・読めないときは、営業担当（メールで名簿の1人に決まる人）の拠点を使う（2026-12-04 小沼さん）。
        $officeFromSales = null;
        if ($office === null) {
            $officeFromSales = self::salesOwnerOffice(self::text($payload, self::F_OWNER_EMAIL));
            $office = $officeFromSales;
        }

        $days = self::int($payload, self::F_DAYS);
        // 登録すると何日ぶんの案件を作るか（2026-11-20 小沼さん：複数日の商談は連日イベントとしてまとめて作る）。
        // ⚠ 登録（SfInboxRegister）もこの数をそのまま使う＝下見の注意書きと、実際にできる案件の数が食い違わないように。
        $seriesDays = 1;
        if ($days !== null && $days >= 2) {
            if ($date === null) {
                // 初日が分からないと2日目からの日付も決められない（推測で日付を入れない）
                $warnings[] = "複数日です（{$days}日間）。開催日が空なので、登録すると1件だけ作ります。開催日を入れてから、案件登録の「連日イベント」で2日目からを足してください。";
            } elseif ($days > self::MAX_SERIES_DAYS) {
                // 日数の打ち間違い（例：30日）で案件が大量にできる事故を防ぐ
                $warnings[] = "複数日です（{$days}日間）。日数が多いので、安全のため登録すると初日の1件だけ作ります。2日目からは、登録後に案件登録の「連日イベント」で足してください。";
            } else {
                $seriesDays = $days;
                $warnings[] = "複数日です（{$days}日間）。登録すると{$days}日ぶんの案件を連日イベントとして作ります。日付が連続していない・参加人数が全日の合計の場合は、登録後に直してください。";
            }
        }

        $products = self::products($payload);
        $contents = array_values(array_filter($products, fn ($p) => $p['handling'] === SfProduct::CONTENT));
        // 「あそ研も一緒に付ける」の商品があれば、コンテンツ「あそ研」をもう1つ足す（2026-11-18 小沼さん決定）。
        // SFの「〇〇（あそ研）」＝ECSでは「〇〇」＋「あそ研」。すでに「あそ研」が入っていれば重ねない。
        // ⚠ 台帳に「あそ研」が無いときは黙って落とさず、注意に出す（足せなかったことが分かるように）。
        if (array_filter($contents, fn ($c) => ! empty($c['with_asoken']))) {
            $asoken = Content::where('content_name', SfProduct::ASOKEN)->first();
            if (! $asoken) {
                $warnings[] = '「あそ研も一緒に付ける」の商品ですが、コンテンツ台帳に「'.SfProduct::ASOKEN.'」がありません。登録後に手で足してください。';
            } elseif (! in_array($asoken->id, array_column($contents, 'content_id'), true)) {
                $contents[] = [
                    'sf_id' => null,
                    'name' => SfProduct::ASOKEN,
                    'handling' => SfProduct::CONTENT,
                    'content_id' => $asoken->id,
                    'content_name' => $asoken->content_name,
                    'with_asoken' => false,
                ];
            }
        }
        $unmatched = array_values(array_filter($products, fn ($p) => in_array($p['handling'], [SfProduct::PENDING, 'unknown'], true)));
        if ($products === []) {
            $warnings[] = '商品（コンテンツ）が付いていません。';
        }

        $format = self::text($payload, self::F_FORMAT);
        if ($format !== null && ! in_array($format, ProjectFormats::ALL, true)) {
            $warnings[] = "実施形態「{$format}」はECSの選択肢にありません（空で入れます）。";
            $format = null;
        }

        $toolRaw = self::text($payload, self::F_ONLINE_TOOL);
        $tool = null;
        if ($toolRaw !== null) {
            $key = mb_strtolower($toolRaw);
            if (array_key_exists($key, self::ONLINE_TOOLS)) {
                $tool = self::ONLINE_TOOLS[$key];
            } else {
                // remo・その他など＝ECSに選択肢が無い。黙って空にせず知らせる（C-0a）
                $warnings[] = "オンラインツール「{$toolRaw}」はECSの選択肢にありません（空で入れます）。";
            }
        }

        $lodging = self::text($payload, self::F_LODGING);
        if ($lodging !== null && ! in_array($lodging, self::LODGINGS, true)) {
            $warnings[] = "宿泊「{$lodging}」はECSの選択肢にありません（空で入れます）。";
            $lodging = null;
        }

        // 商談が空なら申込情報から埋める（2026-12-04 小沼さん・あつしさん）。どれを申込情報から入れたかは注意書きに出す。
        $fromApply = [];
        $guest = self::int($payload, self::F_GUEST);
        if ($guest === null && ($g = self::int($payload, self::F_APPLY_GUEST)) !== null) {
            $guest = $g;
            $fromApply[] = '参加人数';
        }
        $location = implode('　', array_filter([self::text($payload, self::F_VENUE_NAME), self::text($payload, self::F_VENUE)])) ?: null;
        if ($location === null
            && ($l = implode('　', array_filter([self::text($payload, self::F_APPLY_PLACE), self::text($payload, self::F_APPLY_ADDRESS)]))) !== '') {
            $location = $l;
            $fromApply[] = '会場';
        }
        $evStart = self::text($payload, self::F_EVENT_START);
        $evEnd = self::text($payload, self::F_EVENT_END);
        if ($evStart === null && ($t = self::clock(self::text($payload, self::F_APPLY_START))) !== null) {
            $evStart = $t;
            $fromApply[] = 'イベント開始';
        }
        if ($evEnd === null && ($t = self::clock(self::text($payload, self::F_APPLY_END))) !== null) {
            $evEnd = $t;
            $fromApply[] = 'イベント終了';
        }
        if ($fromApply) {
            $warnings[] = implode('・', $fromApply).'は、商談が空だったので申込情報から入れました。';
        }

        $inout = self::text($payload, self::F_INOUT);
        $stage = self::text($payload, self::F_STAGE);
        $ownerEmail = self::text($payload, self::F_OWNER_EMAIL);

        return [
            'sf_id' => self::text($payload, self::F_ID),
            'sf_name' => self::text($payload, self::F_NAME),
            'stage' => $stage,
            'yomi' => $stage !== null ? (self::STAGE_TO_YOMI[$stage] ?? null) : null,
            'amount' => self::int($payload, self::F_AMOUNT),
            'date' => $date,
            'days' => $days,
            'series_days' => $seriesDays,  // 登録で作る案件の数（初日＋連続した翌日…）
            'client_raw' => self::text($payload, self::F_ACCOUNT),
            'client' => ClientName::normalize(self::text($payload, self::F_ACCOUNT)),
            'agency' => self::text($payload, self::F_AGENCY),
            'office_raw' => $officeRaw,
            'office' => $office,               // null＝要確認
            'office_from_sales' => $officeFromSales !== null,  // true＝SFの担当拠点が読めず、営業担当の拠点を使った
            'guest_count' => $guest,
            'staff_count' => self::int($payload, self::F_STAFF),
            'scale' => in_array(self::text($payload, self::F_SCALE), ['小型', '中型', '大型'], true) ? self::text($payload, self::F_SCALE) : null,
            'format' => $format,
            'online_tool' => $tool,
            'online_tool_raw' => $toolRaw,     // SFの値そのまま（画面の参考表示用）
            // 案件に実際に入れるオンラインツール（実施形態がオンラインのときだけ）。下見と登録で同じ値を使う。
            'online_tool_entered' => ($format !== null && str_contains($format, 'オンライン')) ? $tool : null,
            // 会場＝「会場名　住所」（片方しか無ければ、ある方だけ・両方空なら null）
            'location' => $location,
            'team_count' => self::int($payload, self::F_TEAMS),
            'start_time' => self::text($payload, self::F_MEET),
            'end_time' => self::text($payload, self::F_LEAVE),
            'event_start_time' => $evStart,
            'event_end_time' => $evEnd,
            'lodging' => $lodging,
            'is_outdoor' => $inout === '屋外' ? true : ($inout === '屋内' ? false : null),
            'note' => self::text($payload, self::F_NOTE),
            'owner_email' => $ownerEmail,
            'sales_owner' => self::salesOwnerName($ownerEmail),
            'products' => $products,       // 無視の商品も入っている（画面では出さない）
            'contents' => $contents,       // つながったコンテンツ
            'unmatched' => $unmatched,     // 未対応・対応表に無い商品（目立たせる）
            'warnings' => $warnings,
        ];
    }

    /**
     * 下見 → 案件（projects）に入れる中身。ID・拠点・状態は登録する側（SfInboxRegister）が足す。
     *
     * @param  array<string, mixed>  $p  preview() の結果
     * @return array<string, mixed>
     */
    public static function toProjectAttributes(array $p): array
    {
        $contentIds = array_values(array_unique(array_map(fn ($c) => $c['content_id'], $p['contents'])));
        $names = array_map(fn ($c) => $c['content_name'], $p['contents']);
        // 未対応の商品は、その案件だけの名前（単発）として残す＝黙って落とさない。台帳には足さない。
        foreach ($p['unmatched'] as $u) {
            $names[] = $u['name'];
        }
        $names = array_values(array_unique($names));

        // 備考：SF側の備考（ECS_Note__c）だけ（2026-11-20 小沼さん）。
        // ⚠ 以前は「Salesforceの商談から登録：商談名（商談Id）」も書いていたが、やめた。
        //   どの商談から来たかは受信箱（sf_inbox_items.project_id）に残り、案件の編集画面に商談名とリンクが出るため。

        return [
            'project_name' => $names !== [] ? implode('・', $names) : '（コンテンツ未定）',
            'content_ids' => $contentIds,
            'content_names' => $names,
            'yomi' => $p['yomi'],
            'scale' => $p['scale'],
            'client' => $p['client'],
            'agency' => $p['agency'],
            'sales_owners' => $p['sales_owner'] !== null ? [$p['sales_owner']] : null,
            'start_date' => $p['date'],
            'start_time' => $p['start_time'],
            'end_time' => $p['end_time'],
            'event_start_time' => $p['event_start_time'],
            'event_end_time' => $p['event_end_time'],
            'format' => $p['format'],
            'online_tool' => $p['online_tool_entered'],
            'location' => $p['location'],
            'lodging' => $p['lodging'],
            'is_outdoor' => $p['is_outdoor'],
            'guest_count' => $p['guest_count'],
            'team_count' => $p['team_count'],
            'required_count' => $p['staff_count'],
            // 運営人数がSFに無いときは「仮（未定）」の印を立てる＝人が決めたら直す
            'count_tentative' => $p['staff_count'] === null,
            'note' => $p['note'],
        ];
    }
}
