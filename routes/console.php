<?php

use App\Support\CountDeadlineReminderService;
use App\Support\PaperStockAlert;
use App\Support\SheetSyncNotice;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 手動でも動かせるコマンド（テスト・確認用）: php artisan reminder:count-deadline {dry|test|live}
Artisan::command('reminder:count-deadline {mode=dry}', function (string $mode) {
    $r = (new CountDeadlineReminderService())->run($mode);
    $this->info(($r['title'] ?? '') . ' / 対象' . ($r['hit'] ?? 0) . '件');
})->purpose('人数確定リマインドを実行（dry=件数確認 / test / live）');

// 人数確定リマインド：⛔ **自動送信はしない**（2026-09-15 baba「一旦やめたい」）。
//
// ⚠ もともと平日の毎朝9時に本番送信する設定だった（GAS版と同じ運用のつもりで入れた）。
//   ところが本番にチャットワークのトークンが入っていなかったため、**一度も飛んでいなかった**。
//   2026-09-15 にトークンを入れた時点で、翌朝いきなり**41件ぶん**のメッセージと
//   Dへのタスクが飛ぶ状態になっていたので、自動をやめて**画面から押したときだけ**にした。
//
// 送るときは 左メニュー「人数確定リマインド」→「② テスト送信」で中身を確かめてから
// 「③ 本番送信」。⚠ 送信済みのものは二度送らない仕組みがあるので、押しすぎても重複しない。
//
// ⚠ 自動に戻すときは、下の3行のコメントを外すだけ。ただし戻す前に必ず
//   「② テスト送信」で件数と中身を確かめること（いきなり全員に飛ぶ）。
// Schedule::call(function () {
//     (new CountDeadlineReminderService())->run('live');
// })->weekdays()->at('09:00')->timezone('Asia/Tokyo')->name('count-deadline-reminder');
//
// ✅ 2026-12-09 小沼さん決定＝**平日10時に自動で送る**（人数確定・収支未入力の2つ）。
//   ⚠ ただし設定画面の「自動で送る」スイッチが入っているときだけ（既定＝切）。正本＝App\Support\AutoReminders。
//   スイッチを入れた瞬間、2週間前を過ぎてたまっている人数確定の案件は「送ったことに」なる（一気に飛ばない）。
Schedule::call(fn () => (new CountDeadlineReminderService())->run('live'))
    ->weekdays()->at(\App\Support\AutoReminders::AT)->timezone('Asia/Tokyo')
    ->when(fn () => \App\Support\AutoReminders::shouldRunToday())
    ->name('count-deadline-reminder');
Schedule::call(fn () => (new \App\Support\FinanceReminderService())->run('live'))
    ->weekdays()->at(\App\Support\AutoReminders::AT)->timezone('Asia/Tokyo')
    ->when(fn () => \App\Support\AutoReminders::shouldRunToday())
    ->name('finance-reminder');

// ──────────────────────────────────────────────────────────────────────
// アサイン表の自動取り込みの見張り（2026-09-15 baba要望）。
//
// ⚠ **これが本命。** 毎朝の取り込みは GAS（スプレッドシート側の仕掛け）が動かしていて、
//   GASが止まっても失敗の知らせは「作った人の個人メール」にしか届かない。
//   ＝作った人が休み・異動・退職すると、**誰も気づかないまま止まり続ける**。
//   届いたときの報告（POST /sheet-sync の kind=report）だけでは、
//   GASが丸ごと止まった日は「何も来ない」だけなので気づけない。
//   そこで ECS 側から「今朝のぶんが届いていない」を見張って、チャットワークに出す。
//
// ⚠ 平日だけ見る（土日はアサイン表を触らないので、毎週2回の空振りを出さない）。
// ⚠ 実際に動くのは、サーバーで `php artisan schedule:work`（またはcron）が
//    走っているときだけ。ローカルの `php artisan serve` では動かない。
// 手動でも試せる： php artisan sheet-sync:watch
Artisan::command('sheet-sync:watch', function () {
    if (SheetSyncNotice::receivedToday()) {
        $this->info('今朝のアサイン表は届いています。');

        return;
    }

    $sent = SheetSyncNotice::missingWarning(SheetSyncNotice::lastReceivedAt());
    $this->warn('今朝のアサイン表が届いていません。'
        .($sent ? 'チャットワークに知らせました。' : 'チャットワークの設定が無いので知らせていません。'));
})->purpose('今朝アサイン表が届いたかを見て、届いていなければチャットワークに知らせる');

Schedule::call(function () {
    if (! SheetSyncNotice::receivedToday()) {
        SheetSyncNotice::missingWarning(SheetSyncNotice::lastReceivedAt());
    }
})->weekdays()->at(SheetSyncNotice::EXPECTED_BY)->timezone('Asia/Tokyo')->name('sheet-sync-watch');

