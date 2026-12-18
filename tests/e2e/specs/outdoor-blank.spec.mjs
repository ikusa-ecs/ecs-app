// 案件登録：屋内/屋外は、はじめはどちらも選ばれていない（2026-12-18 小沼さん）。選べば保存され、開き直すと残っている。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

test('屋内/屋外は最初どちらも未選択・選んで保存すると開き直しても残る', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/project-form');
  await expect(page.locator('input[name="outdoor"]:checked')).toHaveCount(0);
  await expect(page.locator('body')).not.toContainText('{{--');

  const stamp = 'E2E' + Date.now().toString().slice(-6);
  await page.fill('#contentSearch', '水合戦');
  await page.waitForTimeout(300);
  await page.locator('#contentSuggest .item').first().dispatchEvent('mousedown');
  await page.fill('#startDate', '2027-03-11');
  await page.fill('#requiredCount', '5');
  await page.fill('#client', stamp + '株式会社');
  await page.check('input[name="outdoor"][value="屋内"]');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  const m = (await page.locator('body').innerText()).match(/（ID: ([^）]+)）/);
  expect(m, '登録できていない').toBeTruthy();
  await page.goto('/project-form?project=' + encodeURIComponent(m[1]));
  await expect(page.locator('input[name="outdoor"][value="屋内"]')).toBeChecked();
  expect(problems, 'JSのエラー・500').toEqual([]);
});
