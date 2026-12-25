<?php

namespace App\Providers;

use App\Auth\PersonUserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 案件を保存したらアサイン表を書き直してもらう係。1回の操作（リクエスト）につき1つ＝同じ案件はまとめて1回送る。
        $this->app->singleton(\App\Support\SheetWriteBack::class);
        // 案件の保存・Dの確定をカレンダーに反映する係（同じ理由で1回の操作につき1つ・2026-12-23）。
        $this->app->singleton(\App\Support\CalendarFollow::class);
        // 開催日・他拠点へのお願いの変更を知らせる係（同じ理由で1回の操作につき1つ・2026-12-25）。
        $this->app->singleton(\App\Support\ProjectChangeNotice::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // people 名簿用のユーザープロバイダを登録（config/auth.php で driver='person' を指定）。
        // テスト用アカウントのときだけ DB を見ずにログインできる（App\Support\TestAccounts）。
        Auth::provider('person', function ($app, array $config) {
            return new PersonUserProvider($app['hash'], $config['model']);
        });

        // 東京の「ECSが正」の日（2月以降）の案件を保存したら、すぐアサイン表のその箱を書き直してもらう
        // （2026-12-21 小沼さん「ECSでの更新は自動でアサイン表に転記してほしい」）。正本＝App\Support\SheetWriteBack。
        // ⚠ app/Models/Project.php には書かない（見張りはここで付ける）。
        \App\Support\SheetWriteBack::register();

        // ⚠ @json を差し替える（2026-08-31・本番でスタッフ画面が丸ごと止まった対策）。
        //   もとの @json は、文字コードが壊れたデータが1件でもあると**何も出さない**ので、
        //        window.ECS_RECRUIT_JOBS = ;
        //   という文法エラーの行になり、その画面のJavaScriptが丸ごと読み込めなくなる
        //   （案件一覧が空・タブもボタンも押せない・でも画面は普通に出るので気づけない）。
        //   差し替え後は壊れた文字を「�」に置き換えて、**必ず正しいJSONを出す**。
        //   正本＝App\Support\SafeJson。画面側は今までどおり @json と書けばよい。
        //   ⚠ この差し替えを消すと、また同じ止まり方が起きる。
        Blade::directive('json', function ($expression) {
            return "<?php echo \App\Support\SafeJson::forScript({$expression}); ?>";
        });
    }
}
