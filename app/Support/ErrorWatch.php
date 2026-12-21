<?php

namespace App\Support;

use App\Models\ErrorReport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * 本番で起きたエラーを、使った人が気づく前にこちらが知るための見張り（2026-12-14 小沼さん）。
 *
 * 【なぜ】12/4〜12/14、案件編集の「確定」で開催日などが送られず保存されない不具合が続いたが、
 *   だれかが「おかしい」と言うまで分からなかった。起きた瞬間にチャットワークへ知らせる。
 *
 * 【入口】4つ。どれもここの record() を通る＝記録（error_reports）と知らせを1か所で。
 *   js       … 画面のプログラムが止まった（partials/error_watch_js → POST /client-error）
 *   server   … サーバーのエラー（500）（bootstrap/app.php の withExceptions → report）
 *   rejected … 保存を断られた（入力チェックで戻された）（RecordRejectedSaves ミドルウェア）
 *   report   … 「🐞 不具合を報告」（左メニュー／スタッフはマイページ）（POST /bug-report）
 *
 * ⚠ 同じもの（signature が同じ）は1行にまとめて回数を足し、知らせは30分に1回まで（チャットワークが埋まらないように）。
 * ⚠ ここで失敗しても画面や保存を止めない（全部 try/catch で飲み込む）。見張りが本体を壊さないこと。
 */
final class ErrorWatch
{
    /** 同じエラーの知らせの間隔（分）。 */
    public const NOTIFY_INTERVAL_MIN = 30;

    /** 1行にまとめる期間（時間）。これを過ぎたら新しい行にする（「また起きた」が分かるように）。 */
    public const MERGE_HOURS = 24;

    private static bool $busy = false;

    /**
     * 記録して、必要なら知らせる。
     *
     * @param  string  $kind  js / server / rejected / report
     * @param  string  $key  同じものかを見分ける文字（エラーの場所など）。空なら message を使う。
     * @param  bool  $notify  false＝一覧には残すが、チャットワークには送らない（わざと止めた断り・2026-12-21）
     */
    public static function record(string $kind, string $message, ?string $detail = null, ?string $url = null, string $key = '', ?string $userAgent = null, bool $notify = true): ?ErrorReport
    {
        // 見張りの中でエラーが起きて、また見張りが呼ばれる…の繰り返しを防ぐ。
        if (self::$busy) {
            return null;
        }
        self::$busy = true;
        try {
            $user = Auth::user();
            $message = Str::limit(trim($message) !== '' ? trim($message) : '（内容なし）', 2000);
            $path = $url ? (string) (parse_url($url, PHP_URL_PATH) ?? $url) : '';
            // 🐞の報告は1件ずつ別に扱う（まとめない）。
            $signature = $kind === 'report'
                ? hash('sha256', Str::uuid()->toString())
                : hash('sha256', $kind.'|'.$path.'|'.($key !== '' ? $key : $message));

            $row = $kind === 'report' ? null : ErrorReport::where('signature', $signature)
                ->whereNull('resolved_at')
                ->where('created_at', '>=', now()->subHours(self::MERGE_HOURS))
                ->latest('id')
                ->first();

            if ($row) {
                $row->count = $row->count + 1;
                $row->last_seen_at = now();
                $row->save();
            } else {
                $row = ErrorReport::create([
                    'kind' => $kind,
                    'signature' => $signature,
                    'message' => $message,
                    'detail' => $detail !== null ? Str::limit($detail, 8000) : null,
                    'url' => $url !== null ? Str::limit($url, 490) : null,
                    'person_id' => $user?->id,
                    'person_name' => $user ? self::who($user) : null,
                    'user_agent' => $userAgent !== null ? Str::limit($userAgent, 290) : null,
                    'last_seen_at' => now(),
                ]);
            }

            if ($notify && ($row->notified_at === null || $row->notified_at->lt(now()->subMinutes(self::NOTIFY_INTERVAL_MIN)))) {
                if (self::notify($row)) {
                    $row->notified_at = now();
                    $row->save();
                }
            }

            return $row;
        } catch (\Throwable $e) {
            // 見張りの失敗で本体を止めない。ログにだけ残す（report() はここに戻ってくるので使わない）。
            try {
                logger()->warning('ErrorWatch failed: '.$e->getMessage());
            } catch (\Throwable $ignored) {
            }

            return null;
        } finally {
            self::$busy = false;
        }
    }

