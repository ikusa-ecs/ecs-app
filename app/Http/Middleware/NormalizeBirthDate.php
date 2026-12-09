<?php

namespace App\Http\Middleware;

use App\Support\BirthDate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 生年月日の「年・月・日の3つのプルダウン」を `birth_date` 1本に組み立て直す（2026-12-09 小沼さん）。
 *
 * 入社年月日の [[NormalizeHireDate]] と同じ仕組み。
 * ⚠ 入れられる画面が6つある（初期設定・マイプロフィール・マイページ・スタッフ画面・名簿・社員名簿）。
 *   組み立てを各コントローラに書くと片方だけ直して食い違うので、**入口をここ1つ**にしている。
 *   組み立ての決まりそのものは [[\App\Support\BirthDate]] が持つ。
 * ⚠ 入社年月日のミドルウェアと分けた理由＝2つの日付の決まりが違う（日を必ず選ぶ・無い日は寄せない）うえ、
 *   取り違え事故があった項目なので、同じ場所に混ぜて読み間違えないようにするため。
 *
 * ⚠ `birth_y` などが送られてきたときだけ働く＝送られてこない画面では何もしない（値を消さない）。
 */
class NormalizeBirthDate
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->has('birth_y') || $request->has('birth_m') || $request->has('birth_d')) {
            $request->merge([
                'birth_date' => BirthDate::compose(
                    $request->input('birth_y'),
                    $request->input('birth_m'),
                    $request->input('birth_d'),
                ),
            ]);
        }

        return $next($request);
    }
}
