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
 * ⚠ 個人情報を残さない・送らない（2026-12-25 安全性の棚卸し）。データベースのエラー文には保存しようとした値
 *   （メール・電話・口座など）がそのまま入るので、種類と場所だけにする（safeMessage）。URLの ? 以降も決まった欄だけ残す（safeUrl）。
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
            $url = $url !== null ? self::safeUrl($url) : null;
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
        $where = $req ? $req->fullUrl() : '（自動の処理）'.implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 3));
        $file = str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile()).':'.$e->getLine();
        $detail = get_class($e)."\n".$file."\n\n".Str::limit(self::safeTrace($e), 4000);
        self::record('server', self::safeMessage($e), $detail, $where, get_class($e).'|'.$file, $req?->userAgent());
    }

    /**
     * 個人情報を落としたエラー文。
     * データベースのエラーは「種類・番号・表・欄の名前」だけにする（値とSQLの全文は出さない）。
     */
    public static function safeMessage(\Throwable $e): string
    {
        // 画面（Blade）の中で起きると別のエラーに包まれ、文だけが引き継がれるので、元をたどって見る。
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            if (! $x instanceof \PDOException) {
                continue;
            }
            $raw = $x->getMessage();
            $bits = [];
            if ($x instanceof \Illuminate\Database\QueryException
                && preg_match('/^\s*(select|insert|update|delete)\b.*?\b(?:from|into|update|(?<=update))\s+[`"]?(\w+)/is', $x->getSql(), $m)) {
                $bits[] = strtolower($m[1]).' '.$m[2];
            }
            // MySQL：どの決まり・どの欄で断られたか。欄の名前だけを拾う（値は拾わない）。
            if (preg_match("/(?:.*for key|.*for column|^.*Unknown column|: \d+ Column|: \d+ Field) '([A-Za-z_][\w.]{0,80})'/s", $raw, $m)
                || preg_match('/constraint failed: ([\w., ]{1,120}?)(?: \(|$)/', $raw, $m)
                || preg_match('/no such (?:column|table): ([\w.]{1,80})/', $raw, $m)) {
                $bits[] = $m[1];
            }
            $code = implode('/', array_filter([(string) ($x->errorInfo[0] ?? $x->getCode()), (string) ($x->errorInfo[1] ?? '')], 'strlen'));

            return 'データベースのエラー（'.$code.'）'.($bits ? '：'.implode('・', $bits) : '');
        }

        return self::mask($e->getMessage() ?: get_class($e));
    }

    /** 文の中のメールアドレスと電話番号を伏せる。 */
    private static function mask(string $text): string
    {
        $text = preg_replace('/[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+/', '（メール）', $text) ?? '';

        return preg_replace('/(?<![\d\-])0\d{1,4}-?\d{1,4}-?\d{3,4}(?![\d\-])/', '（電話）', $text) ?? '';
    }

    /** 通り道（どのファイルの何行目か）だけ。関数に渡した値は書かない。 */
    private static function safeTrace(\Throwable $e): string
    {
        $lines = [];
        foreach ($e->getTrace() as $i => $t) {
            $file = isset($t['file']) ? str_replace(base_path().DIRECTORY_SEPARATOR, '', $t['file']).'('.($t['line'] ?? '').')' : '[internal]';
            $lines[] = '#'.$i.' '.$file.': '.($t['class'] ?? '').($t['type'] ?? '').$t['function'].'()';
        }

        return implode("\n", $lines);
    }

    /** URLの ? 以降で残してよい欄（どの案件・どの月かが分からないと調べられないもの）。名前の検索などは落とす。 */
    private const URL_KEYS = ['project', 'project_id', 'copy', 'id', 'month', 'ym', 'date', 'week', 'year', 'office', 'tab', 'view', 'kind', 'from', 'to', 'staff', 'staff_id', 'person'];

    /** 個人情報とパスワード再設定の合言葉を落としたURL。 */
    public static function safeUrl(string $url): string
    {
        [$path, $query] = array_pad(explode('?', explode('#', $url, 2)[0], 2), 2, '');
        $path = preg_replace('#(/reset-password/)[^/]+#', '$1…', $path) ?? '';
        if ($query === '') {
            return $path;
        }
        parse_str($query, $q);
        $keep = array_filter(
            array_intersect_key($q, array_flip(self::URL_KEYS)),
            fn ($v) => is_string($v) && mb_strlen($v) <= 40 && ! str_contains($v, '@')
        );

        return $path.($keep ? '?'.http_build_query($keep) : '');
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
