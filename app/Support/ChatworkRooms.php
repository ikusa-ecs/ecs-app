<?php

namespace App\Support;

use App\Models\Setting;

/**
 * チャットワークの「どの知らせを、どの部屋へ送るか」の正本（2026-09-15 baba要望）。
 *
 * 【babaの言葉】「チャットワークの部屋IDはそれぞれ贈る場所が違うから設定できるようにしてほしい」
 *
 * 【なぜ .env ではなく設定画面か】
 * ⚠ **部屋IDは鍵（秘密）ではありません。**（トークンは鍵なので .env のままにします）
 *   .env に置くと、送り先を変えるたびにエンジニアさんへ依頼することになります。
 *   送り先は運用で変わるもの（部屋を作り直した・担当が変わった）なので、
 *   **設定画面から自分で変えられる**ようにしました。
 *
 * 【決める順番】
 *   ① 設定画面で入れた番号（settings テーブル）
 *   ② .env（CHATWORK_ROOM_ID など）
 *   ③ 共通の部屋（config/services.php の既定値）
 *   ＝ **何も設定しなければ、今までとまったく同じ動き**になります。
 *
 * ⚠ 知らせを増やすときは、ここに1行足す。画面にもコントローラにも部屋番号を書かない。
 */
final class ChatworkRooms
{
    /** 共通の部屋（個別に決めていない知らせは、ここへ送る）。 */
    public const COMMON = 'common';

    /** テスト送信用の部屋（`reminder:count-deadline test` の行き先）。 */
    public const TEST = 'test';

    /** 人数確定リマインド（イベント2週間前に営業・Dへ）。 */
    public const COUNT_DEADLINE = 'count_deadline';

    /** 収支未入力リマインド。 */
    public const FINANCE = 'finance';

    /** アサイン表の自動取り込みの結果。 */
    public const SHEET_SYNC = 'sheet_sync';

    /** 謎解きの紙が120部を切った知らせ（2026-10-15）。 */
    public const PAPER_STOCK = 'paper_stock';

    /** 新しい案件（差し込み案件）の知らせ（2026-12-09・先人 #19）。⚠ 共通の部屋には落とさない（決めた部屋にだけ送る）。 */
    public const NEW_PROJECT = 'new_project';

    /**
     * 新しい案件の知らせ「全部」の部屋（2026-12-21 小沼さん「私は不安だから見えててほしいけど、ほかの人は追加案件だけあればいい」）。
     * ここに番号を入れると、上の「新しい案件」の部屋には**追加案件だけ**、この部屋には**全部**（メンションなし）を送る。
     * 空なら今までどおり（上の部屋に全部）。⚠ 共通の部屋には落とさない。
     */
    public const NEW_PROJECT_ALL = 'new_project_all';

    /** 開催日の変更・他の拠点へのお願いの知らせ（2026-12-25 小沼さん）。⚠ 共通の部屋には落とさない。正本 App\Support\ProjectChangeNotice。 */
    public const PROJECT_CHANGE = 'project_change';

    /** メンションの欄を出さない知らせ（全部の部屋は知らせだけ＝だれも呼ばない）。 */
    public const NO_MENTION_KINDS = [self::NEW_PROJECT_ALL];

    /** 本番で起きたエラー（画面が止まった・500・保存を断られた）の自動の知らせ（2026-12-14 小沼さん）。正本 App\Support\ErrorWatch。 */
    public const ERROR_WATCH = 'error_watch';

    /** 画面の「🐞 不具合を報告」ボタンから届く報告（2026-12-14 小沼さん）。正本 App\Support\ErrorWatch。 */
    public const BUG_REPORT = 'bug_report';

    /** 新人スタッフの初回フォロー所感が書かれた知らせ（2026-12-23 小沼さん）。メンション＝アサイン担当をここで選ぶ。正本 App\Support\FirstFollow。 */
    public const FIRST_FOLLOW = 'first_follow';

    /** スタッフのアカウントを自動で用意した完了報告（2026-12-25 小沼さん）。番号が無ければ「エラーの見張り」の部屋へ。正本 App\Support\AccountRequestIntake。 */
    public const ACCOUNT_ISSUE = 'account_issue';

