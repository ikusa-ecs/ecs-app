// Salesforce受信箱を社員で使う（2026-12-22 小沼さん「社員なら見れるの設定でいい」）。
// 見本の商談（php artisan ecs:sf-sample）を試験用DBに入れて、ほかの人の商談の確認→見送り→戻す→登録 を実際に押す。
import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import { login, watch } from './helpers.mjs';

const root = resolve(import.meta.dirname, '..', '..', '..');

test('社員：受信箱でほかの人の商談を、確認してから見送り・戻す・登録できる', async ({ page }) => {
  // ⚠ 必ず試験用DB（コピー）に入れる。ふだんの手元DBには入れない。
  execFileSync(process.env.PHP_BIN || 'php', ['artisan', 'ecs:sf-sample'], {
    cwd: root,
    env: { ...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: resolve(root, 'storage/e2e/e2e.sqlite'), CHATWORK_TOKEN: '' },
  });
  await login(page, 'employee');
  const problems = watch(page);
  await page.goto('/sf-inbox?show=waiting');
  await expect(page.locator('#sfBulk')).toHaveCount(0);        // まとめて操作は出ない
  await expect(page.locator('.sfx-pick')).toHaveCount(0);
  // メニューの場所は「カレンダー未登録の案件」のすぐ上（2026-12-22 小沼さん）
  await expect(page.locator('a[href="/sf-inbox"] + a[href="/calendar-unregistered"]')).toHaveCount(1);
  await expect(page.locator('a[href="/sf-inbox"]', { hasText: 'Salesforce受信箱' })).toHaveCount(1);
  await page.screenshot({ path: '../../storage/e2e/sf-inbox-menu.png' });

  // 拠点が未選択の商談（拠点が分からない商談）でも、見送りは止められずに確認が出る。
  // ⚠ 手元の名簿に見本の営業担当がいると拠点が自動で決まるので、ここで「未選択・必須」の形にしておく。
  const card = page.locator('.si-card', { hasText: '【見本】サンプル大学' }).first();
  const id = await card.getAttribute('id');
  const it = page.locator('#' + id);
  await it.locator('select[name="office"]').evaluate((s) => { s.required = true; s.add(new Option('選んでください', ''), 0); s.value = ''; });
  const skip = it.locator('button[data-sfx-ask]', { hasText: '見送り' });
  await skip.click();
  await expect(it.getByText('の商談です。見送りますか？')).toBeVisible();
  await expect(skip).toBeHidden();
  await it.locator('[data-sfx-no]:visible').click();           // やめる → 何も起きない
  await expect(skip).toBeVisible();
  await skip.click();
  await it.locator('[data-sfx-yes]:visible').click();
  await expect(page.locator('.si-flash.ok', { hasText: '見送りにしました' })).toBeVisible();
  await expect(it).toHaveCount(0);

  // 戻す
  await page.goto('/sf-inbox?show=skipped');
  await it.getByRole('button', { name: '取り込み待ちに戻す' }).click();
  await expect(page.locator('.si-flash.ok', { hasText: '取り込み待ちに戻しました' })).toBeVisible();

  // 登録（拠点を選んでから・確認に「だれの商談か」が出る）
  await page.goto('/sf-inbox?show=waiting');
  await it.locator('select[name="office"]').selectOption('東京');
  await it.locator('button[data-sfx-ask]', { hasText: '案件として登録' }).click();
  await expect(it.getByText('の商談です。登録しますか？')).toBeVisible();
  await page.screenshot({ path: '../../storage/e2e/sf-inbox-employee.png' });
  await it.locator('[data-sfx-yes]:visible').click();
  await expect(it).toHaveCount(0);
  await page.goto('/sf-inbox?show=registered');
  await expect(it.getByText('登録した案件を開く')).toBeVisible();

  // 案件名で探す（登録ずみでも見つかる）
  await page.fill('input[name=q][type=search]', 'サンプル大学');
  await page.getByRole('button', { name: '探す' }).click();
  await expect(it).toBeVisible();
  await expect(page.locator('.si-card', { hasText: 'サンプル商事' })).toHaveCount(0);
  await page.screenshot({ path: '../../storage/e2e/sf-inbox-search.png' });
  expect(problems).toEqual([]);
});
