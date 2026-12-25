// 案件一覧：保存を断られた（他拠点の案件など）ときに、サーバーの理由がそのまま出て、画面は元のままか（2026-12-25）。
import { test, expect } from '@playwright/test';
import { login } from './helpers.mjs';

test('アーカイブ・ケータリングを断られたら理由が出る', async ({ page }) => {
  await login(page, 'admin');
  const reason = 'この案件は他の拠点の案件です。';
  const refuse = (r) => r.fulfill({ status: 403, contentType: 'application/json', body: JSON.stringify({ ok: false, message: reason }) });
  await page.route('**/projects/archive', refuse);
  await page.route('**/projects/catering', refuse);
  const said = [];
  page.on('dialog', (d) => { said.push(d.message()); d.accept(); });
  await page.goto('/projects');

  const before = await page.evaluate(() => projects[0].archived);
  await page.evaluate(() => toggleArchive(0));
  await expect.poll(() => said.length).toBe(1);
  await page.evaluate(() => saveCatering({ id: projects[0].id, catering: '有' }));
  await expect.poll(() => said.length).toBe(2);

  expect(said).toEqual([reason, reason]);
  expect(await page.evaluate(() => projects[0].archived)).toBe(before);
});