// ──────────────────────────────────────────────────────────────────────
// 謎解きの紙が120部を切ったらチャットワークへ（2026-10-15 baba要望）。正本＝App\Support\PaperStockAlert。
// ⚠ 切った時に1回だけ（毎朝見るが、同じものは二度送らない）。入庫して120部以上に戻ったら、また切ったときに送る。
// ⚠ 在庫が減るのは開催日を過ぎたとき＝毎朝1回見れば足りる。土日の開催ぶんは月曜の朝に届く。
// 手動でも試せる： php artisan paper-stock:alert
Artisan::command('paper-stock:alert', function () {
    $r = PaperStockAlert::run();
    if (! $r['low']) {
        $this->info('新しく120部を切ったものはありません。');

        return;
    }
    $this->warn(implode("\n", $r['low']));
    $this->info($r['sent'] ? 'チャットワークに知らせました。' : 'チャットワークの設定が無いので知らせていません（次の朝にもう一度見ます）。');
})->purpose('謎解きの紙が120部を切ったら、チャットワークに1回だけ知らせる');

Schedule::call(fn () => PaperStockAlert::run())
    ->weekdays()->at('09:00')->timezone('Asia/Tokyo')->name('paper-stock-alert');

// 新しい案件の「今日のまとめ」（2026-12-21 小沼さん）。「新しい案件（全部）」の部屋を決めたときだけ、通常案件がたまる。0件なら送らない。正本＝NewProjectNotice::sendDigest
Schedule::call(fn () => \App\Support\NewProjectNotice::sendDigest())
    ->dailyAt('18:00')->timezone('Asia/Tokyo')->name('new-project-digest');

// エントリー締切の当日の朝（2026-12-22 小沼さん・マイページの通知設定「エントリー（応募）の締切が近いとき」）。
// 今日が締切（追加案件の公開日＋3日）で、まだ人が足りない案件を、スイッチをオンにした D へ ECS連絡の部屋で知らせる。
// だれもオンでなければ送らない・同じ日に2回は送らない。正本＝App\Support\EntryDeadlineNotice。
Schedule::call(fn () => \App\Support\EntryDeadlineNotice::run())
    ->dailyAt('09:00')->timezone('Asia/Tokyo')->name('entry-deadline-notice');

// 新人スタッフの初回フォロー所感のお願い（F-014・2026-12-23 小沼さん）。毎朝9時、昨日が開催日で新人スタッフが初めて入った案件ごとに、
// ECS連絡の部屋へ「様子を教えてください」＋入力画面のURLを送る（To＝その案件のD。Dがいなければ To なし）。同じ案件には1回だけ。
// 正本＝App\Support\FirstFollow::sendRequests。
Schedule::call(fn () => \App\Support\FirstFollow::sendRequests())
    ->dailyAt('09:00')->timezone('Asia/Tokyo')->name('first-follow-request');

// ──────────────────────────────────────────────────────────────────────
// SFの商談を読んで受信箱に入れる（2026-11-20 MTG決定＝ECSが5〜10分おきに自動で読みに行く）。正本＝App\Support\SfPull。
// ⚠ 受信箱に入れるだけ＝案件は作らない。鍵（SF_URL ほか）が入るまでは何もしないで終わる。
// ⚠ 5分おき＝前に読んだ後に変わった商談だけ。明け方に1回だけ全部読み直す
//   （商品の明細だけ変えたときなど、商談の「変わった時刻」が動かない取りこぼしを拾うため）。
// 手動でも試せる： php artisan ecs:sf-pull （全部読み直す＝ --all）
Schedule::command('ecs:sf-pull')->everyFiveMinutes()->withoutOverlapping(10)->name('sf-pull');
Schedule::command('ecs:sf-pull --all')->dailyAt('05:00')->timezone('Asia/Tokyo')->withoutOverlapping(30)->name('sf-pull-all');

// ──────────────────────────────────────────────────────────────────────
// 車・音響：Googleの車・機材カレンダー → ECS（2026-12-03 小沼さん ①）。正本＝App\Support\GearCalendars::writeBackDaily。
// 今日以降の、カレンダーとつながっている案件の「移動」「音響」を、予定に載っている号機名（「IKUSAカー1号・3号」など）に書き換える。
// ⚠ 鍵＝その案件の予定を登録した人（project_calendar_events.registered_by）。連携が無い・切れていれば飛ばす。
// ⚠ 0台なら書かない・同じ値なら何もしない。履歴は「カレンダーから」。保存のフックは通さない（あとで足す②が送り返さないように）。
// 手動でも試せる： php artisan gear:write-back
Artisan::command('gear:write-back', function () {
    $r = \App\Support\GearCalendars::writeBackDaily();
    $this->info('案件'.$r['projects'].'件を見て、'.$r['written'].'か所を書き換えました（飛ばした'.$r['skipped'].'件・失敗'.$r['errors'].'件）。');
})->purpose('車・機材カレンダーに載っている号機名で、今日以降の案件の移動・音響を書き換える');

Schedule::call(fn () => \App\Support\GearCalendars::writeBackDaily())
    ->name('gear-write-back')->dailyAt('06:30')->timezone('Asia/Tokyo')->withoutOverlapping(30);
