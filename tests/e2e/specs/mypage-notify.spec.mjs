// マイページの通知設定（3つのスイッチ）と「新人スタッフの初回フォロー所感」の枠が、
// 画面のプログラムを止めずに出て、スイッチの保存が送られるかを確かめる（2026-12-22）。
// ⚠ 通し試験の管理者（test@ecs.local）は「DBに無いテスト用ログイン」なので、保存しても残らない。
//   ここでは「送った中身」と「200が返る」までを見る（残るかは PHPUnit の MyNotifySwitchesTest で見ている）。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

test('マイページ：通知スイッチの保存が送られる・所感の枠が出る', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/mypage');
  await expect(page.locator('text=通知設定').first()).toBeVisible();
  await expect(page.locator('text=新人スタッフの初回フォロー所感').first()).toBeVisible();

  await page.evaluate(() => { document.getElementById('ntAssign').checked = true; });
  const [res] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/mypage/notify')),
    page.click('button:has-text("この内容で保存する")'),
  ]);
  expect(res.status()).toBe(200);
  expect(JSON.parse(res.request().postData() || '{}')).toEqual({ follow: false, assign: true, deadline: false });
  await expect(page.locator('#ntSaved')).toBeVisible();

  expect(problems).toEqual([]);
});
