// マイページの通知設定（2つのスイッチ・新人フォロー所感のスイッチは 2026-12-23 に外した）と所感の案内が、
// 画面のプログラムを止めずに出て、スイッチの保存が送られるかを確かめる（2026-12-22）。
// ⚠ 通し試験の管理者（test@ecs.local）は「DBに無いテスト用ログイン」なので、保存しても残らない。
//   ここでは「送った中身」と「200が返る」までを見る（残るかは PHPUnit の MyNotifySwitchesTest で見ている）。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

test('マイページ：通知スイッチの保存が送られる・所感の案内が出る', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/mypage');
  await expect(page.locator('text=通知設定').first()).toBeVisible();
  await expect(page.locator('text=新人スタッフの初回フォロー所感').first()).toBeVisible();
  expect(await page.locator('#ntFollow').count()).toBe(0);

  await page.evaluate(() => { document.getElementById('ntAssign').checked = true; });
  const [res] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/mypage/notify')),
    page.click('button:has-text("この内容で保存する")'),
  ]);
  expect(res.status()).toBe(200);
  expect(JSON.parse(res.request().postData() || '{}')).toEqual({ assign: true, deadline: false });
  await expect(page.locator('#ntSaved')).toBeVisible();

  expect(problems).toEqual([]);
});

test('初回フォロー所感の入力画面・スタッフ名簿が、止まらず500も出ない（2026-12-23）', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/projects');
  const href = await page.locator('a[href*="project-form?project="]').first().getAttribute('href');
  const id = new URL(href, 'http://x').searchParams.get('project');
  const res = await page.goto('/first-follow/' + encodeURIComponent(id));
  expect(res.status()).toBe(200);
  await expect(page.locator('body')).toContainText('初回フォロー所感');
  await page.goto('/staff');
  expect(problems).toEqual([]);
});
