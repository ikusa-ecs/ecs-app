// 見張りそのものが効くかの確認（2026-12-14）。
// 「フォームの外にこぼれた欄」を見つける見張りが、12/4〜14 の入れ子フォームと同じ形を本当に見つけるか。
import { test, expect } from '@playwright/test';
import { orphanFields } from './helpers.mjs';

test('入れ子フォームで下の欄がこぼれたら、見張りが見つける', async ({ page }) => {
  await page.setContent(`
    <form id="projForm" method="POST" action="/x">
      <input name="content_names">
      <div><form method="POST" action="/drive"><button>📁 ドライブのフォルダを作る</button></form></div>
      <input name="start_date" value="2027-01-22">
      <input name="required_count" value="5">
      <button type="button" onclick="savePublish(this)">確定</button>
    </form>`);
  expect(await orphanFields(page, '#projForm')).toEqual(['start_date', 'required_count']);
});

test('入れ子でなければ、見張りは何も言わない', async ({ page }) => {
  await page.setContent(`
    <form id="projForm" method="POST" action="/x">
      <input name="content_names">
      <button type="submit" form="driveFolderForm">📁 ドライブのフォルダを作る</button>
      <input name="start_date" value="2027-01-22">
      <button type="button" onclick="savePublish(this)">確定</button>
    </form>
    <form id="driveFolderForm" method="POST" action="/drive"></form>`);
  expect(await orphanFields(page, '#projForm')).toEqual([]);
});
