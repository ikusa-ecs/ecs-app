// 通し試験の前じゅんび（2026-12-14）。playwright.config.mjs の webServer から呼ばれる。
// ・手元のDB（database/database.sqlite）を試験用にコピーする＝ふだん使っているデータは一切さわらない。
// ・コピーに新しい表を足す（migrate）。
// ・ログインして開ける画面の一覧（GETで、URLに {id} などが無いもの）を routes.json に書き出す
//   ＝画面を足したら、何もしなくても巡回の対象に入る。
// ・最後に、試験用DBを指した状態で手元のサーバーを起動する（PHP内蔵サーバー）。
//   ⚠ `php artisan serve` は環境変数を子に渡さない（DBの向き先を変えられない）ので使わない。
import { copyFileSync, mkdirSync, writeFileSync, existsSync, rmSync } from 'node:fs';
import { execFileSync, spawn } from 'node:child_process';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '..', '..');
// E2E_POISON=1 ＝「書いた文が画面で動かないか」の試験（specs-poison）。ふつうの試験と同時に回せるように置き場所を分ける。
const poison = process.env.E2E_POISON === '1';
const work = resolve(root, 'storage', poison ? 'e2e-poison' : 'e2e');
const db = resolve(work, 'e2e.sqlite');
const port = process.env.E2E_PORT || '8124';

mkdirSync(work, { recursive: true });
if (existsSync(db)) rmSync(db);
copyFileSync(resolve(root, 'database', 'database.sqlite'), db);

// 試験用の環境。外へ何も送らない（チャットワーク・メール・Google）。
export const env = {
  ...process.env,
  APP_ENV: 'local',
  APP_DEBUG: 'true',
  APP_URL: `http://127.0.0.1:${port}`,
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: db,
  CHATWORK_TOKEN: '',
  MAIL_MAILER: 'log',
  QUEUE_CONNECTION: 'sync',
  CACHE_STORE: 'array',
  SESSION_DRIVER: 'file',
  ECS_TEST_LOGIN: 'true',
  GOOGLE_CALENDAR_CLIENT_ID: '',
  GOOGLE_CALENDAR_CLIENT_SECRET: '',
};

const php = process.env.PHP_BIN || 'php';
execFileSync(php, ['artisan', 'migrate', '--force'], { cwd: root, env, stdio: 'inherit' });
// 設定画面の「メンションする人」を試せるように、社員1人だけに見本のチャットワークIDを入れる（試験用DBのコピーだけ。外には送らない）。
execFileSync(php, ['-r', '$d = new PDO("sqlite:".$argv[1]); $d->exec("UPDATE people SET chatwork_id = 1 WHERE id = (SELECT id FROM people WHERE role <> \'staff\' ORDER BY id LIMIT 1)");', db], { stdio: 'inherit' });

if (poison) execFileSync(php, [resolve(here, 'poison.php'), db], { stdio: 'inherit' });

// 画面の一覧（GET・URLに {…} が無い・ログインが要る）
const list = JSON.parse(execFileSync(php, ['artisan', 'route:list', '--json', '--method=GET'], { cwd: root, env, maxBuffer: 64 * 1024 * 1024 }).toString());
const skip = /^(api\/|_boost|up$|sanctum|storage|login|logout|two-factor|otp|forgot|reset|password|user\/|google-|oauth|auth\/|manifest|sw\.js|.*\.(csv|json|xlsx|pdf|ics|js)$|.*\/(export|download|csv)$)/;
const pages = list
  .filter((r) => !r.uri.includes('{') && !skip.test(r.uri))
  .filter((r) => (r.middleware || []).some((m) => /Authenticate|^auth$/.test(m)))
  .map((r) => '/' + r.uri.replace(/^\//, ''))
  .filter((u, i, a) => a.indexOf(u) === i)
  .sort();
writeFileSync(resolve(work, 'routes.json'), JSON.stringify(pages, null, 2));
console.log(`[e2e] 試験用DB=${db} / 巡回する画面 ${pages.length} 枚`);

// サーバー起動（終わるまで動き続ける＝Playwright が止める）
// ⚠ Laravel の server.php は「今いるフォルダ＝public」として動くので、cwd を public にする。
const server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', '.', resolve(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], {
  cwd: resolve(root, 'public'), env, stdio: 'inherit',
});
server.on('exit', (code) => process.exit(code ?? 0));
