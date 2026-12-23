// 登録したあとにSFで変わった知らせ（2026-12-23 小沼さん）。見本の商談を登録し、人数が変わった形にして、編集画面で実際に押す。
import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import { login, watch, orphanFields } from './helpers.mjs';

const root = resolve(import.meta.dirname, '..', '..', '..');
// ⚠ 必ず試験用DB（コピー）で動かす。ふだんの手元DBには入れない。
const env = { ...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: resolve(root, 'storage/e2e/e2e.sqlite'), CHATWORK_TOKEN: '' };
const artisan = (...a) => execFileSync(process.env.PHP_BIN || 'php', ['artisan', ...a], { cwd: root, env }).toString();

test('SFで更新された知らせ：選んでOKで案件に反映される', async ({ page }) => {
  artisan('ecs:sf-sample');
  const out = artisan('tinker', '--execute', `
    $i = App\\Models\\SfInboxItem::where('status', 'waiting')->where('payload', 'like', '%ninzu__c%')->latest('id')->first();
    $r = App\\Support\\SfInboxRegister::register($i, '東京', null);
    $p = App\\Models\\Project::find($r['project_id']);
    $p->update(['start_date' => now()->addDays(20)->format('Y-m-d')]);
    $i->refresh();
    $i->update(['pending_payload' => array_merge($i->payload, ['ninzu__c' => 777]), 'changed_at' => now()]);
    echo 'PID='.$p->id.';';`);
  const id = /PID=([^;]+);/.exec(out)?.[1];
  expect(id, out).toBeTruthy();

  await login(page, 'admin');
  const problems = watch(page);
  await page.goto('/project-form?project=' + encodeURIComponent(id));
  const card = page.locator('form.sfc');
  await expect(card).toContainText('Salesforceで更新されました。ECSの情報も更新しますか？');
  await expect(card.locator('input[name="pick[guest_count]"][value=opp]')).toBeChecked();
  expect(await orphanFields(page, '#projForm')).toEqual([]);
  await page.screenshot({ path: '../../storage/e2e/sf-change.png' });
  await card.getByRole('button', { name: 'OK・選んだ内容でECSを更新' }).click();
  await expect(page.locator('.sfc-flash.ok')).toContainText('反映しました');
  await expect(card).toHaveCount(0);
  await expect(page.locator('#projForm input[name=guest_count]')).toHaveValue('777');
  expect(problems).toEqual([]);
});
