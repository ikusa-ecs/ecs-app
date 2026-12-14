// 全画面を1枚ずつ開いて、「画面のプログラムが止まっていない」「サーバーのエラーが出ていない」を確かめる（2026-12-14）。
// 画面の一覧は prepare.mjs が routes.json に書き出す＝画面を足すと自動で対象に入る。
import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { login, watch } from './helpers.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const routesFile = resolve(here, '..', '..', '..', 'storage', 'e2e', 'routes.json');

// ⚠ 開くと何かが動く・外へつなぐ画面は巡回しない（押すだけで処理が走るもの）。理由を1行ずつ。
const SKIP = [
  /\/connect$/,          // Googleの連携を始める（外へ飛ぶ）
  /\/callback$/,         // Googleからの戻り口
  /\/logout/,
  /\/run$/,              // 実行ボタンの代わりのURL
];

test('全画面を開いて、止まっていない・500が出ない（Administrator）', async ({ page }) => {
  test.setTimeout(15 * 60_000);
  const pages = JSON.parse(readFileSync(routesFile, 'utf8')).filter((u) => !SKIP.some((re) => re.test(u)));
  expect(pages.length, '巡回する画面が0枚').toBeGreaterThan(10);
  await login(page, 'admin');
  const bad = [];
  for (const url of pages) {
    const problems = watch(page);
    let status = 0;
    try {
      const res = await page.goto(url, { waitUntil: 'load', timeout: 30_000 });
      status = res ? res.status() : 0;
      await page.waitForTimeout(400); // 画面のJSが動き終わるのを少し待つ
    } catch (e) {
      problems.push('開けなかった：' + e.message.split('\n')[0]);
    }
    if (status >= 500) problems.push('サーバーのエラー ' + status);
    page.removeAllListeners('pageerror');
    page.removeAllListeners('response');
    page.removeAllListeners('dialog');
    if (problems.length) bad.push(url + '\n    ' + [...new Set(problems)].join('\n    '));
  }
  expect(bad, '問題のあった画面：\n' + bad.join('\n')).toEqual([]);
});

test('スタッフ画面を開いて、止まっていない', async ({ page }) => {
  const problems = watch(page);
  await login(page, 'staff');
  await page.goto('/staff-portal');
  await page.waitForTimeout(800);
  // タブを全部押してみる（タブが押せない＝JSが止まっている、の型の事故を拾う）
  const tabs = page.locator('[data-tab], .tab, .tabs button');
  const n = Math.min(await tabs.count(), 12);
  for (let i = 0; i < n; i++) {
    const t = tabs.nth(i);
    if (await t.isVisible()) await t.click({ trial: false }).catch(() => {});
  }
  expect(problems).toEqual([]);
});
