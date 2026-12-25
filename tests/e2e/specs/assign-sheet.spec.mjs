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

  const sel = card.locator('select.fmt');
  const opts = await sel.locator('option').evaluateAll((os) => os.map((o) => o.value));
  const now = await sel.inputValue();
  const next = opts.find((v) => v && v !== now);
  await sel.selectOption(next);

  await expect(page.locator('#ecsToast'), '保存しましたが出ていない').toContainText('保存しました');
  await expect.poll(() => urls.length).toBeGreaterThan(0);
  expect(urls[0], '1枚だけ取りに行っていない').toContain('only=' + encodeURIComponent(id));
  // 差し替えたあとも、カードの数は同じ・選んだ形態が残っている。
  await expect(page.locator(`#sheetRow .acard[data-project="${id}"] select.fmt`)).toHaveValue(next);
  await expect(page.locator('#sheetRow .acard')).toHaveCount(total);

  // 開き直しても変わっている（本当に保存された）。
  await page.reload();
  await expect(page.locator(`#sheetRow .acard[data-project="${id}"] select.fmt`)).toHaveValue(next);
  expect(problems, 'JSのエラー・500').toEqual([]);
});

// 値を1回押すと、その欄だけ入力に変わる（2026-12-25 馬場さん・🐞28）。
test('アサイン表：値を押すとその欄だけ直せる（保存・続けて別の欄・Esc・見るだけの人）', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.goto('/project-form');
  await page.fill('#contentSearch', '水合戦');
  await page.waitForTimeout(300);
  await page.locator('#contentSuggest .item').first().dispatchEvent('mousedown');
  await page.fill('#startDate', '2027-03-11');
  await page.fill('#requiredCount', '7');
  await page.fill('#client', 'E2Eワンクリック株式会社');
  await Promise.all([page.waitForNavigation(), page.click('button:has-text("確定")')]);
  const id = ((await page.locator('body').innerText()).match(/（ID: ([^）]+)）/) || [])[1];
  expect(id, '案件を登録できていない').toBeTruthy();

  await page.goto('/assign-sheet?month=2027-03');
  const card = page.locator(`#sheetRow .acard[data-project="${id}"]`);
  const row = (lbl) => card.locator('.pe-row').filter({ has: page.locator(`.lbl:text-is("${lbl}")`) });
  const saves = [];
  page.on('request', (r) => { if (r.url().endsWith('/assign-sheet/project')) saves.push(r.postDataJSON()); });

  // 押した欄だけ開く（カード全体は編集にならない）。
  await row('会場住所').locator('.pe-read').click();
  await expect(card.locator('.pe-row.one')).toHaveCount(1);
  await expect(card).not.toHaveClass(/editing/);
  const place = row('会場住所').locator('.pe-in');
  await expect(place).toBeFocused();
  await place.fill('東京都千代田区1-1');

  // そのまま別の欄を押す → 前の欄は保存され、押した欄が開き、打った文字が裏の取り直しで消えない。
  await row('運営方式').locator('.pe-read').click();
  await expect(card.locator('.pe-row.one')).toHaveCount(1);
  const way = row('運営方式').locator('.pe-in');
  await way.pressSequentially('テスト方式', { delay: 120 });
  await expect(way).toHaveValue(/テスト方式$/);
  await way.press('Enter');
  await expect(row('会場住所').locator('.pe-read')).toContainText('東京都千代田区1-1');
  await expect(row('運営方式').locator('.pe-read')).toContainText('テスト方式');
  await expect(card.locator('.pe-row.one')).toHaveCount(0);
  expect(saves.map((s) => s.field)).toEqual(['location', 'staff_role']);

  // Esc は保存しない。
  await row('会場住所').locator('.pe-read').click();
  await row('会場住所').locator('.pe-in').fill('まちがい');
  await row('会場住所').locator('.pe-in').press('Escape');
  await expect(card.locator('.pe-row.one')).toHaveCount(0);
  await expect(row('会場住所').locator('.pe-in')).toHaveValue('東京都千代田区1-1');

  // 備考の Enter は改行。ほかの所を押すと保存。
  await row('備考').locator('.pe-read').click();
  await page.keyboard.type('一行目');
  await page.keyboard.press('Enter');
  await page.keyboard.type('二行目');
  await page.locator('#sheetSearch').click();
  await expect(row('備考').locator('.pe-read')).toContainText('二行目');

  // 選ぶ欄（移動）は、押したら選択肢が開いている。
  await row('移動').locator('.pe-read').click();
  await row('移動').locator('.pick-list label').first().click();
  await expect(row('移動')).toHaveClass(/one/);
  await page.locator('#sheetSearch').click();
  await expect(row('移動').locator('.pe-read .unfilled')).toHaveCount(0);
  expect(saves.map((s) => s.field)).toEqual(['location', 'staff_role', 'note', 'transport']);

  // 「✎編集」は今までどおり。
  await card.locator('.m-edit-btn').click();
  await expect(card).toHaveClass(/editing/);
  await expect(row('会場住所').locator('.pe-in')).toBeVisible();
  await card.locator('.m-edit-btn').click();
  await expect(card).not.toHaveClass(/editing/);

  // 開き直しても残っている。
  await page.reload();
  await expect(row('会場住所').locator('.pe-read')).toContainText('東京都千代田区1-1');
  await expect(row('運営方式').locator('.pe-read')).toContainText('テスト方式');
  await expect(row('備考').locator('.pe-read')).toContainText('一行目');

  // 直せないカード（data-can が無い）は、押しても何も起きない。
  await card.evaluate((c) => c.removeAttribute('data-can'));
  await row('会場住所').locator('.pe-read').click();
  await expect(card.locator('.pe-row.one')).toHaveCount(0);
  expect(problems, 'JSのエラー・500').toEqual([]);
});