    /**
     * 設定画面に出す一覧。[種類 => [見出し, 説明]]。
     * ⚠ 並び順がそのまま画面の並びになる。
     */
    public const KINDS = [
        self::COMMON => [
            '共通（個別に決めていないもの）',
            '下の知らせで番号を入れなかったものは、すべてこの部屋へ送ります。レンタカーの手配・マイページの通知設定（アサイン確定・締切の当日）・新人の初回フォロー所感のお願い（開催日の翌朝9時・その案件のDに To）も、この部屋（ECS連絡）へ送ります。',
        ],
        self::COUNT_DEADLINE => [
            '人数確定リマインド',
            'イベントの2週間前に、人数が未確定の案件を営業担当とディレクターへ知らせます。',
        ],
        self::FINANCE => [
            '収支未入力リマインド',
            'イベントが終わったのに収支が入っていない案件を知らせます。',
        ],
        self::SHEET_SYNC => [
            'アサイン表の自動取り込み',
            '毎朝の取り込みの結果と、届かなかった日の警告を知らせます。',
        ],
        self::PAPER_STOCK => [
            '謎解きの紙の在庫',
            '紙の在庫（いま手元にある数）が120部を切ったときに、拠点・コンテンツごとに1回だけ知らせます。',
        ],
        self::NEW_PROJECT => [
            '新しい案件（差し込み案件）',
            '案件登録・Salesforce受信箱から新しい案件ができたら、1件ずつ知らせます（メンションは「追加案件」のときだけ）。CSV一括取込・アサイン表の取込・開催日が過ぎた案件は知らせません。⚠ ここに番号を入れたときだけ送ります（共通の部屋には送りません）。下の「新しい案件（全部）」に番号を入れると、この部屋には追加案件だけをすぐ送り、通常案件は夕方18時に1通にまとめて送ります。',
        ],
        self::NEW_PROJECT_ALL => [
            '新しい案件（全部・見張り用）',
            'ここに番号を入れると、新しい案件を通常案件も含めて全部この部屋に送ります（メンションなし）。そのとき上の「新しい案件」の部屋には、追加案件だけをすぐ送り、通常案件は夕方18時にまとめて送ります。空なら今までどおり、上の部屋に全部送ります。',
        ],
        self::PROJECT_CHANGE => [
            '日程の変更・他の拠点へのお願い',
            '案件の開催日が変わったとき、他の拠点に「巻き取り」「ヘルプ」をお願いした（変えた・外した）ときに、すぐ知らせます。登録拠点と、お願いした拠点のアサイン担当にToが付きます（変えた本人には付きません）。人を選ばなければ、上の「新しい案件」で選んだ人に付きます。取込での変更・開催日が過ぎた案件・下書きは知らせません（下書きの間に付けたお願いは、確定したときに知らせます）。⚠ ここに番号を入れたときだけ送ります（共通の部屋には送りません）。',
        ],
        self::FIRST_FOLLOW => [
            '新人の初回フォロー所感',
            '新人スタッフが初めて入った案件の所感が書かれたら知らせます。メンションする人＝アサイン担当を選んでください（だれも選ばなければ To なしで送ります）。番号を入れなければ共通の部屋（ECS連絡）へ送ります。',
        ],
        self::ERROR_WATCH => [
            'エラーの見張り',
            '本番で、画面のプログラムが止まった・サーバーのエラー（500）・「確定」などで保存を断られた、を自動で知らせます（同じものは30分に1回まで）。',
        ],
        self::BUG_REPORT => [
            '「🐞 不具合を報告」ボタンの報告',
            '「🐞 不具合を報告」（左メニュー／スタッフはマイページ）から届いた報告（だれが・どの画面で・ひとこと）を知らせます。',
        ],
        self::ACCOUNT_ISSUE => [
            'スタッフのアカウント自動発行',
            '発行依頼フォームに答えたスタッフに、ログイン案内を送った報告です（送れなかった人は理由つき）。番号を入れなければ「エラーの見張り」の部屋へ送ります。',
        ],
        self::TEST => [
            'テスト送信用',
            'お試しで送るときの部屋です（本番の部屋に流さずに確かめられます）。',
        ],
    ];

    /** settings テーブルのキーの頭。 */
    private const KEY_PREFIX = 'chatwork_room:';

    /**
     * その知らせを送る部屋の番号。決まっていなければ共通の部屋。
     *
     * ⚠ 番号が1つも決まっていなければ空文字を返す。呼ぶ側は空なら送らないこと
     *   （空のまま送るとチャットワークAPIが404を返すだけで、誰にも届かない）。
     */
    public static function for(string $kind): string
    {
        $own = self::stored($kind);
        if ($own !== '') {
            return $own;
        }

        // テスト用だけは共通の部屋に落とさない（本番の部屋へ誤爆させないため）。
        if ($kind === self::TEST) {
            return trim((string) config('services.chatwork.test_room'));
        }

        // 新しい案件の知らせも共通の部屋に落とさない（数が多いので、決めた部屋にだけ送る・2026-12-09）。
        // 日程の変更・他拠点へのお願いも同じ（2026-12-25）。
        if (in_array($kind, [self::NEW_PROJECT, self::NEW_PROJECT_ALL, self::PROJECT_CHANGE], true)) {
            return '';
        }

        // アカウント発行の報告は、番号が無ければエラーの見張りの部屋へ（みんなの連絡の部屋に毎回流さない）。
        if ($kind === self::ACCOUNT_ISSUE) {
            return self::for(self::ERROR_WATCH);
        }

        $common = self::stored(self::COMMON);
        if ($common !== '') {
            return $common;
        }

        return trim((string) config('services.chatwork.room'));
    }

    /** 設定画面で入れた番号（空＝決めていない）。 */
    public static function stored(string $kind): string
    {
        return self::clean((string) Setting::get(self::KEY_PREFIX.$kind, ''));
    }

    /**
     * 設定画面の保存。
     *
     * @param  array<string, string>  $values  [種類 => 番号]
     * @return list<string> 受け付けなかったもの（画面に出して知らせる）
     */
    public static function save(array $values): array
    {
        $rejected = [];

        foreach (self::KINDS as $kind => $_) {
            if (! array_key_exists($kind, $values)) {
                continue;
            }
            $raw = trim((string) $values[$kind]);
            $clean = self::clean($raw);

            // 空＝「決めない」。共通の部屋に戻す。
            if ($raw !== '' && $clean === '') {
                $rejected[] = self::KINDS[$kind][0].'：「'.$raw.'」は部屋の番号として読み取れませんでした';

                continue;
            }

            Setting::put(self::KEY_PREFIX.$kind, $clean);
        }

        return $rejected;
    }

    /**
     * 入れてもらった文字から部屋の番号だけを取り出す。
     *
     * ⚠ チャットワークのURLを丸ごと貼られても動くようにする
     *   （`https://www.chatwork.com/#!rid320609834` → `320609834`）。
     *   人に「番号だけ抜き出して」とお願いすると、必ず取り違えが起きる。
     */
    public static function clean(string $value): string
    {
        $v = trim($value);
        if ($v === '') {
            return '';
        }

        if (preg_match('/rid(\d+)/', $v, $m)) {
            return $m[1];
        }

        return preg_match('/^\d+$/', $v) ? $v : '';
    }
}
