// 通し試験の共通部品（2026-12-14）。
import { expect } from '@playwright/test';

export const ACCOUNTS = {
  admin: 'test@ecs.local',
  manager: 'test-mgr@ecs.local',
  employee: 'test-emp@ecs.local',
  staff: 'test-db-staff@example.com',
};

/** 役割を選んでログイン（テスト用ログイン・パスワードは test）。 */
export async function login(page, role = 'admin') {
  await page.goto('/');
  await page.fill('input[name=email]', ACCOUNTS[role]);
  await page.fill('input[name=password]', 'test');
  await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
  expect(page.url(), 'ログインできていない').not.toMatch(/\/$|\/login/);
}

/**
 * 画面の見張り：画面のプログラムが止まった（pageerror）・サーバーのエラー（500番台）を集める。
 * ⚠ 車・音響の押さえ（/gear/）は手元ではGoogleが無くて 422 になるので数えない（500番台だけ見る）。
 */
export function watch(page) {
  const problems = [];
  page.on('pageerror', (e) => problems.push('画面のプログラムが止まった：' + e.message));
  page.on('response', (r) => {
    if (r.status() >= 500) problems.push(`サーバーのエラー ${r.status()}：${r.request().method()} ${r.url()}`);
  });
  page.on('dialog', (d) => d.accept()); // 確認の窓は「OK」
  return problems;
}

/**
 * フォームの「持ち主のいない欄」を探す。
 * 入れ子のフォームなどで欄がフォームの外にこぼれると、画面では入っていても「確定」で送られない
 * （2026-12-04〜14 の案件編集の不具合）。
 */
export async function orphanFields(page, formSelector) {
  return page.evaluate((sel) => {
    const form = document.querySelector(sel);
    if (!form) return ['フォームが見つからない：' + sel];
    // フォームの「見た目の範囲」＝フォームの最初の欄から、確定ボタンまで
    const all = Array.from(document.querySelectorAll('input[name], select[name], textarea[name]'));
    const mine = all.filter((el) => el.form === form);
    if (mine.length === 0) return ['フォームに欄が1つもない'];
    // ⚠ 確定ボタンはページ全体から探す。入れ子でフォームが途中で切れると、確定ボタン自体もフォームの外に出るため。
    const last = document.querySelector('button[onclick*="savePublish"]') || mine[mine.length - 1];
    return all
      .filter((el) => !el.form && el.type !== 'hidden')
      .filter((el) => form.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING)
      .filter((el) => el.compareDocumentPosition(last) & Node.DOCUMENT_POSITION_FOLLOWING)
      .map((el) => el.name);
  }, formSelector);
}
