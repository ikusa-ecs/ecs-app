<?php

namespace App\Support;

use App\Models\SfInboxItem;
use App\Models\SfProduct;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * SFの商談を読んできて、受信箱（sf_inbox_items）に入れる（2026-11-20）。
 *
 * 【決まり】
 *  ・ここがやるのは「受信箱に入れる」まで。案件（projects）は1文字も変えない。
 *    案件になるのは、人が受信箱やマイページで「案件として登録」を押したときだけ（自動登録はしない＝11/20決定）。
 *  ・5〜10分おきに動く（routes/console.php）。前に読めた時刻より後に変わった商談だけを読む。
 *  ・開催日が services.salesforce.from_date（はじめは 2027-02-01＝2月分）以降の商談だけ読む。
 *  ・まだ受信箱に無い商談は、アサインに関係するフェーズ（NEW_STAGES）のときだけ入れる。
 *    失注などは新しく入れない（アサイン表に出ない案件は要らない）。
 *  ・もう受信箱にある商談は、「取り込み待ち」のあいだだけ中身を新しくする。
 *    見送りは触らない。登録ずみの商談が変わったら、案件は変えずに知らせだけ出す（SfChange・2026-12-23 小沼さん）。
 *
 * ⚠ SFの LastModifiedDate は世界標準時（UTC）。日本時間のまま比べると9時間ずれて取りこぼす。
 */
final class SfPull
{
    /** 前に読めた時刻（UTC）を覚えておく名前。 */
    private const LAST_OK_KEY = 'sf_pull.last_ok';

    private const LAST_RUN_KEY = 'sf_pull.last_run';   // 最後の結果（うまくいった・失敗した どちらも）

    /** 取りこぼし防止に、前に読めた時刻より少し前から読み直す（分）。同じ商談を2回読んでも結果は同じ。 */
    private const OVERLAP_MINUTES = 10;

    /**
     * 新しく受信箱に入れるフェーズ。
     * ⚠ SfOpportunityMap の STAGE_TO_YOMI（フェーズ→ヨミ）と同じ並びにしておく。あちらを足したらここも足す。
     */
    public const NEW_STAGES = ['受注', '終了', 'Aヨミ', 'Bヨミ', 'Cヨミ'];

    /**
     * 失注のフェーズ。登録ずみの商談がこれになったら、案件をキャンセルにする（2026-12-14 小沼さん）。
     * SFのフェーズの全種類はまだ分からないので、名前に「失注」「中止」「キャンセル」のどれかが入っていれば対象
     * （2026-12-15 小沼さん「失注、中止、キャンセルはキャンセルの対象に」）。「失注（他社）」のような書き方も拾う。
     */
    public const LOST_STAGES = ['失注', '中止', 'キャンセル'];

