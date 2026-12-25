// 氏名や案件名に ' や < が入っていても、ボタンが押せて、正しい中身で保存されるか（2026-12-25）。
// onclick に名前を直に書く形から、data-* で渡す形へ変えた所を実際に押す。
import { test, expect } from '@playwright/test';
import { login, watch } from '../specs/helpers.mjs';

test('日別ボード：候補の＋で入れる・×で外す・空き枠の＋', async ({ page }) => {
  const problems = watch(page);
  const sent = [];
  page.on('request', (r) => { if (r.url().endsWith('/entries/assign')) sent.push(r.postDataJSON()); });
  await login(page, 'admin');
  await page.goto('/assign?office=all');
  // 候補のいる案件を1つ選んで、手動編集にする
  const pid = await page.evaluate(() => {
    for (const c of cases) {
      editing.add(c.id); render();
      if (document.querySelector(`.c-add[onclick*="'${c.id}'"][data-sid]:not([data-sid=""])`)) return c.id;
      editing.delete(c.id);
    }
    return null;
  });
  expect(pid, '候補のいる案件が無い').not.toBeNull();

  const add = page.locator(`.c-add[onclick*="'${pid}'"]`).first();
  const [sid, name] = await add.evaluate((b) => [b.dataset.sid, b.dataset.name]);
  expect(name).toContain('<xp-x');
  await add.click();
  await expect.poll(() => sent.length).toBe(1);
  expect(sent[0]).toMatchObject({ project_id: pid, staff_id: sid });
  const inCase = () => page.evaluate(([p, s]) => cases.find((c) => c.id === p).assigned.filter((m) => String(m.id) === s).map((m) => m.name), [pid, sid]);
  expect(await inCase()).toEqual([name]);
  await page.waitForLoadState('networkidle');

  await page.locator(`.m-x[data-key="${sid}"][onclick*="'${pid}'"]`).first().click();
  await expect.poll(() => sent.length).toBe(2);
  expect(sent[1]).toMatchObject({ project_id: pid, staff_id: sid, action: 'unassign' });
  expect(await inCase()).toEqual([]);

  const slot = page.locator('button.mini[data-role][onclick*="slotOpen"]').first();
  if (await slot.count()) {
    const role = await slot.getAttribute('data-role');
    await slot.click();
    expect(await page.evaluate(() => PICK.role)).toBe(role);
  }
  expect(await page.locator('xp-x').count()).toBe(0);
  expect(problems).toEqual([]);
});

test('案件登録：候補のコンテンツを押すと、その名前のまま入る', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/project-form');
  await page.fill('#contentSearch', '水合戦');
  await page.waitForTimeout(300);
  const item = page.locator('#contentSuggest .item[data-name*="xp-x"]').first();
  const name = await item.getAttribute('data-name');
  await item.dispatchEvent('mousedown');
  expect(await page.evaluate(() => selectedContents)).toEqual([name]);
  await expect(page.locator('#contentBox')).toContainText(name);
  expect(await page.locator('xp-x').count()).toBe(0);
  expect(problems).toEqual([]);
});

test('D決め・マスタ・新人・サイズ：押したときに名前が文字のまま出る', async ({ page }) => {
  const errs = [], asked = [];
  page.on('pageerror', (e) => errs.push(e.message));
  page.on('dialog', async (d) => { asked.push(d.message()); await d.dismiss(); });
  await login(page, 'admin');

  await page.goto('/assign-director');
  await page.locator('.emp-chip[onclick*="openPick"]').first().click();
  expect(await page.locator('xp-x').count(), 'D決めの吹き出し').toBe(0);

  await page.goto('/masters');
  const del = page.locator('button[data-name][onclick*="を削除しますか"]').first();
  const name = await del.getAttribute('data-name');
  await del.evaluate((b) => b.click());
  expect(asked.pop()).toContain(name);

  await page.goto('/rookies');
  const f = page.locator('form[data-msg][onsubmit*="confirm"]').first();
  if (await f.count()) {
    const msg = await f.getAttribute('data-msg');
    await f.evaluate((x) => x.requestSubmit());
    expect(asked.pop()).toBe(msg);
  }

  await page.goto('/sizes');
  const box = page.locator('.sz-pick[data-pid], [data-pid] .sz-pick').first();
  if (await box.count()) await box.evaluate((b) => b.click());
  await page.waitForTimeout(500);
  expect(await page.locator('xp-x').count(), 'サイズ').toBe(0);
  expect(errs).toEqual([]);
});
