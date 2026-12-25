<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActiveBonusController;
use App\Http\Controllers\AdminConsoleController;
use App\Http\Controllers\AssignBoardController;
use App\Http\Controllers\AssignDashboardController;
use App\Http\Controllers\AssignDetailController;
use App\Http\Controllers\AssignDirectorController;
use App\Http\Controllers\AssignHistoryController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AssignPublishController;
use App\Http\Controllers\AssignSheetController;
use App\Http\Controllers\AssignWishlistController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvailabilityImportController;
use App\Http\Controllers\BroadcastListController;
use App\Http\Controllers\CountDeadlineReminderController;
use App\Http\Controllers\DangerDayFeedController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\EmployeeAvailabilityController;
use App\Http\Controllers\EntryFeedController;
use App\Http\Controllers\ExperienceController;
use App\Http\Controllers\FinanceListController;
use App\Http\Controllers\FinanceReminderController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\MasterImportController;
use App\Http\Controllers\MonthAutoAssignController;
use App\Http\Controllers\MyPageController;
use App\Http\Controllers\MyPageFinanceController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OtpController;
use App\Http\Controllers\PaperStockController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PastProjectImportController;
use App\Http\Controllers\EntryCheckController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PersonImportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectHistoryController;
use App\Http\Controllers\ProjectsAggController;
use App\Http\Controllers\RoleRequirementImportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SheetSyncController;
use App\Http\Controllers\StaffPortalController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\WeekStartController;
use Illuminate\Support\Facades\Route;

