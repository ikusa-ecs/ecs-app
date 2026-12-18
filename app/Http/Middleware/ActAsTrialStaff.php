<?php

namespace App\Http\Middleware;

use App\Support\TrialStaff;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🧪お試しスタッフになりかわる門（2026-12-17 小沼さん）。正本＝App\Support\TrialStaff。
 *
 * スタッフ側の画面（/staff-portal・/staff/invoice）のルートにだけ付ける。
 * 社員が開いたら、この1回の表示・保存のあいだだけ、ログイン中の人をお試しスタッフに差し替える
 * ＝社員はスタッフ画面を「お試しの子」として使う（エントリー・請求書など、スタッフの一連の動きを試せる）。
 * ⚠ setUser はセッションに書かない＝社員の画面（日別ボードなど）はふだんどおり社員のまま。
 * ⚠ 立替の写真（/staff/invoice/photo）には付けない＝社員が本物のスタッフの写真を見る入口でもあるため。
 * スタッフ本人には何もしない。
 */
class ActAsTrialStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $me = Auth::user();
        if ($me && $me->role === 'employee' && TrialStaff::available()) {
            $trial = TrialStaff::ensure(TrialStaff::officeFor($me->office));   // 知らせの欄で選んだ拠点があればそちら（2026-12-18）
            Auth::setUser($trial);
            $request->attributes->set('trial_by', $me);   // 押した社員（画面の上の知らせ用）
        }

        return $next($request);
    }
}
