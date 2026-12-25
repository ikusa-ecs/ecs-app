// 巻き取りを付けると、車・音響の選択肢が巻き取った拠点のものに変わる（🐞#24）／ヘルプだけの案件の見え方（🐞#22）／
// 「不具合を報告」は左メニュー・マイメニューで絞っていても、スクロールしても見える（🐞#27）（2026-12-25）。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

const picks = (page, id) => page.locator(`#${id} input[type=checkbox]`).evaluateAll((a) => a.map((c) => c.value));
const has = (list, word) => list.some((v) => v.includes(word));

test('巻き取り ⇔ ヘルプで車の選択肢が変わる → アサイン表の色とD未定', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/project-form');
  // 手元のデータでは拠点の選択肢が同じことがあるので、名古屋だけ違う一覧にしてから試す。
  await page.evaluate(() => { window.ECS_OFFICE_OPTIONS['名古屋'] = { ...window.ECS_OFFICE_OPTIONS['名古屋'], transport: ['電車', 'レンタカー'] }; });
  await page.selectOption('#officeSel', '名古屋');
  expect(has(await picks(page, 'transportPick'), 'IKUSAカー'), '名古屋にはIKUSAカーが無いはず').toBe(false);

  const row = page.locator('#sharePick [data-share-office="東京"]');
  const cb = row.locator('input[type=checkbox]');
  const kind = row.locator('select');
  // 区分の欄はチェックを付けてから選べる。隠れた折りたたみの中でも動くように、画面と同じ出来事を起こす。
  await cb.evaluate((el) => { el.checked = true; el.dispatchEvent(new Event('change', { bubbles: true })); });
  expect(has(await picks(page, 'transportPick'), 'IKUSAカー'), '巻き取りで東京の車が出ない').toBe(true);

  // 選んだものは、切り替えても消えない・外したものは戻らない
  const v = '電車';
  await page.locator(`#transportPick input[value="${v}"]`).evaluate((el) => el.click());
  const setKind = (k) => kind.evaluate((el, x) => { el.value = x; el.dispatchEvent(new Event('change', { bubbles: true })); }, k);
  await setKind('ヘルプ');
  expect(has(await picks(page, 'transportPick'), 'IKUSAカー'), 'ヘルプなら名古屋のまま').toBe(false);
  await expect(page.locator('#transportSel')).toHaveValue(v);
  await page.locator(`#transportPick input[value="${v}"]`).evaluate((el) => el.click());
  await setKind('巻き取り');
  await expect(page.locator('#transportSel')).toHaveValue('');
  await setKind('ヘルプ');

  await page.fill('#contentSearch', '水合戦');
  await page.waitForTimeout(300);
  await page.locator('#contentSuggest .item').first().dispatchEvent('mousedown');
  await page.fill('#startDate', '2027-03-11');
  await page.fill('#requiredCount', '4');
  await page.fill('#client', 'E2Eヘルプ' + Date.now().toString().slice(-6));
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  const id = ((await page.locator('body').innerText()).match(/（ID: ([^）]+)）/) || [])[1];
  expect(id, '案件を登録できていない').toBeTruthy();

  const card = page.locator(`#sheetRow .acard[data-project="${id}"]`);
  await page.goto('/assign-sheet?month=2027-03&office=' + encodeURIComponent('東京'));
  await expect(card.locator('.acard-head')).toHaveClass(/t-help/);
  await expect(card).not.toContainText('D未定');
  await card.screenshot({ path: '../../storage/e2e/help-tokyo.png' });
  await page.goto('/assign-sheet?month=2027-03&office=' + encodeURIComponent('名古屋'));
  await expect(card.locator('.acard-head')).not.toHaveClass(/t-help/);
  await expect(card).toContainText('D未定');
  expect(problems).toEqual([]);
});

test('不具合のボタンは左メニュー・マイメニューで絞っていても、スクロールしても押せる', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/my-menu');
  const csrf = await page.evaluate(() => document.querySelector('#mmForm input[name=_token]').value);
  const save = (keys) => page.request.post('/my-menu', { form: { _token: csrf, keys: JSON.stringify(keys) } });
  try {
    for (const keys of [[], ['/projects']]) {
      expect((await save(keys)).ok()).toBeTruthy();
      for (const [w, h] of [[1400, 900], [375, 812]]) {
        await page.setViewportSize({ width: w, height: h });
        await page.goto('/guide');
        await page.goto('/projects');
        await page.evaluate(() => { document.body.style.minHeight = '4000px'; window.scrollTo(0, 1500); });
        if (w < 720) { await page.evaluate(() => window.scrollTo(0, 0)); await page.click('.nav-toggle'); }
        const b = page.locator('.sidebar a[data-menu-key="popup:bug-report"]:visible');
        await expect(b).toHaveCount(1);
        await b.scrollIntoViewIfNeeded();
        await expect(b).toBeInViewport({ ratio: 1 });
        await page.screenshot({ path: `../../storage/e2e/bug-${w}-${keys.length}.png` });
        await b.click();
        await expect(page.locator('#ecsBugText')).toBeVisible();
      }
    }
    await page.setViewportSize({ width: 1400, height: 900 });
    await page.goto('/my-menu');
    const row = page.locator('#mmMine li[data-key="popup:bug-report"]');
    await expect(row).toContainText('必須');
    await expect(page.locator('#mmMine li').last()).toHaveAttribute('data-key', 'popup:bug-report');
  } finally { await save([]); }
  expect(problems).toEqual([]);
});
