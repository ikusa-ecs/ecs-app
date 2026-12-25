<?php

namespace App\Support;

use App\Models\Person;

/**
 * 「他人のログイン用メールを、付けたり変えたりしてよいか」の正本（2026-12-25 安全性の棚卸し）。
 *
 * 【なぜ要るか】
 * メールアドレスは、パスワードを決めるリンクも確認コードも届く「ログインの鍵」。
 * 他人のメールを自分のものに変えられると、その人としてログインできてしまう。
 * それまでログイン案内の入口は相手を見ずに上書きしていたので、管理者が Administrator に入れた。
 *
 * 【決まり】
 *  ・Administrator … だれのメールでも変えてよい。
 *  ・管理者 …
 *     - 自分より上の権限の人（Administrator）のメールは、付けることも変えることもできない。
 *     - もうログインを使っている人のメールは変えられない（本人がマイプロフィールで変える）。
 *     - メールが空の人・まだ一度も使っていない人は付けてよい（打ちまちがいを直して送り直すため）。
 *  ・それ以外 … できない。
 *
 * ⚠ 同じメールのまま案内を送り直すだけなら、ここは通さなくてよい（届くのは本人なので）。
 */
final class LoginEmailGate
{
    private const LEVELS = ['staff' => 1, 'employee' => 2, 'manager' => 3, 'admin' => 4];

    /** 変えてよければ null、だめなら理由。 */
    public static function deny(Person $target, ?Person $me): ?string
    {
        $mine = self::LEVELS[$me->permission ?? ''] ?? 0;
        if ($mine >= self::LEVELS['admin']) {
            return null;
        }
        if ($mine < self::LEVELS['manager']) {
            return 'メールアドレスを付けられるのは管理者以上です。';
        }
        if ((self::LEVELS[$target->permission ?? ''] ?? 0) > $mine) {
            return 'Administratorの方のメールアドレスを変えられるのは、Administratorだけです。';
        }
        if (trim((string) $target->email) !== '' && self::inUse($target)) {
            return 'すでにログインを使っている方なので、メールアドレスはここでは変えられません。ご本人がマイプロフィールで変えるか、Administratorに頼んでください。';
        }

        return null;
    }

    /** もう自分のログインとして使っているか（パスワードを自分で決めた、または初期設定がすんだ）。 */
    public static function inUse(Person $p): bool
    {
        return $p->password_set_at !== null || ($p->password && ! $p->must_onboard);
    }
}
