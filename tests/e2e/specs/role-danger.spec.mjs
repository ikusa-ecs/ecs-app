// 人を入れても役割は「未定」（FBシート No.36）・危険日は連日と巻き取り先も見る（説明会）（2026-12-25）。
import { test, expect } from '@playwright/test';
import { login, watch } from './helpers.mjs';

test('日別ボード：名簿からも候補の＋からも、役割は未定で入る', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/project-form');
  await page.fill('#contentSearch', '水合戦');
  await page.waitForTimeout(300);
  await page.locator('#contentSuggest .item').first().dispatchEvent('mousedown');
  await page.fill('#startDate', '2027-04-14');
  await page.fill('#requiredCount', '5');
  await page.fill('#client', 'E2E役割' + Date.now().toString().slice(-6));
  await Promise.all([page.waitForURL(/project-form\?project=/), page.click('button:has-text("確定")')]);
  const pid = new URL(page.url()).searchParams.get('project');

  await page.goto('/assign?from=2027-04-14');
  const sent = [];
  page.on('request', (r) => { if (r.url().endsWith('/entries/assign')) sent.push(r.postDataJSON()); });
  const ids = await page.evaluate((pid) => {
    if (!cases.some((c) => c.id === pid)) return null;
    const two = window.ECS_ROSTER.filter((p) => p.role === 'staff').slice(0, 2);
    addRosterMember(pid, two[0].id);
    addCandidate(pid, two[1].id, encodeURIComponent(two[1].name), '-', encodeURIComponent('MC'), '');
    editing.add(pid); render();
    return two.map((p) => p.id);
  }, pid);
  expect(ids, '日別ボードに案件が出ていない').not.toBeNull();
  await expect.poll(() => sent.length).toBe(2);
  expect(sent.map((b) => b.role)).toEqual(['', '']);
  const shown = await page.evaluate((pid) => cases.find((c) => c.id === pid).assigned.map((m) => {
    const d = document.createElement('div'); d.innerHTML = posCellHtml(cases.find((c) => c.id === pid), m);
    return d.querySelector('select').selectedOptions[0].textContent;
  }), pid);
  expect(shown).toEqual(['未定', '未定']);
  await page.waitForLoadState('networkidle');
  // 役割を選べば、その役割で保存される
  await page.evaluate(([pid, id]) => changeMemberPos(pid, id, 'OP'), [pid, ids[0]]);
  await page.waitForLoadState('networkidle');
  await page.goto('/assign?from=2027-04-14');
  expect(await page.evaluate((pid) => cases.find((c) => c.id === pid).assigned.map((m) => m.roleCode).sort(), pid)).toEqual(['', 'OP']);
  expect(problems).toEqual([]);
});

test('案件登録：危険日は、連日の2日目と巻き取りをお願いする拠点でも知らせる', async ({ page }) => {
  const errors = [], asked = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('dialog', async (d) => { asked.push(d.message()); await d.dismiss(); });
  await login(page, 'admin');
  await page.goto('/project-form');
  await page.selectOption('#officeSel', '東京');
  await page.evaluate(() => {
    const busy = (g) => [1, 2, 3, 4, 5].map((i) => ({ scale: '小型', fmt: 'real', need: 3, name: 'x' + i, group: g }));
    window.ECS_DAY_LOAD = { '2027-04-21': busy('東京'), '2027-04-20': busy('大阪') };
  });
  const hint = page.locator('#dangerHint');
  await page.fill('#startDate', '2027-04-20');
  await page.locator('#startDate').dispatchEvent('change');
  await expect(hint).not.toHaveClass(/warn/);
  expect(await page.evaluate(() => confirmDanger())).toBe(true);

  // 連日の2日目が危険日
  await page.evaluate(() => { const s = document.getElementById('hasSeries'); s.checked = true; toggleSeries(); });
  await page.locator('#seriesDates input[type=date]').first().fill('2027-04-21');
  await page.locator('#seriesDates input[type=date]').first().dispatchEvent('change');
  await expect(hint).toHaveClass(/warn/);
  await expect(hint).toContainText('04/21（東京）');
  expect(await page.evaluate(() => confirmDanger())).toBe(false);
  expect(asked.pop()).toContain('【2027-04-21・東京】');
  await page.locator('#seriesDates button').first().click();
  await expect(hint).not.toHaveClass(/warn/);

  // 大阪に巻き取りをお願い＝大阪の忙しさも見る。ヘルプなら見ない
  await page.evaluate(() => { const c = document.querySelector('[data-share-office="大阪"] input'); c.checked = true; c.dispatchEvent(new Event('change', { bubbles: true })); });
  await expect(hint).toContainText('04/20（大阪）');
  expect(await page.evaluate(() => confirmDanger())).toBe(false);
  expect(asked.pop()).toContain('【2027-04-20・大阪】');
  await page.evaluate(() => { const s = document.querySelector('[data-share-office="大阪"] select'); s.value = 'ヘルプ'; s.dispatchEvent(new Event('change', { bubbles: true })); });
  await expect(hint).not.toHaveClass(/warn/);
  expect(errors).toEqual([]);
});
