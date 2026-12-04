<?php

namespace App\Http\Middleware;

use App\Support\ReadOnlyAccounts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 「見るだけ専用」の共有アカウント（ReadOnlyAccounts）の書き込みを、全部ここでことわる（2026-12-04）。
 *
 * 画面ごとに門を付けると付け忘れが出るので、すべての画面の手前（web の共通の通り道）で1回だけ見る。
 * GET（画面を開く・CSVを読む）は通す。POST/PUT/PATCH/DELETE は ALLOWED_WRITE_PATHS 以外 403。
 */
class BlockReadOnlyWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()
            || ! ReadOnlyAccounts::isReadOnly($request->user())
            || in_array(trim($request->path(), '/'), ReadOnlyAccounts::ALLOWED_WRITE_PATHS, true)) {
            return $next($request);
        }

        // 初回ログインの初期設定（パスワードを決める）だけは、まだ済んでいないときに限って通す。
        // 済んだあとは通さない＝共有している誰かがパスワードやメールを変えて、他の人が入れなくなるのを防ぐ。
        if (trim($request->path(), '/') === 'onboarding' && $request->user()->must_onboard) {
            return $next($request);
        }

        $message = 'このアカウントは見るだけ専用です。保存・取込などの書き込みはできません。';

        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 403);
        }

        return response($message, 403);
    }
}
