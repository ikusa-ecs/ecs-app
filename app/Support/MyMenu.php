<?php

namespace App\Support;

/**
 * 左メニューの「マイメニュー」（2026-12-02）。本人が選んだ項目を、本人が決めた順で一番上に出す。
 *
 * 【しくみ】保存するのは「メニューの合言葉（URL。別窓のものは popup:◯◯）の並び」だけ。
 *   メニューの名前・アイコン・権限による出し分けは、いままでどおり partials/sidebar.blade.php が正本。
 *   画面側（JS）は「いま本人に見えているメニュー」の中から合うものだけを拾って並べる。
 *   → 権限を越えた項目は出ない（見えていない項目の合言葉が入っていても無視される）。
 *   → 新しい画面を足しても、ここを直す必要はない（自動で「ほかのメニュー」に入る）。
 */
class MyMenu
{
    /**
     * はじめのセット（プリセット・2026-12-02 小沼さん決定）。並べ替え画面の「セットから始める」で使う。
     * ⚠ 押した人だけが変わる（何も設定していない人に自動では当てない＝勝手にメニューが変わって驚かないように）。
     * ⚠ その人の権限で見えない項目は、画面側で自動で外れる。
     * ⚠ URLを変えたらここも直す（MyMenuTest がサイドバーに無いURLを見つけたら落ちる）。
     */
    public const PRESETS = [
        'sales' => [
            'label' => 'セールス向け',
            'keys' => ['/dashboard', '/mypage', '/employee-availability', '/projects', '/project-form', '/assign-sheet', '/past-projects',
                '/mypage-finance', '/finance-list', '/count-reminder', '/calendar-unregistered', '/staff', '/employees', '/sizes', '/gear', '/guide'],
        ],
        'eventplus' => [
            'label' => 'イベプラ向け',
            'keys' => ['/dashboard', '/mypage', '/employee-availability', '/assign-sheet', '/sizes', '/gear', '/assign', '/assign-director',
                '/entries', '/staff', '/employees', '/dispatch-list', '/broadcast-list', '/experience', '/paper-stock', '/content-overlap', '/finance-reminder', '/guide'],
        ],
        'assign' => [
            'label' => 'アサイン担当向け',
            'keys' => ['/dashboard', '/mypage', '/employee-availability', '/assign-sheet', '/assign-publish', '/assign-dashboard', '/assign',
                '/assign-detail', '/pickup', '/assign-director', '/entries', '/auto-assign-month', '/rookies', '/dispatch-list', '/experience',
                '/staff', '/employees', '/gear', '/projects', '/past-projects', '/project-history', '/finance-reminder', '/broadcast-list',
                'popup:assign-wishlist', '/paper-stock', '/content-overlap', '/sizes', '/calendar-unregistered', '/account-new', '/imports', '/sf-inbox',
                '/settings', '/guide'],
        ],
    ];

    /**
     * マイメニューに必ず入れる項目（外せない）。2026-12-02 小沼さん「出勤可能日はマストで入れて。じゃないと出勤可否がどこってなる」「アサイン表もマストにして」「あとマストでスタッフと社員名簿とサイズ一覧と車・音響機材の空きをいれる」→同日「サイズ一覧はマストから外す」。
     * ⚠ 何も設定していない人には関係ない（もともと全部のメニューが出ているため）。
     */
    public const REQUIRED = ['/employee-availability', '/assign-sheet', '/staff', '/employees', '/gear', self::BUG_REPORT];

    /**
     * 「🐞 不具合を報告」（2026-12-25 小沼さん・🐞#27）。必須だが、足すときは**いちばん下**（よく使う項目を押し下げない）。
     * 右上に置くとスクロールで消えるので、追従する左メニューに置く。
     */
    public const BUG_REPORT = 'popup:bug-report';

    /** 覚えておける項目の数の上限（メニュー全体より少し多め）。 */
    public const MAX = 80;

    /** 合言葉として受け付ける形。「/◯◯」か「popup:◯◯」だけ。 */
    private const PATTERN = '#^(/[A-Za-z0-9_\-/]*|popup:[a-z0-9\-]+)$#';

    /**
     * 受け取った並びを、保存してよい形にそろえる（知らない形は捨てる・重複は先のものを残す）。
     *
     * @return list<string>
     */
    public static function normalize(mixed $keys): array
    {
        if (! is_array($keys)) {
            return [];
        }
        $out = [];
        foreach ($keys as $k) {
            if (! is_string($k) || strlen($k) > 120 || ! preg_match(self::PATTERN, $k)) {
                continue;
            }
            if (! in_array($k, $out, true)) {
                $out[] = $k;
            }
            if (count($out) >= self::MAX) {
                break;
            }
        }

        return $out;
    }

    /**
     * 本人の保存ずみの並び。何も決めていなければ空。
     *
     * @return list<string>
     */
    public static function keysFor($person): array
    {
        // 見本専用のテストアカウント（DBに保存しない人）は、ログイン中のあいだだけセッションに覚える。
        $raw = TestAccounts::isMockOnly($person) ? session("my_menu") : ($person->menu_prefs ?? null);
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        return self::withRequired(self::normalize(json_decode($raw, true)));
    }

    /**
     * 必ず入れる項目を足す（入っていなければ先頭へ。「不具合を報告」だけは最後へ）。何も選んでいない人（空）はそのまま＝いままでのメニュー。
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function withRequired(array $keys): array
    {
        if (! $keys) {
            return [];
        }
        foreach (array_reverse(self::REQUIRED) as $k) {
            if (in_array($k, $keys, true)) {
                continue;
            }
            if ($k === self::BUG_REPORT) {
                $keys[] = $k;
            } else {
                array_unshift($keys, $k);
            }
        }

        return $keys;
    }
}