// 保存に失敗しても書いた文字が消えない・直したあとも車の印が残る（2026-12-25）。
test('アサイン表：保存できなかったら文字を残して保存し直せる・車の印は直しても消えない', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'admin');
  await page.route('**/gear/marks?*', async (route) => {
    const ids = await page.locator('#sheetRow .acard').evaluateAll((cs) => cs.map((c) => c.dataset.project));
    const marks = Object.fromEntries(ids.map((id) => [id, [{ ok: false, title: '押さえていません' }]]));
    await route.fulfill({ json: { ok: true, marks: {}, kinds: { audio: {}, vehicle: marks } } });
  });
  await page.goto('/assign-sheet?month=2027-03');
  const id = await page.locator('#sheetRow .acard[data-can="1"]').first().getAttribute('data-project');
  const card = page.locator(`#sheetRow .acard[data-project="${id}"]`);
  const row = (lbl) => card.locator('.pe-row').filter({ has: page.locator('.lbl', { hasText: new RegExp('^' + lbl) }) });
  await expect(row('移動').locator('.gear-mark')).toHaveCount(1);

  // 1回だけ通信が切れる → 文字が残る → もう一度ほかの所を押すと保存される。
  await page.route('**/assign-sheet/project', (route) => route.abort(), { times: 1 });
  await row('備考').locator('.pe-read').click();
  await row('備考').locator('.pe-in').fill('消えては困る文');
  await page.locator('#sheetSearch').click();
  await expect(card.locator('.pe-row.one')).toHaveCount(1);
  await expect(row('備考').locator('.pe-in')).toHaveValue('消えては困る文');
  await page.waitForTimeout(500);
  await page.locator('#sheetSearch').click();
  await expect(card.locator('.pe-row.one')).toHaveCount(0);
  await expect(row('備考').locator('.pe-read')).toContainText('消えては困る文');

  // 取り直したあとも印は1つ。車を選び直したら、古い印は出さない。
  await expect(row('移動').locator('.gear-mark')).toHaveCount(1);
  await row('移動').locator('.pe-read').click();
  await row('移動').locator('.pick-list label').nth(3).click();
  await page.locator('#sheetSearch').click();
  await expect(row('移動').locator('.gear-mark')).toHaveCount(0);

  await page.reload();
  await expect(row('備考').locator('.pe-read')).toContainText('消えては困る文');
  expect(problems, 'JSのエラー・500').toEqual([]);
});

