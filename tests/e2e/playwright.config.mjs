// ECS の自動の通し試験（2026-12-14 小沼さん）。
// 使い方：プロジェクトの直下で「通し試験.bat」をダブルクリック、または
//   cd tests/e2e && npx playwright test
// ⚠ ふだんの手元DBはコピーして使う（prepare.mjs）。本物のデータ・本番には触らない。外へも送らない。
import { defineConfig } from '@playwright/test';

const poison = process.env.E2E_POISON === '1'; // npm run poison ＝書いた文が画面で動かないかの試験（specs-poison）
const port = process.env.E2E_PORT || (poison ? '8125' : '8124');
process.env.E2E_PORT = port;

export default defineConfig({
  testDir: poison ? './specs-poison' : './specs',
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: false,
  workers: 1, // 同じDBを使うので1つずつ
  retries: 0,
  reporter: [['list'], ['html', { open: 'never', outputFolder: poison ? '../../storage/e2e-poison/report' : '../../storage/e2e/report' }]],
  outputDir: poison ? '../../storage/e2e-poison/results' : '../../storage/e2e/results',
  use: {
    // ⚠ Playwright が自分で落とすブラウザは、このPCでは起動できなかった（spawn UNKNOWN）。
    //   Windows に最初から入っている Edge を使う（E2E_CHANNEL=chrome などで変えられる）。
    channel: process.env.E2E_CHANNEL || 'msedge',
    baseURL: `http://127.0.0.1:${port}`,
    locale: 'ja-JP',
    timezoneId: 'Asia/Tokyo',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    viewport: { width: 1400, height: 900 },
  },
  webServer: {
    command: 'node prepare.mjs',
    url: `http://127.0.0.1:${port}/`,
    timeout: 180_000,
    reuseExistingServer: false,
    stdout: 'ignore',
    stderr: 'pipe',
  },
});
