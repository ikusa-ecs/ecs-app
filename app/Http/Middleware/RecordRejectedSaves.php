<?php

namespace App\Http\Middleware;

use App\Support\ErrorWatch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 「保存を断られた」（入力チェックで元の画面へ戻された）を見張る（2026-12-14 小沼さん）。正本＝App\Support\ErrorWatch。
 *
 * 【なぜ】12/4〜12/14、案件編集の「確定」で開催日・人数が送られず、サーバーが「空です」と断っていた。
 *   画面には何も出ず、だれも気づけなかった。どの画面でも、断った瞬間にこちらへ知らせる。
 *
 * どの画面でも効くように全体（web）に1つだけ置く。画面ごとに書くと付け忘れる。
 * ⚠ ログイン・パスワード・確認コードの打ち間違いは「ふつう」なので知らせない。
 */
class RecordRejectedSaves
{
    private const SKIP_PATHS = [
        'login', 'logout', 'two-factor*', 'otp*', 'forgot-password', 'reset-password*', 'password*',
        'user/*', 'client-error', 'bug-report',
    ];

    /**
     * 断られても「不具合ではない」欄（わざと一度止めて、人に確かめてもらうためのもの）。
     * ここに入っている欄だけで断られたときは、エラー一覧（/error-reports）には残すが、チャットワークには送らない。
     *  ・duplicate_name … アカウント発行で、同じ名前の人がもう名簿にいる（AccountController・2026-12-21 小沼さん「チャトワに通知出さないで」）
     * ⚠ 足すのは「止めるのが正しい動き」の欄だけ。開催日が空など、画面の不具合で起きうる欄は入れない（12/4〜14 の事故を見逃すため）。
     */
    public const QUIET_FIELDS = ['duplicate_name'];

    /** @param  array<int, string>  $fields */
    public static function onlyQuiet(array $fields): bool
    {
        return $fields !== [] && array_diff($fields, self::QUIET_FIELDS) === [];
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            if ($request->isMethod('GET') || ! $request->hasSession() || ! $response->isRedirection()) {
                return $response;
            }
            if ($request->is(...self::SKIP_PATHS)) {
                return $response;
            }
            $session = $request->session();
            // この送信で新しく積まれた errors だけ（前の画面の残りは見ない）
            if (! in_array('errors', (array) $session->get('_flash.new', []), true)) {
                return $response;
            }
            $bag = $session->get('errors');
            // ⚠ ViewErrorBag の all() は中の袋へ回す仕組み（__call）なので method_exists では見えない。袋ごとに集める。
            $messages = [];
            $fields = [];
            if ($bag instanceof \Illuminate\Support\ViewErrorBag) {
                foreach ($bag->getBags() as $one) {
                    $messages = array_merge($messages, $one->all());
                    $fields = array_merge($fields, $one->keys());
                }
            }
            if ($messages === []) {
                return $response;
            }

            // どの欄が届いていたか（「画面では入っているのに届いていない」を見分ける手がかり）。値は送らない。
            $keys = array_keys($request->except(['_token', 'password', 'password_confirmation', 'current_password']));
            $filled = array_values(array_filter($keys, fn ($k) => $request->filled($k)));
            $detail = '送られてきた欄：'.count($keys).'個（うち入力あり '.count($filled).'個）'."\n"
                .'入力ありの欄：'.implode(', ', array_slice($filled, 0, 60));

            $from = (string) ($request->headers->get('referer') ?: $request->fullUrl());
            ErrorWatch::record(
                'rejected',
                implode(' ／ ', $messages),
                $detail,
                $from,
                $request->path().'|'.implode('|', $messages),
                $request->userAgent(),
                // わざと止めている「確かめてね」の断りだけなら、一覧には残すがチャットワークには送らない。
                ! self::onlyQuiet($fields)
            );
        } catch (\Throwable $e) {
            // 見張りで本体を止めない
        }

        return $response;
    }
}
