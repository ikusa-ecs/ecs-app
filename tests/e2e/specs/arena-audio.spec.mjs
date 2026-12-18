// 案件登録：実施形態を「ARENA場所貸し」にすると、音響機材が空なら「会場音響」にチェックが入る（2026-12-18 小沼さん）。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

test('ARENA場所貸しを選ぶと音響機材に会場音響が入る・選んである音響は変えない', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/project-form');
  await expect(page.locator('#audioSel')).toHaveValue('');
  await page.selectOption('#format', 'ARENA場所貸し');
  await expect(page.locator('#audioSel')).toHaveValue('会場音響');
  await expect(page.locator('#audioPick input[value="会場音響"]')).toBeChecked();

  // 一度別の音響にしてから選び直しても、上書きしない。
  await page.locator('#audioPick input[value="会場音響"]').uncheck();
  await page.locator('#audioPick input[value="CLASSIC PRO中"]').check();
  await page.selectOption('#format', 'リアル');
  await page.selectOption('#format', 'ARENA場所貸し');
  await expect(page.locator('#audioSel')).toHaveValue('CLASSIC PRO中');
  expect(problems, 'JSのエラー・500').toEqual([]);
});
