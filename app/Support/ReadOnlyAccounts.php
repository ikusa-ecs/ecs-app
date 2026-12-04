<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * 「見るだけ専用」の共有アカウント（2026-12-04 小沼さん・案A）。
 *
 * ねらい：いろいろな人の Claude が、1つの共有アカウントで ECS を**読む**だけできるようにする。
 *   人ごとに Claude 用アカウントを発行するのは手間なので、1つを共有する。
 *
 * このアカウントだけの特別あつかい：
 *   1. 確認コード（2段階認証）を聞かない（EnsureTwoFactor）
 *      ＝コードは1人のメールにしか届かないので、共有すると他の人の Claude が入れないため。
 *   2. 保存・取込など**書き込みは全部ことわる**（BlockReadOnlyWrites）
 *      ＝パスワードだけで入れる代わりに、何も書き換えられないようにする。
 *        誰の Claude が使ったか履歴で区別できなくても困らないようにするため。
 *
 * ⚠ ここにアドレスを足すと、その人は確認コードなしで入れるようになる。むやみに足さない。
 */
class ReadOnlyAccounts
{
    /** 見るだけ専用アカウントのメール（再設定メールは小沼さんに届く）。 */
    public const EMAILS = ['onuma+claude-share@ikusa.co.jp'];

    /**
     * 書き込みでも通してよい道（このアカウントでも必要なもの）。
     *  - logout          … 出るだけ
     *  - past-import/preview … 取込の「下見」＝差分を計算して返すだけで、何も保存しない
     */
    public const ALLOWED_WRITE_PATHS = ['logout', 'past-import/preview'];

    public static function isReadOnly(?Authenticatable $user): bool
    {
        if (! $user) {
            return false;
        }

        $email = strtolower((string) ($user->email ?? ''));

        return in_array($email, array_map('strtolower', self::EMAILS), true);
    }
}
