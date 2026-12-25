// 人が書いた文（氏名・備考・案件名など）が、画面でタグ＝プログラムとして動かないかを全画面で調べる（2026-12-25）。
// 使い方：cd tests/e2e && npm run poison
// 見つけ方：poison.php が入れた目印 <xp-x> が「文字」でなく「部品」として現れたら穴。
//           onclick などの中に入った文が、'（引用符）で書きかけを閉じてしまう形も、読めない命令になるので見つかる。
import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { login } from '../specs/helpers.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const read = () => JSON.parse(readFileSync(resolve(here, '../../../storage/e2e-poison/routes.json'), 'utf8'))
  .filter((u) => !/\/connect$|\/callback$|\/logout|\/run$/.test(u));

async function holes(page) {
  return page.evaluate(() => {
    const where = (el) => { const a = []; for (let e = el, i = 0; e && i < 4; e = e.parentElement, i++) a.unshift(e.tagName.toLowerCase() + (e.id ? '#' + e.id : e.className && typeof e.className === 'string' ? '.' + e.className.trim().split(/\s+/)[0] : '')); return a.join(' > '); };
    const out = [...document.querySelectorAll('xp-x')].map((x) => `タグになった ${x.dataset.c} @ ${where(x.parentElement)}`);
    for (const el of document.querySelectorAll('*')) for (const a of el.attributes) {
      if (!/^on/.test(a.name)) continue;
      try { new Function(a.value); } catch { out.push(`${a.name} がこわれた ${(a.value.match(/data-c=\\?"?([\w.]+)/) || [])[1] || ''} @ ${where(el)}`); }
    }
    // 2回直してしまうと &lt; がそのまま画面に見える
    const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    for (let n; (n = w.nextNode());) {
      if (/^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT)$/.test(n.parentElement?.tagName || '')) continue;
      if (/&(lt|gt|amp|quot|#0?39);/.test(n.data)) out.push(`2回直している ${(n.data.match(/data-c=\S*?([a-z_]+\.[a-z_]+)/) || [])[1] || n.data.slice(0, 40)} @ ${where(n.parentElement)}`);
    }
    return [...new Set(out)];
  });
}

async function crawl(page, urls) {
  const bad = [];
  page.on('dialog', (d) => d.dismiss().catch(() => {}));
  for (const url of urls) {
    const errs = [];
    const onErr = (e) => errs.push('画面のプログラムが止まった：' + e.message);
    page.on('pageerror', onErr);
    const res = await page.goto(url, { waitUntil: 'load', timeout: 45_000 }).catch((e) => { errs.push('開けない：' + e.message.split('\n')[0]); });
    if (res && res.status() >= 500) errs.push('サーバーのエラー ' + res.status());
    await page.waitForTimeout(350);
    const found = [...(await holes(page).catch((e) => ['調べられない：' + e.message])), ...new Set(errs)];
    page.off('pageerror', onErr);
    if (found.length) bad.push(`${url}（${found.length}）\n    ${found.slice(0, 40).join('\n    ')}`);
  }
  return bad;
}

const MORE = ['/project-form?project=P-2026-0001', '/project-form?copy=P-2026-0001', '/project-assign?project=P-2026-0001', '/projects?office=all', '/assign?office=all', '/staff?office=all'];
const PARTS = 3;
for (let k = 0; k < PARTS; k++) {
  test(`社員の画面 ${k + 1}/${PARTS}`, async ({ page }) => {
    test.setTimeout(10 * 60_000);
    await login(page, 'admin');
    const bad = await crawl(page, [...read(), ...MORE].filter((_, i) => i % PARTS === k));
    expect(bad, '\n' + bad.join('\n')).toEqual([]);
  });
}

test('スタッフの画面', async ({ page }) => {
  test.setTimeout(3 * 60_000);
  await login(page, 'staff');
  const bad = await crawl(page, ['/staff-portal', '/staff/invoice', '/profile', '/sizes']);
  expect(bad, '\n' + bad.join('\n')).toEqual([]);
});
