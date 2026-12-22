// 案件の登録・編集を「確定」まで押して、本当に保存されたかを開き直して確かめる（2026-12-14）。
// きっかけ＝12/4〜14、案件編集の「確定」で開催日・人数が送られず保存されなかった（画面では入っていた）。
import { test, expect } from '@playwright/test';
import { login, watch, orphanFields } from './helpers.mjs';

async function pickContent(page, name) {
  await page.fill('#contentSearch', name);
  await page.waitForTimeout(300);
  const item = page.locator('#contentSuggest .item').first();
  await item.dispatchEvent('mousedown');
  await expect(page.locator('#contentBox')).toContainText(name);
}

test('新しい案件を登録 → 一覧に出る → 編集で開催日・人数・備考を変えて確定 → 開き直すと変わっている', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');

  // ---- 登録 ----
  await page.goto('/project-form');
  expect(await orphanFields(page, '#projForm'), 'フォームの外にこぼれた欄（確定で送られない）').toEqual([]);
  const stamp = 'E2E' + Date.now().toString().slice(-6);
  await pickContent(page, '水合戦');
  await page.fill('#startDate', '2027-03-10');
  await page.fill('#requiredCount', '7');
  await page.fill('#client', stamp + '株式会社');
  await page.fill('textarea[name="note"]', '通し試験 ' + stamp);
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  // 新しく登録したら、その案件の編集画面に移る（2026-12-21・ドライブ／カレンダーをそのまま押せるように）
  await expect(page, '登録のあと案件の編集画面に移っていない（保存を断られた？）').toHaveURL(/\/project-form\?project=/);
  await expect(page.locator('#pfSavedNote'), '保存しましたの知らせが上に出ていない').toBeVisible();
  // 登録した案件のIDは「保存しました。（ID: P-…）」の知らせから読む
  const saved = await page.locator('body').innerText();
  const m = saved.match(/を「募集中」で保存しました。（ID: ([^）]+)）/);
  const id = m ? m[1] : null;
  expect(id, '登録できた知らせ（ID）が出ていない').toBeTruthy();

  // ---- 編集（開催日・人数・備考を変える）----
  await page.goto('/project-form?project=' + encodeURIComponent(id));
  expect(await orphanFields(page, '#projForm'), 'フォームの外にこぼれた欄（確定で送られない）').toEqual([]);
  await expect(page.locator('#startDate')).toHaveValue('2027-03-10');
  await page.fill('#startDate', '2027-03-12');
  await page.fill('#requiredCount', '9');
  await page.fill('textarea[name="note"]', '通し試験 直した ' + stamp);
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  await expect(page, '編集のあと一覧に戻っていない（保存を断られた？）').toHaveURL(/\/projects/);

  // ---- 開き直して確かめる ----
  await page.goto('/project-form?project=' + encodeURIComponent(id));
  await expect(page.locator('#startDate')).toHaveValue('2027-03-12');
  await expect(page.locator('#requiredCount')).toHaveValue('9');
  await expect(page.locator('textarea[name="note"]')).toHaveValue('通し試験 直した ' + stamp);
  await expect(page.locator('#saveErrorBox')).toHaveCount(0);

  expect(problems).toEqual([]);
});

test('日付未定・コンテンツ未定で確定 → 開き直してもチェックが付いていて、そのまま確定できる（2026-12-22）', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/project-form');
  const stamp = 'E2ETBD' + Date.now().toString().slice(-6);
  await page.check('#dateTbd');
  await page.check('#contentTbd');
  await page.fill('#requiredCount', '5');
  await page.fill('#client', stamp + '株式会社');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  const m = (await page.locator('body').innerText()).match(/保存しました。（ID: ([^）]+)）/);
  const id = m ? m[1] : null;
  expect(id, '未定のまま登録できていない').toBeTruthy();

  // 開き直す → 2つのチェックが戻っている
  await page.goto('/project-form?project=' + encodeURIComponent(id));
  await expect(page.locator('#dateTbd')).toBeChecked();
  await expect(page.locator('#contentTbd')).toBeChecked();
  // そのまま確定 → 赤いエラーにならず一覧へ
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  await expect(page, '開き直して確定したら断られた').toHaveURL(/\/projects/);

  // 複製で開いたときは、日付未定のチェックを勝手に付けない（開催日を入れてもらうため）
  await page.goto('/project-form?copy=' + encodeURIComponent(id));
  await expect(page.locator('#dateTbd')).not.toBeChecked();
  await expect(page.locator('#startDate')).toBeEnabled();

  expect(problems).toEqual([]);
});

test('人数を空にして確定 → 理由が赤枠で出て、打ち込んだ内容は残る', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/projects');
  const href = await page.locator('a[href*="project-form?project="]').first().getAttribute('href');
  await page.goto(href);
  await page.fill('#startDate', '2027-04-01');
  await page.fill('textarea[name="note"]', '残るかの確認');
  // 画面のチェックを通らない送り方で、サーバーに断らせる
  await page.evaluate(() => {
    document.getElementById('requiredCount').value = '';
    document.getElementById('countTentative').checked = false;
    document.getElementById('noAssign').checked = false;
    document.getElementById('intentField').value = 'publish';
    document.getElementById('contentNamesField').value = selectedContents.join(',');
    document.getElementById('projForm').submit();
  });
  await page.waitForLoadState('load');
  await expect(page.locator('#saveErrorBox')).toContainText('まだ保存されていません');
  await expect(page.locator('#startDate')).toHaveValue('2027-04-01');
  await expect(page.locator('textarea[name="note"]')).toHaveValue('残るかの確認');
});

test('社員の権限でも案件の編集を確定できる', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'employee');
  await page.goto('/projects');
  const href = await page.locator('a[href*="project-form?project="]').first().getAttribute('href');
  await page.goto(href);
  expect(await orphanFields(page, '#projForm')).toEqual([]);
  const note = '社員で保存 ' + Date.now();
  await page.fill('textarea[name="note"]', note);
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  await page.goto(href);
  await expect(page.locator('textarea[name="note"]')).toHaveValue(note);
  expect(problems).toEqual([]);
});
