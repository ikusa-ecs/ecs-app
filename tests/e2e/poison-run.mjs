// npm run poison ＝書いた文が画面で動かないかの試験（specs-poison）。Windows でも環境変数を渡せるように node から起こす。
import { spawnSync } from 'node:child_process';
const r = spawnSync('npx playwright test', process.argv.slice(2), { stdio: 'inherit', shell: true, env: { ...process.env, E2E_POISON: '1' } });
process.exit(r.status ?? 1);
