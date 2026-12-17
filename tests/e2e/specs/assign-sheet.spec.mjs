// アサイン表：保存したらすぐ「✅ 保存しました」が出る・取り直すのは触ったカード1枚だけ（2026-12-17 小沼さん「保存されてるかわからない」「重い」）。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

test('アサイン表で実施形態を変える → 保存しましたが出る → 取り直しはそのカード1枚だけ（?only=）', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');

  // 試し用の案件を1つ作る（2027-03）。
  await page.goto('/project-form');
  const stamp = 'E2E' + Date.now().toString().slice(-6);
  await page.fill('#contentSearch', '水合戦');
  await page.waitForTimeout(300);
  await page.locator('#contentSuggest .item').first().dispatchEvent('mousedown');
  await page.fill('#startDate', '2027-03-10');
  await page.fill('#requiredCount', '7');
  await page.fill('#client', stamp + '株式会社');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  const m = (await page.locator('body').innerText()).match(/（ID: ([^）]+)）/);
  const id = m ? m[1] : null;
  expect(id, '案件を登録できていない').toBeTruthy();

  await page.goto('/assign-sheet?month=2027-03');
  const card = page.locator(`#sheetRow .acard[data-project="${id}"]`);
  await expect(card).toHaveCount(1);
  const total = await page.locator('#sheetRow .acard').count();

  // 裏で取りに行くURLを見張る。
  const urls = [];
  page.on('request', (r) => { if (r.url().includes('/assign-sheet?')) urls.push(r.url()); });

  const sel = card.locator('select.fmt-sel');
  const opts = await sel.locator('option').evaluateAll((os) => os.map((o) => o.value));
  const now = await sel.inputValue();
  const next = opts.find((v) => v && v !== now);
  await sel.selectOption(next);

  await expect(page.locator('#ecsToast'), '保存しましたが出ていない').toContainText('保存しました');
  await expect.poll(() => urls.length).toBeGreaterThan(0);
  expect(urls[0], '1枚だけ取りに行っていない').toContain('only=' + encodeURIComponent(id));
  // 差し替えたあとも、カードの数は同じ・選んだ形態が残っている。
  await expect(page.locator(`#sheetRow .acard[data-project="${id}"] select.fmt-sel`)).toHaveValue(next);
  await expect(page.locator('#sheetRow .acard')).toHaveCount(total);

  // 開き直しても変わっている（本当に保存された）。
  await page.reload();
  await expect(page.locator(`#sheetRow .acard[data-project="${id}"] select.fmt-sel`)).toHaveValue(next);
  expect(problems, 'JSのエラー・500').toEqual([]);
});