    /** サーバーのエラー（500）。知らせなくてよいもの（404・権限・入力チェックなど）は呼ぶ前に shouldWatch で弾く。 */
    public static function server(\Throwable $e): void
    {
        if (! self::shouldWatch($e)) {
            return;
        }
        $req = app()->runningInConsole() ? null : request();
        $where = $req ? $req->method().' '.$req->fullUrl() : '（自動の処理）'.implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 3));
        $file = str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile()).':'.$e->getLine();
        $detail = get_class($e)."\n".$file."\n\n".Str::limit($e->getTraceAsString(), 4000);
        self::record('server', $e->getMessage() ?: get_class($e), $detail, $req ? $req->fullUrl() : $where, get_class($e).'|'.$file, $req?->userAgent());
    }

    /** 500 として知らせるエラーか（ふつうの「見つからない・権限なし・入力ちがい・期限切れ」は知らせない）。 */
    public static function shouldWatch(\Throwable $e): bool
    {
        if ($e instanceof \Illuminate\Validation\ValidationException
            || $e instanceof \Illuminate\Auth\AuthenticationException
            || $e instanceof \Illuminate\Auth\Access\AuthorizationException
            || $e instanceof \Illuminate\Session\TokenMismatchException
            || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
            // コマンドの打ち方ちがい（手で artisan を打ったとき）は知らせない。毎朝などの自動の処理の失敗は知らせる。
            || $e instanceof \Symfony\Component\Console\Exception\ExceptionInterface
            || str_starts_with(get_class($e), 'NunoMaduro\\Collision\\')) {
            return false;
        }
        if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return $e->getStatusCode() >= 500;
        }

        return true;
    }

    /** 「小沼 太郎（社員・東京）」の形。 */
    public static function who($user): string
    {
        $tier = match ((string) ($user->permission ?? '')) {
            'staff' => 'スタッフ',
            'employee' => '社員',
            'manager' => '管理者',
            'admin', 'administrator' => 'Administrator',
            default => (string) ($user->permission ?? ''),
        };
        $bits = array_filter([$tier, (string) ($user->office ?? '')]);

        return trim((string) ($user->name ?? '')).($bits ? '（'.implode('・', $bits).'）' : '');
    }

    /** チャットワークへ。送れたら true。部屋が決まっていない・トークンが無いときは送らない。 */
    private static function notify(ErrorReport $row): bool
    {
        $kind = $row->kind === 'report' ? ChatworkRooms::BUG_REPORT : ChatworkRooms::ERROR_WATCH;
        $room = ChatworkRooms::for($kind);
        $client = new ChatworkClient;
        if ($room === '' || ! $client->hasToken()) {
            return false;
        }
        $client->postMessage($room, ChatworkMentions::prefix($kind, self::body($row)));

        return true;
    }

    /** チャットワークに送る文。 */
    public static function body(ErrorReport $row): string
    {
        $label = ErrorReport::KIND_LABELS[$row->kind] ?? $row->kind;
        $title = $row->kind === 'report' ? '🐞 ECS 不具合の報告' : '⚠ ECSでエラー：'.$label;
        $lines = [];
        $lines[] = 'だれ：'.($row->person_name ?: '（ログイン前・不明）');
        $lines[] = '画面：'.($row->url ?: '—');
        $lines[] = ($row->kind === 'report' ? 'ひとこと：' : '内容：').Str::limit($row->message, 600);
        if ($row->count > 1) {
            $lines[] = '回数：'.$row->count.'回（同じもの）';
        }
        if ($row->kind === 'report' && $row->detail) {
            $lines[] = Str::limit($row->detail, 600);
        }
        $lines[] = '一覧：'.rtrim((string) config('app.url'), '/').'/error-reports#e'.$row->id;

        return '[info][title]'.$title.'[/title]'.implode("\n", $lines).'[/info]';
    }
}
