// 共通設定：上の「どの拠点の設定を編集しますか」で選んだ拠点の画面に切り替わる（2026-12-18 小沼さん）。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

test('共通設定：拠点を切り替えると、拠点ごとの欄がその拠点の行だけになる', async ({ page }) => {
  await login(page, 'admin');
  const problems = watch(page);
  await page.goto('/settings?office=' + encodeURIComponent('大阪'));
  // 見出しの札に拠点名が入る（JS）
  await expect(page.locator('.js-set-office').first()).toHaveText('大阪');
  // 拠点ごとの表は大阪の行だけ見える（見出しはたたまれているので、まず全部開く）
  await page.getByRole('button', { name: 'すべて開く' }).click();
  const visibleOffices = await page.locator('tr[data-set-office]:visible').evaluateAll((trs) => [...new Set(trs.map((t) => t.dataset.setOffice))]);
  expect(visibleOffices).toEqual(['大阪']);
  // 切り替え → 東京（2026-12-21 から選択欄ではなくボタン）
  await expect(page.locator('#setOfficeBtns a.active')).toHaveText('大阪');
  await page.locator('#setOfficeBtns').getByRole('link', { name: '東京', exact: true }).click();
  await page.waitForURL(/office=%E6%9D%B1%E4%BA%AC|office=東京/);
  await expect(page.locator('.js-set-office').first()).toHaveText('東京');
  await expect(page.locator('#setOfficeBtns a.active')).toHaveText('東京');
  await page.getByRole('button', { name: 'すべて開く' }).click();
  const after = await page.locator('tr[data-set-office]:visible').evaluateAll((trs) => [...new Set(trs.map((t) => t.dataset.setOffice))]);
  expect(after).toEqual(['東京']);
  await page.locator('tr[data-set-office]:visible').last().scrollIntoViewIfNeeded();
  await page.screenshot({ path: '../../storage/e2e/settings-office-tokyo.png' });
  expect(problems).toEqual([]);
});

// 日程の変更・他の拠点へのお願いの知らせ（2026-12-25 小沼さん）。
test('共通設定：「日程の変更・他の拠点へのお願い」の部屋と、拠点のアサイン担当を保存できる', async ({ page }) => {
  await login(page, 'admin');
  const problems = watch(page);
  const open = async (office) => {
    await page.goto('/settings?office=' + encodeURIComponent(office));
    await page.getByRole('button', { name: 'すべて開く' }).click();
  };
  const chips = page.locator('.cw-chips[data-kind="project_change@大阪"]');
  await open('大阪');
  // 部屋の番号は［全拠点共通］の欄。いまの画面では隠れていても、一緒に送られる
  await page.locator('input[name="rooms[project_change]"]').evaluate((el) => { el.value = '123456'; });
  const name = await page.evaluate(() => (window.ECS_CW_PEOPLE.find((p) => p.hasId) || {}).name);
  expect(name, 'チャットワークIDのある社員がいない').toBeTruthy();
  const box = page.locator('.cw-ment', { has: chips });
  await expect(box).toBeVisible();
  await box.locator('.cw-add-input').fill(name);
  await box.getByRole('button', { name: '追加' }).click();
  await expect(chips.locator('.cw-chip')).toHaveCount(1);
  await Promise.all([page.waitForNavigation(), page.locator('form[action="/settings/chatwork-rooms"] button[type=submit]').first().click()]);
  await open('大阪');
  await expect(chips.locator('.cw-chip')).toHaveCount(1);
  await expect(page.locator('input[name="rooms[project_change]"]')).toHaveValue('123456');
  await open('東京');
  await expect(box).toBeHidden();
  expect(problems).toEqual([]);
});