// ── ログイン（Laravel Fortify を利用・照合先は people 名簿）──
// トップページ＝ログイン画面。未ログインでの保護画面アクセスもここへ戻る（name='login'）。
Route::get('/', [AuthController::class, 'showLogin'])->name('login');
// ※ POST /login（ログイン実行）・POST /logout は Fortify が登録する。
//   照合の中身（people 照合・active チェック・テストログイン）は FortifyServiceProvider を参照。
// ── パスワード再設定（お忘れの方）＝ログイン前（ゲスト）──
//   独自実装。メールで再設定リンクを送る（2段階認証のメールコードと同じ SES 基盤）。
//   送信・保存は total 総当たり対策で軽く throttle をかける。
Route::get('/forgot-password', [PasswordResetController::class, 'showRequestForm'])->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:6,1')->name('password.email');
Route::get('/reset-password', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1')->name('password.update');

// ── アサイン表の自動受け取り（毎朝スプレッドシートから届く）──
//   人ではなく機械（スプレッドシート側の仕掛け＝GAS）が叩くので、**ログインの門の外側**に置く。
//   ⚠ 代わりの門＝合言葉（.env の ECS_SHEET_SYNC_TOKEN）。合言葉を決めていなければ
//     入口そのものが閉じる（書き忘れが事故にならないように）。
//   ⚠ できるのは「受信箱に置くこと」だけ。案件・アサインは書き換わらない
//     （反映は人が「アサイン表の取込」の画面で押したときだけ）。
//   ⚠ 総当たりを防ぐため、回数の上限をかける（1分に20回まで）。
Route::post('/sheet-sync', [SheetSyncController::class, 'receive'])->middleware('throttle:20,1');

// ── 危険日の一覧を機械（GAS）に渡す口（2026-09-16 baba要望）──
//   GASがこれを読んで、イベプラのGoogleカレンダーに「危険日」の予定を入れる。
//   ⚠ 門はアサイン表と**同じ合言葉**（ECS_SHEET_SYNC_TOKEN）。決めていなければ閉じたまま。
//   ⚠ **GET＝見るだけ**。ECSは何も書き換えないし、カレンダーにも触らない
//     （Googleの鍵はECSに持たせない。GASは onuma@ikusa.co.jp 自身として動くので鍵が要らない）。
Route::get('/danger-days', [DangerDayFeedController::class, 'index'])->middleware('throttle:20,1');

// ── 2段階認証（メールでコード）の入力ページ ──
//   auth は必要だが twofa/onboarded は付けない（ここへ戻し続ける無限ループを防ぐ）。
Route::middleware('auth')->group(function () {
    Route::get('/otp', [OtpController::class, 'show'])->name('otp.challenge');
    Route::post('/otp', [OtpController::class, 'verify']);
    Route::post('/otp/resend', [OtpController::class, 'resend']);

    // 「この端末の記憶を解除する」（マイページ／スタッフ画面のボタンから）。
    // ⚠ ここは twofa を付けない。おぼえた端末を自分で切り離すための道なので、
    //   コードを入れないと押せない、では本末転倒になる。
    Route::post('/device/forget', [OtpController::class, 'forgetDevice'])->name('device.forget');
});

// ── 初回ログインの初期設定（パスワード設定＋プロフィール入力）──
//   auth と twofa は必要だが onboarded は付けない（ここへ戻し続ける無限ループを防ぐ）。
//   2段階認証（メールコード）は初期設定より先に通す。
Route::middleware(['auth', 'twofa'])->group(function () {
    Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding');
    Route::post('/onboarding', [OnboardingController::class, 'complete']);
});

// ── ログイン済みなら誰でも見られる区画（スタッフ本人＋社員）──
Route::middleware(['auth', 'twofa', 'onboarded'])->group(function () {
    // スタッフ画面（サイドバー無しの独自レイアウト）。スタッフ本人が使う・社員も閲覧できる。
    // 🧪社員が開いたら、お試しスタッフになりかわる（2026-12-17・正本＝App\Support\TrialStaff）。スタッフ側の画面にだけ付ける。
    Route::middleware('trial.as')->group(function () {
    Route::get('/staff-portal', [StaffPortalController::class, 'index']);
    // 設定タブの「自分の情報」をDB(people)へ本物保存（AJAX・本人分のみ）。
    Route::post('/staff-portal/profile', [StaffPortalController::class, 'saveProfile']);
    Route::post('/staff-portal/skills', [StaffPortalController::class, 'savePositions']);
    // 稼働希望カレンダー（その月の希望）をDB(shift_preferences)へ本物保存。
    Route::post('/staff-portal/availability', [StaffPortalController::class, 'saveAvailability']);
    // 案件へのエントリー（応募＋一言コメント）をDB(applications)へ本物保存。
    Route::post('/staff-portal/entry', [StaffPortalController::class, 'saveEntry']);
    // 連日イベントの全日程にまとめてエントリー（2026-10-16）。
    Route::post('/staff-portal/entry-series', [StaffPortalController::class, 'saveSeriesEntry']);
    // スタッフ本人の請求書（第1歩・下書き・2026-12-09 小沼さん）。いつもログインしている本人の分だけ（URLに人のIDを持たせない）。
    // 立替の写真は本人か社員以上だけ（門は StaffInvoiceController::photo の中）。
    Route::get('/staff/invoice', [\App\Http\Controllers\StaffInvoiceController::class, 'index']);
    Route::post('/staff/invoice/travel', [\App\Http\Controllers\StaffInvoiceController::class, 'saveTravel']);
    // CSV でまとめて入れる（交通費・手当）：ひな形のダウンロード／読み込み（2026-12-15 小沼さん）。正本＝StaffInvoiceCsv。
    Route::get('/staff/invoice/csv', [\App\Http\Controllers\StaffInvoiceController::class, 'csvTemplate']);
    Route::post('/staff/invoice/csv', [\App\Http\Controllers\StaffInvoiceController::class, 'csvImport']);
    Route::post('/staff/invoice/absence', [\App\Http\Controllers\StaffInvoiceController::class, 'absence']);
    Route::post('/staff/invoice/late', [\App\Http\Controllers\StaffInvoiceController::class, 'late']);
    Route::post('/staff/invoice/expense', [\App\Http\Controllers\StaffInvoiceController::class, 'addExpense']);
    Route::post('/staff/invoice/expense/{id}/delete', [\App\Http\Controllers\StaffInvoiceController::class, 'deleteExpense'])->whereNumber('id');
    // 第2歩（2026-12-09 小沼さん）：PDF・提出・請求元と振込先の登録（本人だけ。見るだけ専用アカウントは中で 403）。
    Route::get('/staff/invoice/pdf', [\App\Http\Controllers\StaffInvoiceController::class, 'pdf']);
    Route::post('/staff/invoice/submit', [\App\Http\Controllers\StaffInvoiceController::class, 'submit']);
    Route::get('/staff/invoice/profile', [\App\Http\Controllers\StaffInvoiceController::class, 'profile']);
    Route::post('/staff/invoice/profile', [\App\Http\Controllers\StaffInvoiceController::class, 'saveProfile']);
    // 自分で足す品目（常勤のぶんなど・2026-12-09 小沼さん）。
    Route::post('/staff/invoice/item', [\App\Http\Controllers\StaffInvoiceController::class, 'saveItem']);
    Route::post('/staff/invoice/timesheet', [\App\Http\Controllers\StaffInvoiceController::class, 'timesheet']);
    Route::post('/staff/invoice/timesheet/save', [\App\Http\Controllers\StaffInvoiceController::class, 'saveTimesheet']);   // 出勤簿から ⑤ に入れる（勤務時間＋通勤交通費・2026-12-15）   // 出勤簿を読み取るだけ（保存しない・2026-12-15）
    Route::post('/staff/invoice/item/{id}/delete', [\App\Http\Controllers\StaffInvoiceController::class, 'deleteItem'])->whereNumber('id');
    });   // ← お試しスタッフになりかわる区画ここまで
    // 立替の写真は区画の外（社員が本物のスタッフの写真を見る入口でもある・なりかわらない）。
    Route::get('/staff/invoice/photo/{id}', [\App\Http\Controllers\StaffInvoiceController::class, 'photo'])->whereNumber('id');
    // サイズ一覧（靴・服・身長だけ・2026-11-02）。社員以上＋チェックされたスタッフ。
    // ⚠ tier を付けない＝スタッフも通す。門は SizeListController::canView の1か所。
    Route::get('/sizes', [\App\Http\Controllers\SizeListController::class, 'index']);
    // 日付→その日の案件→入っている人（ポジション・サイズ）を返す（2026-11-04）。門は day() の中＝一覧と同じ。
    Route::get('/sizes/day', [\App\Http\Controllers\SizeListController::class, 'day']);
    // 常勤のスタッフにサイズ一覧を見せる／見せない（社員以上・つど付け外し・2026-11-02）。門は grant() の中。
    Route::post('/sizes/grant', [\App\Http\Controllers\SizeListController::class, 'grant']);
    // 使い方ガイド（社内向け・全役割）。サイドバー（社員以上）から開く。
    // ⚠ 社員以上だけ（2026-09-07）。中身が「社員側の全画面の使い方」なので、スタッフには出さない。
    //   スタッフ向けは下の /guide-staff（こちらは誰でも開ける）。
    Route::view('/guide', 'guide')->middleware('tier:employee')->name('guide');
    // 使い方ガイド（スタッフ向け）。スタッフ画面から開く＝スタッフがやることだけに絞った内容。
    Route::view('/guide-staff', 'guide_staff')->name('guide.staff');

    // 画面の色（テーマ）を本人が選ぶ（2026-09-09 baba要望）。社員もスタッフも使う。
    // ⚠ 変えられるのは自分のぶんだけ（人のIDを受け取らない）。選択肢の正本＝App\Support\Themes。
    Route::post('/theme', [ThemeController::class, 'save'])->name('theme.save');

    // カレンダーの「週のはじまり」を本人が選ぶ（2026-09-15 baba要望）。画面の色と同じ作り。
    // ⚠ 選択肢の正本＝App\Support\WeekStart。並べ替えの計算も必ずそこを通す。
    Route::post('/week-start', [WeekStartController::class, 'save'])->name('week-start.save');

    // 本人のパスワード変更（初回ログイン後などに自分で変える）。
    Route::get('/password', [PasswordController::class, 'edit']);
    Route::post('/password', [PasswordController::class, 'update']);

    // 本人のプロフィール入力・編集（旧・新規登録の項目を本人が埋める）。
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // マイページのカードから「本人の申告6項目」だけを保存する（2026-08-31）。
    // ⚠ /profile へ送ると氏名や身長まで空で上書きされるので、入口を分けている。
    Route::post('/profile/extras', [ProfileController::class, 'updateExtras'])->name('profile.extras');
    // マイページから「氏名・所属・身長など」だけを保存する（2026-09-01 baba要望）。
    // ⚠ /profile へ送ると、その画面に出していない欄（スタッフの一言アピール等）まで
    //   空で上書きされる。だから入口を分けている。
    Route::post('/profile/basic', [ProfileController::class, 'updateBasic'])->name('profile.basic');
});

// ══════════════════════════════════════════════════════════════════
// ここから下は「社員以上」だけ（スタッフは入れない＝自分のスタッフ画面へ戻される）。
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'twofa', 'onboarded', 'tier:employee'])->group(function () {

    // 🧪お試しスタッフの記録をぜんぶ消す（スタッフ画面の上の「🧹」ボタン・2026-12-17 小沼さん）。社員以上だけ。正本＝App\Support\TrialStaff
    Route::post('/staff-trial/reset', [\App\Http\Controllers\StaffTrialController::class, 'reset']);
    // 🧪お試しで見る拠点を選ぶ（知らせの「拠点」欄・2026-12-18 小沼さん「東京の画面しか見れない」）。空＝自分の拠点に戻す。
    Route::post('/staff-trial/office', [\App\Http\Controllers\StaffTrialController::class, 'office']);

    // 社員側の画面（Blade化済み）
    // ダッシュボードは DB（projects テーブル）から読む。KPI・危険日カレンダーが本物の案件で動く。
    Route::get('/dashboard', [DashboardController::class, 'index']);
    // 集計ダッシュボード＝イベント数（拠点別/オンライン・リアル）・メンバー別/部署別の出勤数を月/四半期/年で集計（baba 2026-07-24）。
    Route::get('/stats', [StatsController::class, 'index']);
    // 集計ダッシュボードのCSV出力（1枚に全情報・画面と同じ並び。画面と同じ期間・表示範囲）。
    Route::get('/stats/export.csv', [StatsController::class, 'exportCsv']);
    // アクティブスタッフ増加計画＝「あと1回でボーナスが付く人」を出して、優先アサインの判断に使う（baba 2026-09-17）。
    // 計算の正本は App\Support\ActiveBonus。金額が出るので社員以上だけ（スタッフには自分の回数だけ見せる）。
    Route::get('/active-bonus', [ActiveBonusController::class, 'index']);
    // 決まりの設定（階層・1回の時間・タイミー費用・スタッフに見せるか）。
    // ⚠ 2026-09-18 に共通設定からこの画面へ移した（baba要望）。保存先のキーは変えていない。
    Route::post('/active-bonus/settings', [ActiveBonusController::class, 'saveSettings']);
    // 案件一覧は DB（projects テーブル）から読む。Controller が cases.js と同じ形に整える。
    Route::get('/projects', [ProjectController::class, 'index']);
    // 案件登録／編集フォーム。?project=<案件ID> が来たら既存案件を読み、各欄に埋めて開く。
    Route::get('/project-form', [ProjectController::class, 'form']);
    // 案件登録フォームの保存先（IDが来れば上書き更新、無ければ新規作成）。
    Route::post('/project-form', [ProjectController::class, 'store']);
    // 新しく登録する前に、同じ日・同じ会社の案件がもう無いかを見る（読むだけ・🐞#21・2026-12-25）
    Route::get('/project-form/duplicates', [ProjectController::class, 'duplicates']);
    // アサイン表からコピーした1案件ぶんを読んで、フォームの各欄に流し込む値を返す（登録はしない）。
    // ⚠ 読み取りは一括取込と同じ部品を使うので、置き場所も PastProjectImportController のまま。
    Route::post('/project-form/paste', [PastProjectImportController::class, 'pasteOne']);
    // 案件一覧の詳細から、ケータリングの種類・メモだけを保存する（公開ボードの時間保存と同じ方式）。
    Route::post('/projects/catering', [ProjectController::class, 'saveCatering']);
    // 案件一覧の詳細セル（D/SD/物品/移動/音響/準備チェック/備考）を保存する。
    // 備考はアサイン系の画面（日別ボード・案件別アサイン・ピックアップ）からもここへ保存する（入口を1か所に寄せている）。
    Route::post('/projects/cells', [ProjectController::class, 'saveCells']);
    // すでにある本番の案件どうしを「連日イベント」として結ぶ／外す（2026-11-12 小沼さん）。
    Route::post('/projects/series-link', [ProjectController::class, 'linkSeries']);
    // 手動アーカイブ（隠す／戻す）を保存する。
    Route::post('/projects/archive', [ProjectController::class, 'setArchive']);
    // キャンセルの切り替え（2026-08-26）。記録は消さず、実施形態の表示を「キャンセル」にして
    // イベント数・アサイン系の画面・スタッフ画面から外す。
    Route::post('/projects/cancel', [ProjectController::class, 'setCancelled']);
    // 巻き取ってもらった案件に「自拠点からも人を出す」（2026-09-30 baba要望）。付けると登録拠点の日別ボードにも出る。
    Route::post('/projects/origin-helps', [ProjectController::class, 'setOriginHelps'])->middleware('tier:manager');
    // 案件の削除（キャンセルになった案件を消す）。案件の削除＝社員以上でOK（baba 2026-07-14）。関連アサインも一緒に消す。
    Route::post('/projects/{id}/delete', [ProjectController::class, 'destroy']);
    // 日別ボードの「🗑 まとめて削除」（2026-10-05 baba要望・IDのずれでダブった案件の片づけ用）。
    // ⚠ Administratorだけ＋共通設定のスイッチが入っているときだけ（正本＝App\Support\BoardBulkDelete）。
    Route::post('/projects/bulk-delete', [ProjectController::class, 'bulkDestroy'])->middleware('tier:admin');
    // 案件の編集履歴（先-1・2026-08-18）。誰がいつ何を何に変えたかを見るだけの画面。
    Route::get('/project-history', [ProjectHistoryController::class, 'index']);
    // 人の情報の編集履歴（編集履歴の3つめのタブ・2026-12-17 小沼さん）。プロフィールの更新を1枚で見る。
    Route::get('/person-history', [\App\Http\Controllers\PersonHistoryController::class, 'index']);
    Route::get('/project-import', function () {
        return view('project_import');
    });
    // CSV一括取込の保存先（記入済みCSVを読んで projects に複数登録）。
    Route::post('/project-import', [ProjectController::class, 'import']);
    // 名簿（people）のCSV一括取込。アカウント作成に準じるため「管理者以上」に限定。
    Route::get('/person-import', [PersonImportController::class, 'show'])->middleware('tier:manager');
    Route::post('/person-import', [PersonImportController::class, 'import'])->middleware('tier:manager');
    // 名簿にいる人へ、フォームで集めたメールをまとめて付けてログイン案内を送る（2026-12-10）。権限は名簿取込と同じ。
    Route::get('/people-email-bulk', [\App\Http\Controllers\PeopleEmailBulkController::class, 'show'])->middleware('tier:manager');
    Route::get('/people-email-bulk/csv', [\App\Http\Controllers\PeopleEmailBulkController::class, 'csv'])->middleware('tier:manager');
    Route::post('/people-email-bulk/preview',[\App\Http\Controllers\PeopleEmailBulkController::class, 'preview'])->middleware('tier:manager');
    Route::post('/people-email-bulk', [\App\Http\Controllers\PeopleEmailBulkController::class, 'run'])->middleware('tier:manager');

    // CSV一括取込。サイドバーは「CSV一括取込」1項目→ハブ(/imports)から各取込へ。名簿取込と同じく管理者以上のみ。
    Route::get('/imports', [MasterImportController::class, 'hub'])->middleware('tier:manager');
    Route::get('/content-import', [MasterImportController::class, 'showContent'])->middleware('tier:manager');
    Route::post('/content-import', [MasterImportController::class, 'importContent'])->middleware('tier:manager');
    // 過去案件の取込（2026-08-24 baba要望）。これからの案件を入れる /project-import とは別画面。
    // 違い＝D／MC／OP／スタッフの列からアサインも「確定」で入れ、案件は確定・公開済みにする。
    Route::get('/past-import', [PastProjectImportController::class, 'show'])->middleware('tier:manager');
    Route::post('/past-import/preview', [PastProjectImportController::class, 'preview'])->middleware('tier:manager');
    // ECSにあるのにアサイン表に無い案件（JSON・2026-12-07）。朝チェックが読んで表の空き箱に書く。門は下見と同じ。
    Route::get('/past-import/ecs-only', [PastProjectImportController::class, 'ecsOnly'])->middleware('tier:manager');
    // ECSの値を表に書き戻す欄（いまは移動車両だけ・2026-12-16）。朝チェックが読んで表に書く。
    Route::get('/past-import/ecs-to-sheet', [PastProjectImportController::class, 'ecsToSheet'])->middleware('tier:manager');
    Route::post('/past-import', [PastProjectImportController::class, 'import'])->middleware('tier:manager');
    // エントリーの点検（2026-10-02 baba）。取込でIDがずれ、エントリーが別の案件を指していないか。見るだけ。
    Route::get('/entry-check', [EntryCheckController::class, 'index'])->middleware('tier:manager');
    // エントリーを別の案件へ移す（2026-11-09 小沼さん）。取込で案件の中身が入れ替わったときのあと片づけ。
    Route::get('/entry-move', [\App\Http\Controllers\EntryMoveController::class, 'show'])->middleware('tier:manager');
    Route::post('/entry-move', [\App\Http\Controllers\EntryMoveController::class, 'move'])->middleware('tier:manager');
    // 社員の出勤可能日のまとめて取込（2026-08-31 baba要望）。月別シートをそのまま流し込む。
    // ⚠ 必ずプレビューを見せてから保存する（誰の何日がどう入るかを見てから確定）。
    Route::get('/availability-import', [AvailabilityImportController::class, 'show'])->middleware('tier:manager');
    Route::post('/availability-import/preview', [AvailabilityImportController::class, 'preview'])->middleware('tier:manager');
    Route::post('/availability-import', [AvailabilityImportController::class, 'import'])->middleware('tier:manager');
    // 必要アサイン人数リストの取込（2026-09-07 baba要望）。それまで artisan コマンドしか入口が無く、
    // リストが更新されても小沼さんご自身では反映できなかった。
    // ⚠ 必ずプレビューを見せてから保存する（どのコンテンツの必要人数が入れ替わるかを見てから確定）。
    // アサイン表の受信箱（毎朝届いた中身を見て、変わったところだけ反映する）。2026-09-10 baba要望。
    // ⚠ 取込と同じ「管理者以上」。届いた中身をECSへ反映する入口なので、見るだけの人には出さない。
    Route::get('/sheet-inbox', [SheetSyncController::class, 'inbox'])->middleware('tier:manager');
    // 差分チェック（2026-12-17 小沼さん）。受信箱の差分を A〜F の表で見て、チェックしたものをその場で取り込む。
    // ⚠ 取込と同じ「管理者以上」。正本＝App\Support\SheetDiffCheck（下見・取込は既存の取込をそのまま呼ぶ）。
    Route::get('/diff-check', [\App\Http\Controllers\DiffCheckController::class, 'index'])->middleware('tier:manager');
    Route::get('/diff-check/month', [\App\Http\Controllers\DiffCheckController::class, 'month'])->middleware('tier:manager');
    Route::get('/diff-check/status', [\App\Http\Controllers\DiffCheckController::class, 'status'])->middleware('tier:manager');
    Route::post('/diff-check/refresh', [\App\Http\Controllers\DiffCheckController::class, 'refresh'])->middleware(['tier:manager', 'throttle:10,1']);
    Route::post('/diff-check/import', [\App\Http\Controllers\DiffCheckController::class, 'import'])->middleware('tier:manager');

    Route::get('/role-requirement-import', [RoleRequirementImportController::class, 'show'])->middleware('tier:manager');
    Route::post('/role-requirement-import/preview', [RoleRequirementImportController::class, 'preview'])->middleware('tier:manager');
    Route::post('/role-requirement-import', [RoleRequirementImportController::class, 'import'])->middleware('tier:manager');
    // アカウント発行（1人ずつ）。最初はCSV一括、以降はここで発行。作成＝管理者以上。
    Route::get('/account-new', [AccountController::class, 'create'])->middleware('tier:manager');
    Route::post('/account-new', [AccountController::class, 'store'])->middleware('tier:manager');
    // Administrator専用コンソール（権限変更などを集約）。全権のみ＝tier:admin。
    Route::get('/admin-console', [AdminConsoleController::class, 'index'])->middleware('tier:admin');
    Route::get('/admin-console/people.csv', [AdminConsoleController::class, 'exportPeopleCsv'])->middleware('tier:admin');   // 名簿のCSV（2026-12-02）
    Route::post('/admin-console/permission', [AdminConsoleController::class, 'updatePermission'])->middleware('tier:admin');
    Route::post('/admin-console/staff-to-employee', [AdminConsoleController::class, 'staffToEmployee'])->middleware('tier:admin');   // スタッフ→社員（内定者の入社・2026-12-17）
    // イベプラの「社員」をまとめて管理者に（2026-12-02 小沼さん）。上げるだけ・下げない。
    Route::post('/admin-console/permission/promote-evepla', [AdminConsoleController::class, 'promoteEvepla'])->middleware('tier:admin');
    // お知らせメールの一斉送信（2026-10-22・Basic認証の共通パスワードを配るため）。送り先の確認→小分けに送信。
    Route::post('/admin-console/broadcast/preview', [AdminConsoleController::class, 'broadcastPreview'])->middleware('tier:admin');
    Route::post('/admin-console/broadcast/send', [AdminConsoleController::class, 'broadcastSend'])->middleware('tier:admin');
    // 外のシステムに渡すAPIの鍵（2026-12-02 API第一弾）。発行・停止はAdministratorだけ。
    Route::post('/admin-console/api-clients', [\App\Http\Controllers\ApiClientController::class, 'store'])->middleware('tier:admin');
    Route::post('/admin-console/api-clients/{client}/revoke', [\App\Http\Controllers\ApiClientController::class, 'revoke'])->middleware('tier:admin');
    // 人の「退職にする／在籍に戻す」と「削除」。どちらも Administrator のみ（権限4段階の決まり）。
    // ⚠ 辞めた人は「退職にする」（在籍を外す）。削除は間違い登録・テストで作った人の片づけ用で、
    //   アサイン等の記録が残っている人はサーバー側で拒否する（過去の案件が追えなくなるため）。
    Route::post('/people/{id}/active', [PersonController::class, 'setActive'])->middleware('tier:admin');
    // ログイン案内メール（パスワードを決めるリンク）を送る。アカウント発行に準じるので管理者以上。
    // メールアドレスが未登録なら、この場で登録してから送れる（もらった順に送っていく運用のため）。
    Route::post('/people/{id}/invite', [PersonController::class, 'sendInvite'])->middleware('tier:manager');
    // 臨時スタッフ（インターン・知り合いの助っ人など）をアサイン画面からその場で足す（2026-08-25 baba）。
    // ⚠ 名簿への登録は「管理者以上」（2026-07-02 確定の権限ルール）に合わせる。
    Route::post('/people/spot', [PersonController::class, 'addSpot'])->middleware('tier:manager');
    // 臨時の印を外して正式なスタッフにする（2026-08-28 baba要望）。
    // ⚠ 新しく登録し直すと名簿が二重になるので、こちらで印だけ外す（記録はそのまま残る）。
    Route::post('/people/{id}/unspot', [PersonController::class, 'releaseSpot'])->middleware('tier:manager');
    Route::post('/people/{id}/delete', [PersonController::class, 'destroyPerson'])->middleware('tier:admin');
    // 別ウィンドウで開くポップアップ画面（Blade化済み）
    // 社員・ディレクター集計（別ウィンドウ）。D決め(/assign-director)の保存先＝assignments(role=D/SD)から集計。
    Route::get('/projects-agg', [ProjectsAggController::class, 'index']);
    // 人数確定リマインド。イベント2週間前を迎えた案件を拾い、営業＋Dへチャットワークで知らせる。
    // GET=対象一覧の表示／POST send=mode(dry件数確認/test/live)で実行。鍵は .env の CHATWORK_TOKEN。
    Route::get('/count-reminder', [CountDeadlineReminderController::class, 'index']);
    Route::post('/count-reminder/send', [CountDeadlineReminderController::class, 'send']);

    // 謎解きの紙 在庫・必要数
    Route::get('/paper-stock', [PaperStockController::class, 'index']);
    Route::post('/paper-stock/receipts', [PaperStockController::class, 'updateReceipts']);
    // 追加発注（2026-10-15）＝記録する／届いた（入庫数に足す）／取り消す
    Route::post('/paper-stock/orders', [PaperStockController::class, 'storeOrder']);
    Route::post('/paper-stock/orders/{id}/arrive', [PaperStockController::class, 'arriveOrder'])->whereNumber('id');
    Route::post('/paper-stock/orders/{id}/cancel', [PaperStockController::class, 'cancelOrder'])->whereNumber('id');
    // 希望まとめ（別ウィンドウ）。対象月の希望者一覧を DB（希望＋アサイン＋ポジション可否）から作る。
    Route::get('/assign-wishlist', [AssignWishlistController::class, 'index']);

    // 月まとめの自動アサイン（2026-09-07 baba要望）。
    // ⚠ 1か月ぶんをまとめて入れる操作なので、プレビュー（見るだけ）と実行を必ず分ける。
    //   実行と取り消しは管理者以上（まとめて動く操作＝一般社員には出さない）。
    Route::get('/auto-assign-month', [MonthAutoAssignController::class, 'index']);
    Route::post('/auto-assign-month/run', [MonthAutoAssignController::class, 'run'])->middleware('tier:manager');
    Route::post('/auto-assign-month/undo', [MonthAutoAssignController::class, 'undo'])->middleware('tier:manager');

    // アサイン関連の画面（Blade化済み）
    // アサイン表（東京アサイン表そっくりの縦カード）。案件情報＋割り当てメンバーを1画面で見る。月を選んで表示。
    Route::get('/assign-sheet', [AssignSheetController::class, 'index']);
    // アサイン表から案件の時間・人数・備考を直接保存（公開ボードの時間保存と同じ「選ぶ/入れると保存」方式）。
    Route::post('/assign-sheet/project', [AssignSheetController::class, 'updateProject']);
    // まだ人が決まっていない「枠」（ここはOP／IKUSAマスト／派遣でOK）を足す・直す・消す（2026-09-28 baba要望）。
    // ⚠ 人を入れるのは今までどおり /entries/assign（誰がアサインされているかの正本は assignments ひとつ）。
    Route::post('/assign-sheet/slot', [AssignSheetController::class, 'saveSlot']);
    // 「D枠を作る（イベプラ未定）」＝Dが決まっていない案件に、役割Dの枠だけ先に立てる。
    Route::post('/assign-sheet/director-slot', [AssignSheetController::class, 'addDirectorSlot']);
    // 他拠点の案件を自拠点にコピー（ヘルプ/巻き取り）／解除。アサイン担当＝管理者以上のみ（全拠点運用・設計書19.2）。
    Route::post('/assign-sheet/share', [AssignSheetController::class, 'shareToOffice'])->middleware('tier:manager');
    Route::post('/assign-sheet/share/remove', [AssignSheetController::class, 'removeShare'])->middleware('tier:manager');
    // クライアント別アサイン履歴。お客様ごとに「常連スタッフ」と過去案件の顔ぶれを見る（見るだけ）。
    Route::get('/assign-history', [AssignHistoryController::class, 'index']);
    // 過去案件（2026-10-09 baba要望）＝年→月のフォルダで、終わった案件とメンバーを見る（見るだけ）。
    Route::get('/past-projects', [\App\Http\Controllers\PastProjectsController::class, 'index']);
    // クライアント履歴の照会（AJAX用）。案件登録フォームが ?client=名前 で呼び、リピート判定＋過去案件をJSONで返す。
    Route::get('/clients/lookup', [AssignHistoryController::class, 'lookup']);
    // アサインダッシュボード＝担当者向けの状況まとめ。「アサインが必要な案件」だけ本物の案件から作る。
    Route::get('/assign-dashboard', [AssignDashboardController::class, 'index']);
    // アサインダッシュボードのCSV出力（アサインが必要な案件の表）。
    Route::get('/assign-dashboard/export.csv', [AssignDashboardController::class, 'exportCsv']);
    // 割当メンバーの仮データに使う名前は DB（people のスタッフ）から渡す（NAME_POOL の単一ソース化）。
    Route::get('/assign', [AssignBoardController::class, 'assign']);
    // 日別ボードの「必要ポジションの空き枠」を1案件ぶん取り直す（メンバーを足す・外したあと・2026-11-12）。正本＝AssignSlots::autoSlots。
    Route::get('/assign/auto-slots', [AssignBoardController::class, 'autoSlots']);
    // D決め（S-017）。本物の案件＋社員（people）をカレンダーに表示し、D/SDを保存する。
    // ※ 2026-06-25 並行作業：サブエージェント2が AssignDirectorController を作成中。
    Route::get('/assign-director', [AssignDirectorController::class, 'index']);
    Route::post('/assign-director/save', [AssignDirectorController::class, 'save']);
    // Dにしようとした人が、その案件のコンテンツ未経験かを聞く（見るだけ・2026-12-15 小沼さん）。
    // 正本＝App\Support\DirectorExperience。画面の窓は partials/director_experience_js（ecsConfirmDirector）。
    Route::get('/director-experience', [\App\Http\Controllers\DirectorExperienceController::class, 'show']);
    // 「この月のDをカレンダーに招待」（2026-12-01 小沼さん）。D決めの保存と同じ門。正本＝App\Support\DirectorCalendarInvite。
    Route::post('/assign-director/invite-calendar', [\App\Http\Controllers\ProjectCalendarController::class, 'inviteDirectors']);
    // 人ごとのメモ（2026-09-02 baba要望）。D決めで社員名を押したときのふきだしから保存する。
    // ⚠ 業務のメモ（できるポジション・NGペアと同じ扱い）なので社員以上。個人情報ではない。
    Route::post('/assign-director/person-note', [AssignDirectorController::class, 'savePersonNote']);
    // 社員の出勤可能日（S-018）。社員が自分の参加希望日を入力・保存する。
    // ※ 2026-06-25 並行作業：サブエージェント1が EmployeeAvailabilityController を作成中。
    Route::get('/employee-availability', [EmployeeAvailabilityController::class, 'index']);
    Route::post('/employee-availability/save', [EmployeeAvailabilityController::class, 'save']);
    // アサイン画面（案件詳細）。?case=<案件ID> で本物の案件ヘッダー＋提案チーム（実アサイン）＋代替候補（応募）を表示。
    // 案件が見つからないときは従来の見本（水合戦サンプル）にフォールバック。
    Route::get('/assign-detail', [AssignDetailController::class, 'show']);
    // 手動アサインのDB保存（A-2）。案件一覧の「アサイン」から ?project=<案件ID> で開く。
    // 本物の案件×本物のスタッフ（people）を assignments テーブルに保存する。
    Route::get('/project-assign', [AssignmentController::class, 'show']);
    Route::post('/project-assign/save', [AssignmentController::class, 'save']);
    // スタッフ公開ボードは DB（projects）から読む。公開ON/OFFは staff_published に保存。
    Route::get('/assign-publish', [AssignPublishController::class, 'index']);
    Route::post('/assign-publish/set', [AssignPublishController::class, 'setPublish']);
    // スタッフ向けの集合・解散時間／スタッフ画面のお知らせ文も DB に保存する。
    Route::post('/assign-publish/time', [AssignPublishController::class, 'setTime']);
    Route::post('/assign-publish/notice', [AssignPublishController::class, 'setNotice']);
    // 公開ボードの案件ごとの「💬備考」（担当メモ）を projects.publish_memo へ保存。
    Route::post('/assign-publish/memo', [AssignPublishController::class, 'setMemo']);
    // スタッフ本人に伝えること（集合場所の詳細・持ち物・服装・注意事項）を projects へ保存。
    Route::post('/assign-publish/count', [AssignPublishController::class, 'setCount']);        // 必要人数（運営人数）
    Route::post('/assign-publish/office-counts', [AssignPublishController::class, 'setOfficeCounts']); // 拠点ごとの必要人数（2026-10-09）
    Route::post('/assign-publish/staff-info', [AssignPublishController::class, 'setStaffInfo']);
    // 追加案件バッジの手動オン/オフ・通常案件の一斉締切日も DB に保存する。
    Route::post('/assign-publish/category', [AssignPublishController::class, 'setCategory']);
    Route::post('/assign-publish/category-bulk', [AssignPublishController::class, 'setCategoryBulk']);
    Route::post('/assign-publish/deadline', [AssignPublishController::class, 'setDeadline']);
    // 仮データの名前は DB（people のスタッフ）から渡す（NAME_POOL の単一ソース化）。
    Route::get('/entries', [AssignBoardController::class, 'entries']);
    // エントリー一覧のCSV（2026-10-21 baba要望）。1行＝案件×エントリーした人。拠点の絞り込みは画面と同じ。
    Route::get('/entries/export.csv', [AssignBoardController::class, 'entriesCsv']);
    // エントリー新着＝応募が来た順（新しい順）に見る画面。追加案件の反応・新人の応募先を追うため。
    Route::get('/entry-feed', [EntryFeedController::class, 'index']);
    // エントリー一覧「月ごと」の表からの1人ぶんアサイン切替（A案）。assignments に追加/削除する。
    Route::post('/entries/assign', [AssignmentController::class, 'quickToggle']);
    // スタッフのエントリーを社員が外す（2026-12-10 小沼さん）。applications の1行だけ消す。アサインには触らない。
    Route::post('/entries/withdraw', [AssignmentController::class, 'withdrawEntry']);
    // この案件のメンバーを全員「確定」にする（2026-08-26）。日別ボードの「確定にする」「スタッフに公開」から呼ぶ。
    // 公開してもメンバーは自動で確定にならないため、「公開したのにスタッフに出ない」を防ぐ。
    Route::post('/projects/confirm-members', [AssignmentController::class, 'confirmMembers']);
    // その月ぶんをまとめて確定にする（2026-09-03 baba要望）。
    // 使う場面＝D決めが終わってOKが出て、セールスにも共有した → その月ぶんを確定にする。
    // ⚠ 既定は社員だけ（スタッフまで確定にすると、まだ声を掛けていない人の画面に出てしまう）。
    // ⚠ dry=1 は書き込まず、何名・誰が確定になるかだけ返す（押す前に人が読めるように）。
    Route::post('/assignments/confirm-month', [AssignmentController::class, 'confirmMonth']);
    // 派遣依頼（2026-09-03 baba要望）。
    // ⚠ それまで日別ボードの「＋派遣」は**画面の中だけ**で、DBに何も残っていなかった
    //   （押しても読み込み直すと消えていた）。入れる場所は今までどおり日別ボードの「＋派遣」。
    // /dispatch-list ＝頼んだ派遣を開催日順に並べたシート。
    // 新人ページ（2026-10-09 baba要望）。見る・直す＝社員以上（新人が自分で直せるように・baba決定）。FCの案は見るだけ。
    Route::get('/rookies', [\App\Http\Controllers\RookieController::class, 'index']);
    Route::post('/rookies/state', [\App\Http\Controllers\RookieController::class, 'setState']);
    Route::post('/rookies/ojt', [\App\Http\Controllers\RookieController::class, 'setOjt']);
    Route::post('/rookies/chatwork', [\App\Http\Controllers\RookieController::class, 'setChatwork']);
    Route::post('/rookies/training', [\App\Http\Controllers\RookieController::class, 'setTraining']);
    Route::post('/rookies/skip', [\App\Http\Controllers\RookieController::class, 'skipPick']);   // FCの案の「外す」を覚える（2026-11-11 小沼さん）   // 研修先（月ごと・2026-11-11 小沼さん）
    Route::post('/rookies/wishes', [\App\Http\Controllers\RookieController::class, 'setWishes']);
    Route::post('/rookies/exp', [\App\Http\Controllers\RookieController::class, 'setExp']);
    Route::post('/rookies/targets', [\App\Http\Controllers\RookieController::class, 'setTargets']);
    Route::post('/rookies/import', [\App\Http\Controllers\RookieController::class, 'import']);
    Route::post('/rookies/import-exp', [\App\Http\Controllers\RookieController::class, 'importExperience']);
    Route::post('/rookies/link', [\App\Http\Controllers\RookieController::class, 'link']);
    // 難易度表の行を画面で足す・消す（2026-11-11 小沼さん「CSVじゃなくてそのページで追加削除できるように」）。
    Route::post('/rookies/difficulty/add', [\App\Http\Controllers\RookieController::class, 'addDifficulty']);
    Route::post('/rookies/difficulty/delete', [\App\Http\Controllers\RookieController::class, 'deleteDifficulty']);
    Route::get('/dispatch-list', [DispatchController::class, 'index']);
    Route::post('/dispatches', [DispatchController::class, 'store']);
    Route::post('/dispatches/{id}', [DispatchController::class, 'update']);
    Route::delete('/dispatches/{id}', [DispatchController::class, 'destroy']);

    // 配信・中継案件一覧（2026-09-18・FBシート No.21 馬場さん）。
    // 「配信／中継」の案件だけを開催日順に並べ、案件ごとに配信担当を決める画面。
    // ⚠ 担当の保存先は案件一覧と同じ入口（POST /projects/cells）＝拠点チェックもそこで通る。
    Route::get('/broadcast-list', [BroadcastListController::class, 'index']);

    Route::get('/pickup', [AssignBoardController::class, 'pickup']);
    // ピックアップのメンバーを assignments にDB保存（担当メモ・巡回数も一緒に上書き）。
    Route::post('/pickup/save', [AssignBoardController::class, 'pickupSave']);

    // スタッフ関連の画面（Blade化済み）
    // スタッフ名簿は DB（people＋ポジション可否＋NGペア）から読む。
    Route::get('/staff', [PersonController::class, 'staff']);
    // スタッフ別アサイン（請求書チェック）（2026-10-13 baba）。見る・押すは社員以上（このグループ）。
    Route::get('/staff-invoice-check', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'index']);
    Route::post('/staff-invoice-check/mark', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'mark']);
    Route::post('/staff-invoice-check/folder', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'saveFolder']);
    // スタッフがECSで出した請求書（第2歩・2026-12-09 小沼さん）：PDFを開く・OK（→ドライブに格納）・差し戻し・格納のやり直し。社員以上。
    // 請求元・振込先を全部見る／チャットワークの部屋を決めるのは管理者以上。
    Route::get('/staff-invoice-check/invoice/{id}/pdf', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'invoicePdf'])->whereNumber('id');
    Route::post('/staff-invoice-check/invoice/{id}/approve', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'approve'])->whereNumber('id');
    Route::post('/staff-invoice-check/invoice/{id}/return', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'returnBack'])->whereNumber('id');
    Route::post('/staff-invoice-check/invoice/{id}/store', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'store'])->whereNumber('id');
    Route::get('/staff-invoice-check/profile/{staffId}', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'profile'])->middleware('tier:manager');
    Route::post('/staff-invoice-check/room', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'saveRoom'])->middleware('tier:manager');
    // 人ごとの日給（空＝標準）を保存（2026-12-09 小沼さん）。
    Route::post('/staff-invoice-check/rate', [\App\Http\Controllers\StaffInvoiceCheckController::class, 'saveRate']);
    // 手当の種類と金額（?tab=kinds・2026-12-09 小沼さん）。見るのは社員以上・変える／足す／止めるのは管理者以上。
    Route::post('/staff-invoice-check/kinds/update', [\App\Http\Controllers\AllowanceKindController::class, 'update'])->middleware('tier:manager');
    Route::post('/staff-invoice-check/kinds/add', [\App\Http\Controllers\AllowanceKindController::class, 'store'])->middleware('tier:manager');
    Route::post('/staff-invoice-check/kinds/toggle', [\App\Http\Controllers\AllowanceKindController::class, 'toggle'])->middleware('tier:manager');
    // 社員別アサイン一覧（2026-10-13 baba）。見るだけ・社員以上。
    Route::get('/employee-assignments', [\App\Http\Controllers\EmployeeAssignmentsController::class, 'index']);
    // 手当の記録（運転・スライド・事前レクチャー・その他）＝請求書チェックと収支入力の両方から（2026-10-13）。
    Route::post('/staff-allowances', [\App\Http\Controllers\StaffAllowanceController::class, 'store']);
    Route::post('/staff-allowances/{id}/delete', [\App\Http\Controllers\StaffAllowanceController::class, 'destroy'])->whereNumber('id');
    Route::post('/staff-allowances/{id}/kind', [\App\Http\Controllers\StaffAllowanceController::class, 'changeKind'])->whereNumber('id');
    Route::post('/staff-allowances/{id}/note', [\App\Http\Controllers\StaffAllowanceController::class, 'saveNote'])->whereNumber('id');
    Route::get('/staff-allowances/project', [\App\Http\Controllers\StaffAllowanceController::class, 'forProject']);
    // スタッフ名簿のCSV出力（氏名・事務所・区分・できる役割・通算など）。
    Route::get('/staff/export.csv', [PersonController::class, 'exportStaffCsv']);
    // スタッフの「できるポジション・NGペア・専属・人柄・メモ」を保存（/staff 詳細パネルからAJAX）。
    Route::post('/staff/{id}/edit', [PersonController::class, 'staffUpdate']);
    // 生年月日を1人ぶんだけ取りに来る（名簿・社員名簿の詳細から・管理者以上・2026-12-09 小沼さん）。
    // ⚠ 一覧のデータには混ぜない（一覧を開いただけで全員の生年月日がページに入るため）。
    Route::get('/people/{id}/birth-date', [PersonController::class, 'birthDate'])->middleware('tier:manager');
    // その人の編集履歴（名簿・社員名簿の詳細から・社員以上・先人 #48／2026-12-09 小沼さん）。開いたときに1人ぶんだけ取りに来る。
    Route::get('/people/{id}/history', [PersonController::class, 'history']);
    // 社員名簿は DB（people テーブルの社員）から読む。
    Route::get('/employees', [PersonController::class, 'employees']);
    // 社員のサイズ（身長・靴・服）を保存（/employees 詳細パネルからAJAX）。
    Route::post('/employees/{id}/profile', [PersonController::class, 'saveEmployeeProfile']);
    // 社員名簿の詳細から「経験コンテンツ／Dの経験コンテンツ」だけを保存する。
    Route::post('/employees/experience', [PersonController::class, 'saveExperience']);
    // 経験回数（誰がどのコンテンツ・ポジションを何回やったか）。2026-08-28 baba要望で独立した画面に。
    // ⚠ 数え方の正本は App\Support\ExperienceCount（保存せず毎回数える）。
    Route::get('/experience', [ExperienceController::class, 'index']);
    Route::get('/experience/export.csv', [ExperienceController::class, 'exportCsv']);
    // 稼働状況は「スタッフ」画面（/staff）の中のタブに統合済み。
    // 旧URL・旧リンク（アサインダッシュボード等）から来ても迷子にならないよう /staff へ転送する。
    Route::get('/staff-status', fn () => redirect('/staff'));

    // （/staff-portal は上の「ログイン済みなら誰でも」区画へ移動＝スタッフも社員も見られる）

    // その他の画面（Blade化済み）
    // マイページ（S-015）。社員が自分の担当アサイン案件を assignments から読む。
    // ※ 2026-06-25 別ターミナル（小沼さん）が MyPageController を作成済み＝本接続。
    Route::get('/mypage', [MyPageController::class, 'index']);
    // マイページの通知設定（新人フォロー所感/アサイン確定/締切）を people へ本物保存。
    Route::post('/mypage/notify', [MyPageController::class, 'saveNotify']);
    // 新人スタッフの初回フォロー所感（F-014・2026-12-23 小沼さん「おすすめの形で作り直して」）。正本＝App\Support\FirstFollow。
    // 開催日の翌朝9時に D あてに届くURL。社員以上ならだれでも開ける・書ける（このグループ＝tier:employee）。
    // 保存したら設定画面で選んだアサイン担当へ ECS連絡の部屋で知らせる。（12/22 版の POST /mypage/first-follow は廃止）
    Route::get('/first-follow/{projectId}', [\App\Http\Controllers\FirstFollowController::class, 'show']);
    Route::post('/first-follow/{projectId}', [\App\Http\Controllers\FirstFollowController::class, 'save']);
    // SFの商談を担当営業のマイページから登録・見送り（2026-11-20 小沼さん）。社員でも押せるが、本人あての商談だけ
    // （本人かどうかはコントローラで App\Support\SfInboxOwner を通して必ず確かめる）。登録の中身は受信箱と同じ SfInboxRegister。
    Route::post('/mypage/sf-inbox/{id}/register', [\App\Http\Controllers\SfInboxController::class, 'registerMine'])->whereNumber('id');
    Route::post('/mypage/sf-inbox/{id}/skip', [\App\Http\Controllers\SfInboxController::class, 'skipMine'])->whereNumber('id');
    Route::post('/mypage/sf-inbox/{id}/seen-lost', [\App\Http\Controllers\SfInboxController::class, 'seenLostMine'])->whereNumber('id');
    // 登録したあとにSFで変わった内容をECSの案件に反映（押してよい人はコントローラで確かめる・2026-12-23 小沼さん）
    Route::post('/sf-change/{id}', [\App\Http\Controllers\SfChangeController::class, 'apply'])->whereNumber('id');
    // 見送った商談を本人が取り込み待ちに戻す（本人あてだけ・コントローラで確かめる）。
    Route::post('/mypage/sf-inbox/{id}/reopen', [\App\Http\Controllers\SfInboxController::class, 'reopenMine'])->whereNumber('id');
    // 「✏ 編集」でとっておいた直しを取り消す・選んだ商談をまとめて登録（本人あてだけ・コントローラで確かめる。2026-12-04）。
    Route::post('/mypage/sf-inbox/{id}/clear-edits', [\App\Http\Controllers\SfInboxController::class, 'clearEditsMine'])->whereNumber('id');
    Route::post('/mypage/sf-inbox/bulk-register', [\App\Http\Controllers\SfInboxController::class, 'bulkRegisterMine']);
    Route::post('/mypage/sf-inbox/bulk-skip', [\App\Http\Controllers\SfInboxController::class, 'bulkSkipMine']);
    // SFの商談を登録したあと、カレンダーとフォルダを作る前の確認の一覧（2026-12-21 小沼さん）。正本 App\Support\SfCreateConfirm。
    Route::get('/sf-create-confirm', [\App\Http\Controllers\SfCreateConfirmController::class, 'show']);
    Route::post('/sf-create-confirm/run', [\App\Http\Controllers\SfCreateConfirmController::class, 'run']);
    // Googleカレンダーに直接登録（2026-11-02 baba決定）。正本＝App\Support\GoogleCalendarSync。
    Route::get('/google-calendar/connect', [\App\Http\Controllers\GoogleCalendarController::class, 'connect']);
    Route::get('/google-calendar/callback', [\App\Http\Controllers\GoogleCalendarController::class, 'callback']);
    Route::post('/google-calendar/sync', [\App\Http\Controllers\GoogleCalendarController::class, 'sync']);
    Route::post('/google-calendar/disconnect', [\App\Http\Controllers\GoogleCalendarController::class, 'disconnect']);
    // 予定のファイル（.ics）＝Googleとつながない人の予備の道（中身はGoogleへの登録と同じ＝MyCalendarEvents）。
    Route::get('/mypage/calendar.ics', [\App\Http\Controllers\GoogleCalendarController::class, 'ics']);
    // 案件を拠点のイベントカレンダーに登録（2026-12-01 小沼さん・FB No.33）。正本＝App\Support\ProjectEventCalendar。
    // 押した人の鍵（上の連携と同じ）で書く。未登録の一覧はアサイン担当向け（拠点の切替あり）。
    Route::post('/project-calendar/{id}/register', [\App\Http\Controllers\ProjectCalendarController::class, 'register']);
    // 案件のドライブのフォルダを作る（2026-12-04 小沼さん・もとはGAS）。正本＝App\Support\ProjectDriveFolder。押した人の鍵（上の連携と同じ）で作る。
    Route::get('/project-drive-folder/{id}/preview', [\App\Http\Controllers\ProjectDriveFolderController::class, 'preview']);
    Route::post('/project-drive-folder/{id}/create', [\App\Http\Controllers\ProjectDriveFolderController::class, 'create']);
    // ゴミ箱に入った・消えたフォルダに気づいて作り直す（2026-12-21 小沼さん）。check＝読むだけ／forget＝調べ直してから忘れる
    Route::get('/project-drive-folder/{id}/check', [\App\Http\Controllers\ProjectDriveFolderController::class, 'check']);
    Route::post('/project-drive-folder/{id}/forget', [\App\Http\Controllers\ProjectDriveFolderController::class, 'forget']);
    Route::post('/project-drive-folder/{id}/move', [\App\Http\Controllers\ProjectDriveFolderController::class, 'move']);   // コンテンツが変わったらフォルダを移す（2026-12-22）
    Route::get('/calendar-unregistered', [\App\Http\Controllers\ProjectCalendarController::class, 'unregistered']);
    // 「まとめてつなぐ」＝手作りの予定がちょうど1件見つかった案件だけ、まとめてつなぐ（2026-12-01 小沼さん）。
    Route::post('/calendar-unregistered/link-all', [\App\Http\Controllers\ProjectCalendarController::class, 'linkAll']);
    // 人が「登録済み」の印を付ける／戻す・登録済みの一覧（2026-12-01 小沼さん）。Googleは呼ばない。
    Route::post('/calendar-unregistered/{id}/mark', [\App\Http\Controllers\ProjectCalendarController::class, 'mark']);
    // 「🔗 手でつなぐ」＝その日の予定を候補に出して、人が選んでつなぐ（2026-12-01 小沼さん）。中身は書き換えない。
    Route::get('/calendar-unregistered/{id}/candidates', [\App\Http\Controllers\ProjectCalendarController::class, 'handCandidates']);
    Route::post('/calendar-unregistered/{id}/link', [\App\Http\Controllers\ProjectCalendarController::class, 'handLink']);
    Route::post('/calendar-registered/{id}/unmark', [\App\Http\Controllers\ProjectCalendarController::class, 'unmark']);
    Route::post('/calendar-registered/{id}/remove', [\App\Http\Controllers\ProjectCalendarController::class, 'remove']);
    Route::get('/calendar-registered', [\App\Http\Controllers\ProjectCalendarController::class, 'registered']);
    // コンテンツのかぶり（2026-12-10 小沼さん）＝同じコンテンツ（道具）を使う案件が近い日に重なっていないか。正本＝App\Support\ContentOverlap。社員以上（このグループが tier:employee）。
    Route::get('/content-overlap', [\App\Http\Controllers\ContentOverlapController::class, 'index']);
    // かぶりの調整メモ（案件ごと・都度保存・2026-12-10 小沼さん）。一般社員は自拠点が運営する案件だけ（コントローラで確かめる）。
    Route::post('/content-overlap/note', [\App\Http\Controllers\ContentOverlapController::class, 'saveNote']);
    // 車・音響機材の予約＝Googleのリソースカレンダーへの招待（2026-12-02 小沼さん）。正本＝App\Support\GearCalendars。
    // 予約の正はGoogleカレンダー（ECSは表を持たない）。押さえる・外すは案件を直せる人か営業担当（コントローラで確かめる）。
    Route::get('/gear', [\App\Http\Controllers\GearController::class, 'index']);

    // マイメニュー（左メニューのよく使う項目を本人が選んで並べる・2026-12-02）。社員以上（このグループが tier:employee）。
    // ⚠ 変えられるのは自分のぶんだけ。権限による出し分けはサイドバーが正本（App\Support\MyMenu）。
    Route::get('/my-menu', [\App\Http\Controllers\MyMenuController::class, 'index']);
    Route::post('/my-menu', [\App\Http\Controllers\MyMenuController::class, 'save']);
    Route::get('/gear/marks', [\App\Http\Controllers\GearController::class, 'marks']);
    Route::get('/gear/project/{id}', [\App\Http\Controllers\GearController::class, 'box']);
    Route::post('/gear/project/{id}/hold', [\App\Http\Controllers\GearController::class, 'hold']);
    Route::post('/gear/project/{id}/release', [\App\Http\Controllers\GearController::class, 'release']);
    // 収支入力。案件一覧を DB から出す（D または営業担当の案件が対象）。
    Route::get('/mypage-finance', [MyPageFinanceController::class, 'index']);
    // 収支（売上・経費明細・メモ）を project_finances へ本物保存（イベプラ要望）。
    // ※ 直せるのは担当のD／営業担当と管理者以上（FinanceAccess::canEdit）。
    Route::post('/mypage-finance/save', [MyPageFinanceController::class, 'save']);
    // 収支一覧（2026-08-06 baba確定）。月ごとに売上・経費・利益と「入力済みか」を並べる。
    // 見るのは社員以上ぜんぶOK（このグループが tier:employee）。直すのは担当と管理者以上だけ。
    Route::get('/finance-list', [FinanceListController::class, 'index']);
    Route::get('/finance-list/export.csv', [FinanceListController::class, 'exportCsv']);
    // 収支未入力リマインド。締切（イベント終了後3営業日）を過ぎて未入力の案件をDへチャットワークでタスク化。
    // GET=対象一覧／POST send=mode(dry件数確認/test/live)。鍵は .env の CHATWORK_TOKEN。
    Route::get('/finance-reminder', [FinanceReminderController::class, 'index']);
    Route::post('/finance-reminder/send', [FinanceReminderController::class, 'send']);
    // 設定画面。マスタ件数を DB の実データから表示し、アサインMTG日の予定表を DB(settings) に保存する。
    Route::get('/settings', [SettingsController::class, 'index']);
    Route::post('/settings/mtg-dates', [SettingsController::class, 'saveMtgDates']);
    // 危険日（手動指定）を settings に保存。ダッシュボードの危険日カレンダーに反映される。
    Route::post('/settings/danger-dates', [SettingsController::class, 'saveDangerDates']);
    // 危険日をイベプラのカレンダーに入れるときの文面（タイトル・説明）を保存。2026-09-16 baba要望。
    Route::post('/settings/danger-calendar', [SettingsController::class, 'saveDangerCalendar']);
    // チャットワークの送り先（知らせごとの部屋）を settings に保存。2026-09-15 baba要望。
    // ⚠ 部屋IDは鍵ではないので画面から変えられる（トークンだけ .env）。正本＝App\Support\ChatworkRooms。
    Route::post('/settings/chatwork-rooms', [SettingsController::class, 'saveChatworkRooms']);
    // スタッフ画面の便利リンク集（Notion・アンケートフォーム等）を settings に保存。
    Route::post('/settings/staff-links', [SettingsController::class, 'saveStaffLinks']);
    // LINEの概要に付ける定型文を settings に保存。2026-09-16 baba要望。
    // ⚠ 正本＝App\Support\LineGroupText（アサインボードの「📱 LINE」が読む）。
    Route::post('/settings/line-notice', [SettingsController::class, 'saveLineNotice']);
    // 日別ボードの「🗑 まとめて削除」を出す／隠す（2026-10-05）。正本＝App\Support\BoardBulkDelete。
    Route::post('/settings/board-bulk-delete', [SettingsController::class, 'saveBoardBulkDelete'])->middleware('tier:admin');
    // 案件の登録先＝拠点のイベントカレンダーのID（2026-12-01 小沼さん）。正本＝App\Support\EventCalendars。
    // ⚠ 違うカレンダーに書き込まれる事故を防ぐため、直せるのは管理者以上（見るのは社員も）。
    Route::post('/settings/event-calendars', [SettingsController::class, 'saveEventCalendars'])->middleware('tier:manager');
    // 常勤さんの出社先（拠点ごと・通勤交通費）。2026-12-15 小沼さん。正本＝App\Support\CommuteFare。
    Route::post('/settings/commute-places', [SettingsController::class, 'saveCommutePlaces'])->middleware('tier:manager');
    // アサイン表GASのURL（拠点ごと・差分チェックの「表から読み直す」）。2026-12-17 小沼さん。正本＝App\Support\SheetDiffCheck。
    Route::post('/settings/sheet-gas-urls', [SettingsController::class, 'saveSheetGasUrls'])->middleware('tier:manager');
    // 車・音響機材の台帳（2026-12-02 小沼さん）。直せるのは管理者以上（見るのは社員も）。正本＝App\Support\GearCalendars。
    Route::post('/settings/gear-calendars', [\App\Http\Controllers\GearController::class, 'saveSettings'])->middleware('tier:manager');

    // マスタ管理（コンテンツ・拠点＝追加/編集/削除、ポジション＝表示のみ）。
    Route::get('/masters', [MasterController::class, 'index']);
    // コンテンツ → ドライブのフォルダを作るときの「コンテンツの表」の行（2026-12-21 小沼さん）。直せるのは管理者以上。正本＝ProjectDriveFolder::rowFor
    Route::get('/masters/drive-map', [\App\Http\Controllers\DriveMapController::class, 'index']);
    Route::post('/masters/drive-map', [\App\Http\Controllers\DriveMapController::class, 'save']);   // 社員も保存できる（2026-12-22 小沼さん）
    Route::get('/masters/drive-link', [\App\Http\Controllers\DriveLinkController::class, 'index']);
    Route::post('/masters/drive-link', [\App\Http\Controllers\DriveLinkController::class, 'save']);   // 社員も保存できる（2026-12-22 小沼さん）
    Route::post('/masters/contents', [MasterController::class, 'contentStore']);            // 新規追加
    Route::post('/masters/contents/bulk', [MasterController::class, 'contentBulkStore']);    // まとめて保存
    Route::get('/masters/contents/{id}/requirements', [MasterController::class, 'contentReqs']);    // 必要人数（規模×役割）
    Route::post('/masters/contents/{id}/requirements', [MasterController::class, 'contentReqsSave']);
    Route::post('/masters/contents/{id}/{dir}/move', [MasterController::class, 'contentMove'])->where('dir', 'up|down'); // 上下並び替え
    Route::post('/masters/contents/{id}/delete', [MasterController::class, 'contentDestroy'])->middleware('tier:admin'); // 削除はAdministratorのみ
    Route::post('/masters/contents/{id}/oneoff', [MasterController::class, 'contentOneoff'])->middleware('tier:admin'); // 単発にする（2026-10-09）
    // まとめて削除（2026-08-31 baba要望）。案件CSVの取込で台帳に増えたコンテンツを一度に片づける。
    // ⚠ 案件で使われているコンテンツは消さない（コントローラ側でも断る）。削除はAdministratorのみ。
    Route::post('/masters/contents/bulk-delete', [MasterController::class, 'contentBulkDestroy'])->middleware('tier:admin');
    // 取込で増えたコンテンツの片づけ（「A・B」のまとめ・書き方だけ違う同じ名前）。2026-09-29 baba要望。
    // ⚠ 消す操作なので Administrator のみ（コンテンツの削除と同じ）。
    Route::get('/masters/content-cleanup', [MasterController::class, 'contentCleanup'])->middleware('tier:admin');
    Route::post('/masters/content-cleanup', [MasterController::class, 'contentCleanupApply'])->middleware('tier:admin');
    // コンテンツ台帳の整理（2026-10-09・babaが確認した案を一気に直す）。下見→実行。Administratorだけ。
    Route::get('/masters/content-reorg', [MasterController::class, 'contentReorg'])->middleware('tier:admin');
    Route::post('/masters/content-reorg', [MasterController::class, 'contentReorgApply'])->middleware('tier:admin');
    Route::post('/masters/office-options', [MasterController::class, 'officeOptionsSave']);   // 拠点ごとの選択肢（集合形式・音響・移動・運営場所）
    Route::post('/masters/offices', [MasterController::class, 'officeStore']);               // 新規追加
    Route::post('/masters/offices/bulk', [MasterController::class, 'officeBulkStore']);      // まとめて保存
    Route::post('/masters/offices/{id}/{dir}/move', [MasterController::class, 'officeMove'])->where('dir', 'up|down'); // 上下並び替え
    Route::post('/masters/offices/{id}/delete', [MasterController::class, 'officeDestroy'])->middleware('tier:admin'); // 削除はAdministratorのみ

    // Salesforce連携（2026-11-16）。商品の対応表は管理者以上だけ。
    // 受信箱は社員も使える（2026-12-22 小沼さん・社員が触れる商談は SfInboxDraft::canUse で確かめる）。まとめて登録・見送り・項目しらべは管理者以上。
    // ・商品の対応表＝SFの商品をECSのコンテンツにつなぐ／無視する（205件の仕分け）。
    // ・受信箱＝SFの商談はまずここに入るだけ。「案件として登録」を押したときだけ案件ができる。
    Route::get('/sf-products', [\App\Http\Controllers\SfProductController::class, 'index'])->middleware('tier:manager');
    Route::post('/sf-products/save', [\App\Http\Controllers\SfProductController::class, 'save'])->middleware('tier:manager');
    Route::post('/sf-products/import', [\App\Http\Controllers\SfProductController::class, 'import'])->middleware('tier:manager');
    // 商品を1件だけ手で足す（SFで商品が1つ増えたとき・CSVを出し直さなくてよい＝2026-12-14 小沼さん）
    Route::post('/sf-products/add', [\App\Http\Controllers\SfProductController::class, 'add'])->middleware('tier:manager');
    Route::get('/sf-inbox', [\App\Http\Controllers\SfInboxController::class, 'index']);
    Route::post('/sf-inbox/check-fields', [\App\Http\Controllers\SfInboxController::class, 'checkFields'])->middleware('tier:manager');
    Route::post('/sf-inbox/{id}/register', [\App\Http\Controllers\SfInboxController::class, 'register'])->whereNumber('id');
    Route::post('/sf-inbox/{id}/skip', [\App\Http\Controllers\SfInboxController::class, 'skip'])->whereNumber('id');
    Route::post('/sf-inbox/{id}/reopen', [\App\Http\Controllers\SfInboxController::class, 'reopen'])->whereNumber('id');
    // 「✏ 編集」でとっておいた直しを取り消す・選んだ商談をまとめて登録（2026-12-04 小沼さん）。
    Route::post('/sf-inbox/{id}/clear-edits', [\App\Http\Controllers\SfInboxController::class, 'clearEdits'])->whereNumber('id');
    Route::post('/sf-inbox/bulk-register', [\App\Http\Controllers\SfInboxController::class, 'bulkRegister'])->middleware('tier:manager');
    Route::post('/sf-inbox/bulk-skip', [\App\Http\Controllers\SfInboxController::class, 'bulkSkip'])->middleware('tier:manager');

}); // ← ログイン必須グループ ここまで

// ===== エラーの見張り・🐞おかしいボタン（2026-12-14 小沼さん）。正本＝App\Support\ErrorWatch =====
// 画面のエラーと🐞は、ログインしていればスタッフ・初期設定前でも届くようにする（どの画面でも起きうるため）。
// ⚠ 見るだけアカウントは BlockReadOnlyWrites で 403（書き込みなので）＝記録されないが問題ない。
Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    Route::post('/client-error', [\App\Http\Controllers\ErrorReportController::class, 'clientError']);
    Route::post('/bug-report', [\App\Http\Controllers\ErrorReportController::class, 'bugReport']);
});
Route::middleware(['auth', 'twofa', 'onboarded', 'tier:employee'])->group(function () {
    Route::get('/error-reports', [\App\Http\Controllers\ErrorReportController::class, 'index']);
    Route::post('/error-reports/{id}/resolve', [\App\Http\Controllers\ErrorReportController::class, 'resolve'])->whereNumber('id');
});