// メンバー行の役割・巡回・備考も1回押すだけ・確度も札から選べる（2026-12-25 小沼さん）。
test('アサイン表：メンバー行と空き行のマスを1回で直せる・確度を選び直せる', async ({ page }) => {
  const problems = watch(page);
  const dialogs = [];
  page.on('dialog', (d) => { dialogs.push(d.message()); d.accept().catch(() => {}); });
  await login(page, 'admin');
  await page.goto('/assign-sheet?month=2027-03');
  const id = await page.locator('#sheetRow .acard[data-can="1"]').first().getAttribute('data-project');
  const card = page.locator(`#sheetRow .acard[data-project="${id}"]`);
  const away = () => page.locator('#sheetSearch').click();

  // 人を1人入れる（保存の入口は画面と同じ）。
  const staff = await page.evaluate(() => (window.ECS_SHEET_PICK || [])[0][0]);
  await page.evaluate(([p, s]) => fetch('/entries/assign', {
    method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, Accept: 'application/json' },
    body: JSON.stringify({ project_id: p, staff_id: s, action: 'assign', status: '仮' }),
  }).then((r) => r.json()), [id, String(staff)]);
  await page.reload();
  const row = card.locator(`.mrow[data-staff="${staff}"]`);

  // 巡回 → 閉じずに続けて備考 → 両方残る。カードは編集の状態にならない。
  await row.locator('.c-jn').click();
  await expect(row.locator('.m-patrol')).toBeVisible();
  await expect(row.locator('.m-remark')).toBeHidden();
  await row.locator('.m-patrol').fill('4');
  await row.locator('.c-rm').click();
  await row.locator('.m-remark').fill('1回で書いた備考');
  await page.keyboard.press('Enter');
  await expect(row.locator('.m-remark-tag')).toHaveText('1回で書いた備考');
  await expect(row.locator('.m-tag')).toContainText('巡4');
  await expect(card).not.toHaveClass(/editing/);

  // 役割（D＝未経験の確認が出ることがある）→ ほかの所を押すと札が変わる。
  await row.locator('.c-p').click();
  await row.locator('.m-role').selectOption('D');
  await away();
  await expect(row.locator('.pos-badge')).toHaveText('D');

  // Esc は保存しない。
  await row.locator('.c-rm').click();
  await row.locator('.m-remark').fill('やめる文');
  await page.keyboard.press('Escape');
  await expect(row.locator('.m-remark-tag')).toHaveText('1回で書いた備考');

  // 空き行：役割 → 備考と続けて書いても、枠は1つだけ。
  const before = await card.locator('.mrow.slot:not([data-slot=""])').count();
  const no = await card.locator('.mrow.slot.vacant .c-no').first().innerText();
  const slot = card.locator('.mrow.slot').filter({ has: page.locator('.c-no', { hasText: new RegExp(`^\\s*${no.trim()}\\s*$`) }) });
  await slot.locator('.c-p').click();
  await slot.locator('.m-role').selectOption('OP');
  await slot.locator('.c-rm').click();
  await slot.locator('.m-remark').fill('枠の備考');
  await away();
  const made = card.locator('.mrow.slot', { has: page.locator('.m-remark-tag', { hasText: '枠の備考' }) });
  await expect(made.locator('.pos-badge')).toHaveText('OP');
  await expect(card.locator('.mrow.slot:not([data-slot=""])')).toHaveCount(before + 1);

  // 通信が切れたら文字が残る。
  await page.route('**/entries/assign', (r) => r.abort(), { times: 1 });
  await row.locator('.c-rm').click();
  await row.locator('.m-remark').fill('消えては困る');
  await away();
  await expect(row.locator('.c-rm.one')).toHaveCount(1);
  await expect(row.locator('.m-remark')).toHaveValue('消えては困る');
  await page.waitForTimeout(400);
  await away();
  await expect(row.locator('.m-remark-tag')).toHaveText('消えては困る');

  // 名前は今までどおりダブルクリック。
  await row.locator('.c-nm').click();
  await expect(card.locator('.one')).toHaveCount(0);
  await row.locator('.c-nm .nm-dep').dblclick();
  await expect(card).toHaveClass(/editing/);
  await card.locator('.m-edit-btn').click();

  // 確度：選ぶとすぐ保存・黄色い札になる。
  await card.locator('.yomi-sel').selectOption('Bヨミ');
  await expect(card.locator('.yomi-sel.yomi')).toHaveValue('Bヨミ');

  await page.reload();
  await expect(card.locator('.yomi-sel')).toHaveValue('Bヨミ');
  await expect(row.locator('.pos-badge')).toHaveText('D');
  await expect(row.locator('.m-remark-tag')).toHaveText('消えては困る');
  await card.locator('.yomi-sel').selectOption('確定');
  await expect(card.locator('.yomi-sel.yomi')).toHaveCount(0);

  // スマホの幅でも、備考の欄が打てる広さで、カードからはみ出さない。
  await page.setViewportSize({ width: 390, height: 800 });
  await row.locator('.c-rm').click();
  const [f, c] = await Promise.all([row.locator('.m-remark').boundingBox(), card.boundingBox()]);
  expect(f.width).toBeGreaterThan(120);
  expect(f.x + f.width).toBeLessThanOrEqual(c.x + c.width);
  await page.screenshot({ path: '../../storage/e2e/member-sp.png' });
  await page.keyboard.press('Escape');
  await page.setViewportSize({ width: 1400, height: 900 });

  // 見るだけの案件は、マスを押しても開かない。
  await card.evaluate((c) => c.removeAttribute('data-can'));
  await row.locator('.c-rm').click();
  await expect(card.locator('.one')).toHaveCount(0);
  expect(problems, 'JSのエラー・500').toEqual([]);
});
