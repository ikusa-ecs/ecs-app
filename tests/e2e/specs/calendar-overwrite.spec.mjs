// つないだ予定の「↻ カレンダーも直す」（2026-12-23 小沼さん）。
// 手元ではGoogleにつながらないので、サーバーの返事だけにせものにして、画面のボタン・確認の窓・送る中身を確かめる。
import { test, expect } from '@playwright/test';
import { login } from './helpers.mjs';

test('登録済みの一覧：手で作った予定は、確認で「OK」したときだけ上書きする', async ({ page }) => {
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await login(page, 'admin');
  await page.goto('/calendar-registered');
  await expect(page.locator('h1').first()).toContainText('カレンダー登録済みの案件');

  // 直すものがある行を1つ用意する（手元のDBに登録済みの案件があるとは限らないため）
  await page.evaluate(() => {
    window.ECS_GCAL = { configured: true, linked: true };
    window.ECS_CAL_STATES = { 'P-e2e': { state: 'stale', reason: '', label: '' }, 'P-done': { state: 'done', reason: '', label: '' } };
    const box = document.createElement('div');
    box.id = 'e2e';
    box.innerHTML = window.ECSCal.cell('P-e2e') + window.ECSCal.cell('P-done');
    document.querySelector('.cu-intro').after(box);
  });
  await expect(page.locator('#e2e button')).toHaveCount(1);     // 直すものが無い案件には出ない

  const sent = [];
  await page.route('**/project-calendar/P-e2e/register', async (route) => {
    const body = route.request().postDataJSON();
    sent.push(body.confirmed);
    await route.fulfill({ json: body.confirmed
      ? { ok: true, ask: false, updated: 1, failed: 0, state: { state: 'done', reason: '', label: '12/23 テスト', handLinked: true } }
      : { ok: true, ask: false, confirm: true, changes: [{ where: '拠点のイベントカレンダー（終日）', before: '式典運営', beforeWhen: '2/12（終日）', after: '格付け', afterWhen: '2/12（終日）' }] } });
  });
  const says = [];
  let answer = false;
  page.on('dialog', async (d) => { says.push(d.message()); await (answer ? d.accept() : d.dismiss()); });

  const btn = page.locator('#e2e').getByRole('button', { name: '↻ カレンダーも直す' });
  await btn.click();                                            // 「キャンセル」→ 上書きしない・ボタンは残る
  await expect.poll(() => says.length).toBe(1);
  expect(says[0]).toContain('手で作った予定を上書きします');
  expect(says[0]).toContain('今：式典運営');
  expect(says[0]).toContain('→ 格付け');
  await expect(btn).toBeEnabled();
  expect(sent).toEqual([false]);

  answer = true;
  await btn.click();                                            // 「OK」→ 上書き
  await expect(page.locator('#e2e')).toContainText('カレンダー登録ずみ（手でつないだ・12/23 テスト）');
  expect(sent).toEqual([false, false, true]);
  expect(errors).toEqual([]);
});
