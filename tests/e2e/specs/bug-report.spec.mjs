// 「🐞 不具合を報告」ボタン → 送る → エラーの見張りの一覧に出る（2026-12-14）。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

test('🐞 不具合を報告 → 一覧に出る（社員・スタッフ）', async ({ page }) => {
  const problems = watch(page);
  const word = '通し試験の報告 ' + Date.now();

  await login(page, 'staff');
  await page.goto('/staff-portal');
  // スタッフ画面のボタンはマイページのタブの中（見えていないことがある）なので、押す処理を直接呼ぶ
  await page.evaluate(() => document.getElementById('ecsBugBtn').click());
  await page.fill('#ecsBugText', word + '（スタッフ）');
  await page.click('#ecsBugSend');
  await expect(page.locator('#ecsBugMsg')).toContainText('届きました');

  await page.context().clearCookies();
  await login(page, 'admin');
  await page.goto('/projects');
  await page.click('#ecsBugBtn');
  await page.fill('#ecsBugText', word + '（社員）');
  await page.click('#ecsBugSend');
  await expect(page.locator('#ecsBugMsg')).toContainText('届きました');

  await page.goto('/error-reports?kind=report');
  await expect(page.locator('body')).toContainText(word + '（スタッフ）');
  await expect(page.locator('body')).toContainText(word + '（社員）');
  expect(problems).toEqual([]);
});
