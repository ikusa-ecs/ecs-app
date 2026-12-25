// スタッフの請求書「④ 立替」：大きい写真は送る前に自動で小さくする（2026-12-25 小沼さん）。
// ⚠ 働いた日がある人は「CSVでまとめて入れる」の欄が先に出る。その欄に処理が付いて写真が縮まず、
//   本番の受付（約1MB）に断られていた（413）。CSVの欄が出る状態・出ない状態の両方で見る。
import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import { ACCOUNTS, login, watch } from './helpers.mjs';

const db = resolve(process.cwd(), '..', '..', 'storage', 'e2e', 'e2e.sqlite');
const month = (back) => {
  const d = new Date();
  d.setDate(1);
  d.setMonth(d.getMonth() - back);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

/** 試験用DBのコピーに、その月の1日の確定アサインを1件だけ用意する（worked=false なら、その月のアサインを無しにする）。 */
function prepareMonth(ym, worked) {
  execFileSync(process.env.PHP_BIN || 'php', ['-r', `
    $d = new PDO("sqlite:".$argv[1]); $d->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $q = $d->prepare("SELECT id FROM people WHERE email = ?"); $q->execute([$argv[2]]); $me = $q->fetchColumn();
    $day = $argv[3]."-01";
    $d->prepare("DELETE FROM assignments WHERE staff_id = ? AND date LIKE ?")->execute([$me, $argv[3]."%"]);
    if ($argv[4] === "1") {
      $p = $d->query("SELECT id FROM projects ORDER BY id LIMIT 1")->fetchColumn();
      $d->prepare("UPDATE projects SET start_date = ? WHERE id = ?")->execute([$day, $p]);
      $d->prepare("INSERT INTO assignments (project_id, staff_id, role, status, date) VALUES (?, ?, ?, ?, ?)")->execute([$p, $me, "FC", "確定", $day]);
    }`, db, ACCOUNTS.staff, ym, worked ? '1' : '0'], { stdio: 'inherit' });
}

for (const [label, back, worked] of [['働いた日がある月（CSVの欄が出る）', 1, true], ['働いた日が無い月（CSVの欄が出ない）', 2, false]]) {
  test(`立替の大きい写真は小さくして送る：${label}`, async ({ page }) => {
    const problems = watch(page);
    const ym = month(back);
    prepareMonth(ym, worked);
    await login(page, 'staff');
    await page.goto(`/staff/invoice?ym=${ym}`);
    await expect(page.locator('form[action="/staff/invoice/csv"]')).toHaveCount(worked ? 1 : 0);

    await page.locator('#expenses > summary').click();
    const form = page.locator('#expenses form[action="/staff/invoice/expense"]');
    const memo = `写真の試験${ym}`;
    await form.locator('[name=date]').fill(`${ym}-01`);
    await form.locator('[name=amount]').fill('500');
    await form.locator('[name=memo]').fill(memo);
    // スマホの写真くらい（4000×3000・1MBより大きい）の画像を画面の中で作って選ぶ。
    const original = await form.locator('[name=photo]').evaluate(async (input) => {
      const c = document.createElement('canvas');
      c.width = 4000; c.height = 3000;
      const x = c.getContext('2d');
      x.fillStyle = '#eee'; x.fillRect(0, 0, c.width, c.height);
      x.font = '40px sans-serif';
      for (let i = 0; i < 6000; i++) {
        x.fillStyle = `hsl(${i % 360},50%,${20 + (i % 60)}%)`;
        x.fillText('レシート' + i, (i * 977) % 4000, (i * 613) % 3000);
      }
      const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.95));
      const dt = new DataTransfer();
      dt.items.add(new File([blob], 'receipt.jpg', { type: 'image/jpeg' }));
      input.files = dt.files;
      return blob.size;
    });
    expect(original, '試験の写真が小さすぎる').toBeGreaterThan(1024 * 1024);

    const [req] = await Promise.all([
      page.waitForRequest((r) => r.method() === 'POST' && r.url().endsWith('/staff/invoice/expense')),
      form.locator('button[type=submit]').click(),
    ]);
    const sent = Number((await req.allHeaders())['content-length']);
    expect(sent, '写真が縮まずに送られた').toBeGreaterThan(0);
    expect(sent, '写真が縮まずに送られた').toBeLessThan(1024 * 1024);

    // 開き直しても残っている・写真が開ける
    await page.waitForLoadState();
    await page.goto(`/staff/invoice?ym=${ym}`);
    await page.locator('#expenses > summary').click();
    const row = page.locator('#expenses .iv-ex', { hasText: memo });
    await expect(row).toHaveCount(1);
    const photo = await page.request.get(await row.locator('a[href*="/staff/invoice/photo/"]').getAttribute('href'));
    expect(photo.status()).toBe(200);
    expect(problems, 'JSのエラー・500').toEqual([]);
  });
}
