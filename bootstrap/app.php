<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // 外のシステム向けAPI（/api/v1/…・2026-12-02 第一弾＝イベント情報を読むだけ）。門は 'api.client'。
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // 権限4段階チェックを 'tier' という名前で使えるようにする（例：middleware('tier:employee')）。
        // 'onboarded' ＝ 初回ログインの初期設定がまだの人を初期設定ページへ誘導する。
        $middleware->alias([
            'tier' => \App\Http\Middleware\EnsureTier::class,
            'onboarded' => \App\Http\Middleware\EnsureOnboarded::class,
            // 'twofa' ＝ ログイン後、メールで届く確認コードを入れるまで業務画面へ進ませない。
            'twofa' => \App\Http\Middleware\EnsureTwoFactor::class,
            // 'api.client' ＝ 外のシステムの鍵（Bearer ecs_…）を確かめる。鍵はAdministratorコンソールで発行。
            'api.client' => \App\Http\Middleware\ApiClientToken::class,
            // 'trial.as' ＝ 社員がスタッフ側の画面を開いたら🧪お試しスタッフになりかわる（2026-12-17）。正本＝App\Support\TrialStaff。
            'trial.as' => \App\Http\Middleware\ActAsTrialStaff::class,
        ]);

        // ⚠ 表を「コピーして貼り付ける」欄だけは、前後の空白を勝手に落とさない（2026-08-31）。
        //   Laravel は既定で入力の前後の空白を削る。ふだんは親切な機能だが、
        //   スプレッドシートの**選んだ範囲の左端が空のセル**だと1行目がタブで始まるため、
        //   **1行目だけ**そのタブが消えて見出しの列が1つ左にずれる
        //   ＝ 氏名と日付の列が全部ずれて、**1人も読めない／別の人の日に入る**。
        //   エラーも出ないので気づけない。貼り付け欄は元の文字のまま受け取る。
        $middleware->trimStrings(except: ['paste', 'pasted']);

        // ⚠ アサイン表の自動受け取り（POST /sheet-sync）だけは、合言葉での確認に切り替える。
        //   理由＝叩くのは人のブラウザではなく**スプレッドシート側の仕掛け（GAS）**なので、
        //   画面から渡される「使い捨ての札（CSRFトークン）」を持っていない。
        //   代わりの門＝.env の ECS_SHEET_SYNC_TOKEN と一致するかどうか（SheetSyncController で確認）。
        //   ⚠ ここに他のURLを足さないこと。足した分だけ、外から叩ける入口が増える。
        $middleware->validateCsrfTokens(except: ['sheet-sync']);

        // 入社年月日は画面では「年・月・日の3つのプルダウン」で入れる（2026-09-03）。
        // 届いた3つを、これまでどおりの hire_date（Y-m-d）1本に組み立て直す。
        // ⚠ 入れられる画面が4つあるので、組み立てはここ1か所に集める（各画面に書き写すと食い違う）。
        $middleware->web(append: [
            \App\Http\Middleware\NormalizeHireDate::class,
            // 生年月日も同じく3つのプルダウン → birth_date 1本に組み立て直す（2026-12-09 小沼さん）。
            // ⚠ 入社年月日とは決まりが違う（日を必ず選ぶ・無い日はエラー）ので、別のミドルウェアにしてある。
            \App\Http\Middleware\NormalizeBirthDate::class,
            // ログイン中の画面はブラウザに写しを取らせない（2026-10-15 FBシートNo.24・25＝古い画面・別の人の画面が一瞬見えた）。
            \App\Http\Middleware\NoStoreWhenSignedIn::class,
            // 退職にした人は、ログイン中でもその場でログアウトさせる（2026-10-16 baba要望）。
            \App\Http\Middleware\LogoutRetired::class,
            // アサインの変更を、保存が終わったところでまとめて編集履歴に書く（2026-11-25 小沼さん）。
            \App\Http\Middleware\RecordAssignmentHistory::class,
            // 見るだけ専用の共有アカウント（Claude用）の書き込みを全部ことわる（2026-12-04 小沼さん・案A）。
            \App\Http\Middleware\BlockReadOnlyWrites::class,
            // 保存を断られた（入力チェックで戻された）を見張る（2026-12-14）。正本＝App\Support\ErrorWatch
            \App\Http\Middleware\RecordRejectedSaves::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // ⚠ 画面から裏で送る保存（fetch）は、失敗したときも**必ずJSONで返す**（2026-09-03）。
        //   これが 'api/*' だけだったため、入力の不備でエラーになっても
        //   **ログイン画面へのリダイレクト（302）**が返っていた。
        //   fetch から見ると 302 は「成功」に見える＝**保存できていないのに「保存しました」と出る**。
        //   D決めの都度保存・メモがまさにこれに当たるので、
        //   Accept: application/json（＝裏での保存）のときはJSONで返す。
        //   ⚠ ふつうの画面のフォーム送信は今までどおり（前のページへ戻ってエラー文を出す）。
        // サーバーのエラー（500）を見張ってチャットワークへ（2026-12-14 小沼さん）。正本＝App\Support\ErrorWatch
        // ⚠ 404・権限・入力ちがい・期限切れは知らせない（ErrorWatch::shouldWatch）。ログへの記録はこれまでどおり。
        $exceptions->report(function (\Throwable $e) {
            \App\Support\ErrorWatch::server($e);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
