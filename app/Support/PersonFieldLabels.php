<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * 人（people）の「DBの列名 → 日本語名」と「値を人が読める形に直す」係（先人 #48／2026-12-09）。
 * 案件の ProjectFieldLabels と同じ考え方。**列を増やしたら、履歴に残したいものはここに1行足す。**
 *
 * ここに無い列は履歴に残さない。わざと外しているもの：
 *   パスワード・ログインの秘密（two_factor_*・remember_token）、案内メールの日時、
 *   画面の色・週のはじまり・マイメニュー・通知の設定（本人の好みで、人の情報ではない）、
 *   新人ページの内部のメモ（rookie_*＝新人ページ側で管理）。
 */
class PersonFieldLabels
{
    /** @var array<string, string> */
    public const LABELS = [
        // ── 基本 ──
        'name'                => '氏名',
        'name_kana'           => 'ふりがな',
        'role'                => '区分',
        'email'               => 'メールアドレス',
        'chatwork_id'         => 'チャットワークID',
        'office'              => '拠点',
        'department'          => '所属',
        'departments'         => '所属（兼務を含む）',
        'permission'          => '権限',
        'employment_type'     => '雇用形態',
        'hire_date'           => '入社年月日',
        'birth_date'          => '生年月日',
        'active'              => '在籍',
        'not_employee'        => '社員ではない（集計はスタッフ側）',
        'in_assign_pool'      => 'アサイン表に出す',
        'is_spot'             => '臨時スタッフ',
        'is_exclusive'        => '専属',
        'is_fulltime'         => '常勤',
        'can_view_sizes'      => 'サイズ一覧を見せる',
        // ── 仕事 ──
        'experienced_contents' => '経験のあるコンテンツ',
        'director_contents'   => 'Dの経験があるコンテンツ',
        'op_online'           => 'OPオンライン可',
        'op_real'             => 'OPリアル可',
        'mc_max_scale'        => 'MCに入れる上限の規模',
        'mc_audition_passed'  => 'MCオーディション合格',
        'monthly_cap'         => '月の上限回数',
        'desired_monthly'     => '月の希望回数',
        'daily_rate_real'     => '日給（リアル）',
        'daily_rate_online'   => '日給（オンライン）',
        // ── 人柄・メモ ──
        'can_follow_newbie'   => '新人フォローができる',
        'self_starter'        => '自分で考えて動ける',
        'improves_atmosphere' => '場の雰囲気を良くする',
        'planner_impression'  => '人柄・育成メモ',
        'risk_notes'          => '注意メモ',
        'client_rating'       => 'お客様からの評価',
        'oversleeper'         => '寝坊の心配あり',
        'sensitive_care'      => '配慮が必要',
        // ── 本人が書くプロフィール ──
        'shirt_size'          => '服のサイズ',
        'shoe_size'           => '靴のサイズ',
        'height'              => '身長',
        'prefecture'          => '住まいの都道府県',
        'nearest_station'     => '最寄り駅',
        'appeal'              => '自己PR',
        'liked_contents'      => '好きなコンテンツ',
        'disliked_contents'   => '苦手なコンテンツ',
        'strong_positions'    => '得意な役割',
        'weak_positions'      => '苦手な役割',
        'challenge_positions' => '挑戦したい役割',
        'can_kigurumi'        => '着ぐるみ可',
        'can_stay_over'       => '泊まり可',
        'driving_level'       => '運転',
        'english_level'       => '英語',
        'other_languages'     => 'ほかの言語',
        'online_tools'        => '使っているオンラインツール',
        'online_tools_other'  => '使っているオンラインツール（その他）',
        'profile_note'        => 'プロフィールのメモ',
    ];

    /**
     * 値を履歴に書かない列（個人情報）。「変更あり」とだけ残す。
     * ⚠ 生年月日は管理者以上だけが見られる情報。履歴は社員も見られるので、値は残さない。
     */
    private const HIDDEN_VALUE_FIELDS = ['birth_date'];

    private const DATE_FIELDS = ['hire_date', 'birth_date'];

    private const BOOL_FIELDS = [
        'active', 'not_employee', 'in_assign_pool', 'is_spot', 'is_exclusive', 'is_fulltime', 'can_view_sizes',
        'op_online', 'op_real', 'mc_audition_passed', 'can_follow_newbie', 'self_starter', 'improves_atmosphere',
        'oversleeper', 'sensitive_care', 'can_kigurumi', 'can_stay_over',
    ];

    private const WORDS = [
        'role'       => ['employee' => '社員', 'staff' => 'スタッフ'],
        'permission' => ['staff' => 'スタッフ', 'employee' => '社員', 'manager' => '管理者', 'admin' => 'Administrator'],
    ];

    public static function isTracked(string $field): bool
    {
        return isset(self::LABELS[$field]);
    }

    public static function label(string $field): string
    {
        return self::LABELS[$field] ?? $field;
    }

    public static function hidesValue(string $field): bool
    {
        return in_array($field, self::HIDDEN_VALUE_FIELDS, true);
    }

    /** 値を人が読める形に。空は「（空）」。 */
    public static function display(string $field, $value): string
    {
        if (isset(self::WORDS[$field])) {
            $v = trim((string) $value);

            return $v === '' ? '（空）' : (self::WORDS[$field][$v] ?? $v);
        }

        if (in_array($field, self::DATE_FIELDS, true) || $value instanceof Carbon) {
            if ($value === null || $value === '') {
                return '（空）';
            }
            try {
                return Carbon::parse($value instanceof Carbon ? $value->toDateString() : (string) $value)->format('Y/m/d');
            } catch (\Throwable $e) {
                return (string) $value;
            }
        }

        // はい/いいえ の列は、空（null）も「いいえ」として読む（初めて保存したときに「（空）→いいえ」と残らないように）。
        if (in_array($field, self::BOOL_FIELDS, true) || is_bool($value)) {
            return $value ? 'はい' : 'いいえ';
        }

        if (is_array($value)) {
            $parts = array_filter(array_map(static fn ($v) => is_scalar($v) ? trim((string) $v) : '', $value), static fn ($v) => $v !== '');

            return $parts ? implode('、', $parts) : '（空）';
        }

        $text = trim((string) $value);

        return $text === '' ? '（空）' : $text;
    }
}
