// 同じ日・同じ会社の案件を登録しようとすると知らせる（🐞#21・2026-12-25）。
import { test, expect } from '@playwright/test';
import { login } from './helpers.mjs';

test('二重の登録を知らせる：キャンセル＝登録しない・OK＝登録する・調べられないときも登録できる', async ({ page }) => {
  const errors = [], asked = [];
  let answer = true;
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('dialog', async (d) => { asked.push(d.message()); if (/同じ日・同じ会社/.test(d.message()) && !answer) await d.dismiss(); else await d.accept(); });
  const dup = () => asked.filter((m) => m.includes('同じ日・同じ会社')).length;
  await login(page, 'admin');
  const client = 'E2E重複' + Date.now().toString().slice(-6);
  const fill = async (name) => {
    await page.goto('/project-form');
    await page.fill('#contentSearch', '水合戦');
    await page.waitForTimeout(300);
    await page.locator('#contentSuggest .item').first().dispatchEvent('mousedown');
    await page.fill('#startDate', '2027-03-18');
    await page.fill('#requiredCount', '3');
    await page.fill('#client', name);
  };
  const save = () => Promise.all([page.waitForURL(/project-form\?project=/), page.click('button:has-text("確定")')]);

  await fill(client); await save();
  expect(dup(), '1件目は聞かない').toBe(0);

  await fill(client + '株式会社');
  answer = false;
  await page.click('button:has-text("確定")');
  await expect.poll(dup).toBe(1);
  await page.waitForTimeout(500);
  expect(page.url(), 'キャンセルしたのに登録された').not.toContain('project=');
  await expect(page.locator('#client'), '入れた内容が消えた').toHaveValue(client + '株式会社');
  await expect(page.locator('button:has-text("確定")').first()).toBeEnabled();

  answer = true;
  await save();
  expect(dup()).toBe(2);

  // 直すときは聞かない
  await Promise.all([page.waitForURL(/\/projects/), page.click('button:has-text("確定")')]);
  expect(dup(), '直すときに聞いた').toBe(2);

  // 調べる所が壊れていても登録できる
  await page.route('**/project-form/duplicates**', (r) => r.fulfill({ status: 500, body: 'x' }));
  await fill(client); await save();
  expect(dup()).toBe(2);
  expect(errors).toEqual([]);
});