    /** 商談が失注（中止・キャンセルを含む）のフェーズか。 */
    public static function isLost(array $payload): bool
    {
        $stage = (string) ($payload[SfOpportunityMap::F_STAGE] ?? '');
        foreach (self::LOST_STAGES as $word) {
            if ($stage !== '' && str_contains($stage, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 商談から読む項目。名前の正本は SfOpportunityMap の定数（ここに文字で書かない）。
     * ⚠ 屋内・屋外（F_INOUT）はSFに作らないことになったので読まない
     *   （SFに無い項目を1つでも書くと、検索全体がエラーになる）。
     */
    private static function fields(bool $withApply = true): array
    {
        $apply = $withApply ? SfOpportunityMap::APPLY_FIELDS : [];

        return [...$apply, 
            SfOpportunityMap::F_ID, SfOpportunityMap::F_NAME, SfOpportunityMap::F_STAGE, SfOpportunityMap::F_AMOUNT,
            'LastModifiedDate',
            SfOpportunityMap::F_ACCOUNT, SfOpportunityMap::F_OWNER_EMAIL,
            SfOpportunityMap::F_DATE, SfOpportunityMap::F_DAYS, SfOpportunityMap::F_GUEST,
            SfOpportunityMap::F_OFFICE, SfOpportunityMap::F_SCALE, SfOpportunityMap::F_AGENCY,
            SfOpportunityMap::F_ONLINE_TOOL,
            SfOpportunityMap::F_FORMAT, SfOpportunityMap::F_STAFF, SfOpportunityMap::F_VENUE_NAME, SfOpportunityMap::F_VENUE,
            SfOpportunityMap::F_TEAMS, SfOpportunityMap::F_MEET, SfOpportunityMap::F_LEAVE,
            SfOpportunityMap::F_EVENT_START, SfOpportunityMap::F_EVENT_END,
            SfOpportunityMap::F_LODGING, SfOpportunityMap::F_NOTE,
        ];
    }

    /** SFに投げる検索文。$sinceUtc が null なら「変わった時刻」で絞らず全部読む。 */
    public static function soql(?Carbon $sinceUtc, bool $withApply = true): string
    {
        // 商品の明細は、商品の18桁の番号（Product2Id）も一緒に取る＝ECSの対応表はこの番号で引く。
        $lines = 'SELECT Quantity, '.SfOpportunityMap::F_LINE_PRODUCT_ID.', '
            .SfOpportunityMap::F_LINE_PRODUCT_ID_ALT.', '.SfOpportunityMap::F_LINE_PRODUCT_NAME
            .' FROM OpportunityLineItems';

        $from = (string) config('services.salesforce.from_date', '2027-02-01');
        // 日付の形でなければ使わない（設定の書き間違いで検索文が壊れないように）
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $from)) {
            $from = '2027-02-01';
        }

        $where = SfOpportunityMap::F_DATE.' >= '.$from;
        if ($sinceUtc !== null) {
            $where .= ' AND LastModifiedDate >= '.$sinceUtc->copy()->utc()->format('Y-m-d\TH:i:s\Z');
        }

        return 'SELECT '.implode(', ', self::fields($withApply)).', ('.$lines.') FROM Opportunity WHERE '.$where
            .' ORDER BY LastModifiedDate';
    }

    /**
     * 読んで受信箱に入れる。
     *
     * @param  bool  $all  true＝前回の時刻を無視して全部読み直す（夜に1回・手動の確認用）
     * @return array{status: string, read: int, created: int, updated: int, message: string}
     *   status＝off（鍵が未設定＝何もしていない）／ok／error
     */
    public static function run(bool $all = false): array
    {
        $result = ['status' => 'off', 'read' => 0, 'created' => 0, 'updated' => 0, 'message' => 'SFの鍵がまだ設定されていません。'];
        if (! SfClient::configured()) {
            return $result;
        }

        // 読み始めた時刻を覚える（読んでいる最中に変わった商談を、次の回で拾えるように「終わった時刻」ではなく「始めた時刻」）
        $startedUtc = now()->utc();
        $since = null;
        if (! $all) {
            $last = Cache::get(self::LAST_OK_KEY);
            if (is_string($last) && $last !== '') {
                try {
                    $since = Carbon::parse($last)->utc()->subMinutes(self::OVERLAP_MINUTES);
                } catch (\Throwable) {
                    $since = null;   // 覚えていた時刻が壊れていたら、全部読み直す（安全側）
                }
            }
        }

        try {
            $applyNote = '';
            try {
                $records = SfClient::query(self::soql($since));
            } catch (\Throwable $e) {
                // 申込情報の権限がまだ無い（または項目名が違う）と検索全体がエラーになる＝申込情報なしで読み直す（2026-12-04）。
                // 読み直しても失敗するなら、申込情報のせいではないので外の catch で赤く出す。
                $records = SfClient::query(self::soql($since, false));
                $applyNote = '申込情報は読めませんでした（連携ユーザーの権限待ちかも）：'.$e->getMessage();
                report($e);
            }
        } catch (\Throwable $e) {
            report($e);
            $error = ['status' => 'error', 'read' => 0, 'created' => 0, 'updated' => 0, 'message' => $e->getMessage()];
            self::rememberRun($error);

            return $error;
        }

        $result = ['status' => 'ok', 'read' => count($records), 'created' => 0, 'updated' => 0, 'cancelled' => 0, 'changed' => 0, 'message' => $applyNote];
        foreach ($records as $record) {
            // 1件おかしくても、ほかの商談は入れる
            try {
                $r = self::store($record);
                if ($r !== null) {
                    $result[$r]++;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        Cache::forever(self::LAST_OK_KEY, $startedUtc->toIso8601String());
        $result['message'] = "SFから{$result['read']}件読みました（新しく受信箱へ {$result['created']}件・中身を更新 {$result['updated']}件）。"
            .($result['cancelled'] > 0 ? " 失注で案件をキャンセルにした {$result['cancelled']}件。" : '')
            .($result['changed'] > 0 ? " 登録ずみの案件の更新の知らせ {$result['changed']}件。" : '')
            .($applyNote !== '' ? ' ⚠'.$applyNote : '');
        self::rememberRun($result);

        return $result;
    }

    /**
     * 項目を1つずつ読んでみて、読めない項目を全部まとめて返す（2026-12-02 小沼さん）。
     * ⚠ ふだんの検索は「1つ目のエラー」で止まるので、どの項目がまだ読めないかが1つずつしか分からない
     *   （権限を足してもらうたびに次のエラーが出る）。これなら1回で全部分かり、SFの担当者への頼みごとも1回で済む。
     * ⚠ 読むだけ（受信箱にも案件にも入れない）。1項目につき1回SFに聞くので、ボタンを押したときだけ動かす。
     *
     * @return list<array{field: string, ok: bool, message: string}>
     */
    public static function checkFields(): array
    {
        $soqls = [];
        foreach (self::fields() as $f) {
            if ($f !== SfOpportunityMap::F_ID) {
                $soqls[$f] = 'SELECT Id, '.$f.' FROM Opportunity LIMIT 1';
            }
        }
        // 商品の明細（商談の下にぶら下がる表）も1項目ずつ
        foreach ([SfOpportunityMap::F_LINE_PRODUCT_ID, SfOpportunityMap::F_LINE_PRODUCT_ID_ALT, SfOpportunityMap::F_LINE_PRODUCT_NAME] as $f) {
            $soqls['OpportunityLineItems.'.$f] = 'SELECT Id, (SELECT '.$f.' FROM OpportunityLineItems) FROM Opportunity LIMIT 1';
        }

        $out = [];
        foreach ($soqls as $field => $soql) {
            try {
                SfClient::query($soql);
                $out[] = ['field' => $field, 'ok' => true, 'message' => ''];
            } catch (\Throwable $e) {
                $out[] = ['field' => $field, 'ok' => false, 'message' => $e->getMessage()];
            }
        }

        return $out;
    }

    /** 最後に読んだときの結果を覚える（受信箱の画面に出す＝サーバーに入らなくても、動いているか・どこでつまずいたか分かる）。 */
    private static function rememberRun(array $result): void
    {
        Cache::forever(self::LAST_RUN_KEY, [
            'at' => now()->toIso8601String(),
            'status' => $result['status'],
            'message' => $result['message'],
        ]);
    }

    /**
     * 最後に読んだときの結果。まだ一度も読んでいなければ null。
     *
     * @return array{at: Carbon, status: string, message: string}|null
     */
    public static function lastRun(): ?array
    {
        $r = Cache::get(self::LAST_RUN_KEY);
        if (! is_array($r) || ! is_string($r['at'] ?? null)) {
            return null;
        }
        try {
            $at = Carbon::parse($r['at'])->timezone('Asia/Tokyo');
        } catch (\Throwable) {
            return null;
        }

        return ['at' => $at, 'status' => (string) ($r['status'] ?? ''), 'message' => (string) ($r['message'] ?? '')];
    }

    /**
     * 商談1件を受信箱へ。
     *
     * @return 'created'|'updated'|'cancelled'|'changed'|null  null＝何もしなかった
     */
    public static function store(array $record): ?string
    {
        $id = $record[SfOpportunityMap::F_ID] ?? null;
        if (! is_string($id) || strlen($id) !== 18) {
            return null;   // 18桁の商談Idが無いものは入れない（同じ商談かどうか見分けられない）
        }
        $payload = self::clean($record);
        $email = SfOpportunityMap::get($payload, SfOpportunityMap::F_OWNER_EMAIL);
        $email = is_string($email) && $email !== '' ? $email : null;

        $item = SfInboxItem::where('sf_opportunity_id', $id)->first();
        if ($item === null) {
            $stage = $payload[SfOpportunityMap::F_STAGE] ?? null;
            if (! in_array($stage, self::NEW_STAGES, true)) {
                return null;
            }
            // 商品がアサインのいらないものだけなら、はじめから見送りに入れる（消さない＝受信箱の「見送り」から戻せる）
            $auto = self::noAssignOnly($payload);
            SfInboxItem::create([
                'sf_opportunity_id' => $id,
                'payload' => $payload,
                'status' => $auto ? SfInboxItem::SKIPPED : SfInboxItem::WAITING,
                'decided_by' => $auto ? SfInboxItem::AUTO_NO_ASSIGN : null,
                'decided_at' => $auto ? now() : null,
                'owner_email' => $email,
                'received_at' => now(),
                'is_sample' => false,
            ]);

            return 'created';
        }

        if ($item->is_sample) {
            return null;   // 見本は触らない
        }

        // 仕組みが見送りにした商談：中身は新しくし、イベントの商品が足されたら取り込み待ちに戻す
        if ($item->isAutoSkipped()) {
            $back = ! self::noAssignOnly($payload);
            if (! $back && $item->payload == $payload && $item->owner_email === $email) {
                return null;
            }
            $item->update(['payload' => $payload, 'owner_email' => $email] + ($back
                ? ['status' => SfInboxItem::WAITING, 'decided_by' => null, 'decided_at' => null]
                : []));

            return 'updated';
        }

        // 登録ずみの商談がSFで失注に「変わった」ら、その案件をキャンセルにする（2026-12-14 小沼さん）
        // ⚠ 前から失注だったもの（夜の全件読みでまた読んだだけ）は何もしない＝人がキャンセルを外したのを戻さない
        if ($item->status === SfInboxItem::REGISTERED && self::isLost($payload)
            && ! self::isLost((array) ($item->pending_payload ?? $item->payload))) {   // 復活の知らせが未確認のうちの失注も「変わった」に数える（2026-12-24）
            $note = '';
            if ($item->project_id) {
                $r = SfLostCancel::run((string) $item->project_id);
                $note = $r['note'];
                if ($r['errors'] !== []) {
                    \Illuminate\Support\Facades\Log::warning('SF失注のキャンセル：'.$item->project_id.' '.implode('／', $r['errors']));
                }
            }
            // 担当営業のマイページに知らせとして出す（「確認した」で消える）
            // ⚠ 中身はフェーズだけ失注にして、ほかは前のまま残す。丸ごと置きかえると、まだOKを押していなかった変更（人数など）が
            //    「確認ずみ」になり、失注から戻ったときの知らせに出なくなる（2026-12-24 小沼さん）
            $item->update(['payload' => [SfOpportunityMap::F_STAGE => $payload[SfOpportunityMap::F_STAGE]] + (array) $item->payload, 'owner_email' => $email,
                'pending_payload' => null, 'changed_at' => null,   // 更新の知らせは出さない（キャンセルになったため）
                'lost_at' => now(), 'lost_note' => $note, 'lost_seen_at' => null]);

            return 'cancelled';
        }

        // 登録ずみの商談の変更（ヨミ・時間・人数・申込書など）は、担当営業に知らせる。案件を直すのは人がOKを押したとき（2026-12-23 小沼さん）
        // ⚠ 失注のままの商談は知らせない。申込情報が読めなかった回は、申込書の値が消えたように見えるので見比べない。
        if ($item->status === SfInboxItem::REGISTERED) {
            $apply = strtok(SfOpportunityMap::F_APPLY_START, '.');
            if (self::isLost($payload) || (! array_key_exists($apply, $payload)
                && array_key_exists($apply, (array) ($item->pending_payload ?? $item->payload)))) {
                return null;
            }

            return SfChange::notice($item, $payload, $email) ? 'changed' : null;
        }

        // 人がもう決めたもの（見送り）は触らない
        if ($item->status !== SfInboxItem::WAITING) {
            return null;
        }

        // まだ誰も触っていない取り込み待ち（decided_by が空）で、商品がアサインのいらないものだけになったら見送りへ。
        // ⚠ 人が「取り込み待ちに戻す」を押した商談（decided_by にその人が入る）は、もう自動では隠さない。
        $auto = $item->decided_by === null && self::noAssignOnly($payload);
        if (! $auto && $item->payload == $payload && $item->owner_email === $email) {
            return null;
        }
        $item->update(['payload' => $payload, 'owner_email' => $email] + ($auto
            ? ['status' => SfInboxItem::SKIPPED, 'decided_by' => SfInboxItem::AUTO_NO_ASSIGN, 'decided_at' => now()]
            : []));

        return 'updated';
    }

    /**
     * 商品が「無視」（アサインがいらない商品＝WEB制作・ギフト手配など）だけの商談か（2026-11-30 あつしさんOK）。
     *
     *   ・商品が1つも無い商談は false（中身が分からないものは隠さない）。
     *   ・未対応・対応表に無い商品が1つでもあれば false（人が見る）。
     *   ・どの商品が「無視」かは、Salesforce商品の対応表（sf_products.handling）で人が決める。
     */
    public static function noAssignOnly(array $payload): bool
    {
        $products = SfOpportunityMap::products($payload);
        if ($products === []) {
            return false;
        }
        foreach ($products as $p) {
            if ($p['handling'] !== SfProduct::IGNORE) {
                return false;
            }
        }

        return true;
    }

    /** SFが付けてくる管理用の印（attributes）を落とす。ECSでは使わず、中身の見比べのじゃまになる。 */
    private static function clean(array $value): array
    {
        unset($value['attributes']);
        foreach ($value as $k => $v) {
            if (is_array($v)) {
                $value[$k] = self::clean($v);
            }
        }

        return $value;
    }
}
