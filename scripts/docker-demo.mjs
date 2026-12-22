// npm run docker:demo: entorno completo de demostración en Docker, con un buzón de correos de prueba.
import { spawnSync } from 'node:child_process';
import { copyFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { root } from './lib.mjs';

// Sin .env se usan los valores de ejemplo: solo protegen datos de prueba en tu propia máquina.
if (!existsSync(join(root, '.env'))) copyFileSync(join(root, '.env.example'), join(root, '.env'));
const env = { ...process.env, WEB_PORT: '8080' };
const compose = ['compose', '-f', 'compose.yaml', '-f', 'compose.demo.yaml'];
const args = process.argv[2] === 'off' ? ['down', '--volumes'] : ['up', '--build', '--detach', '--wait', '--wait-timeout', '180'];

const { status } = spawnSync('docker', [...compose, ...args], { cwd: root, env, stdio: 'inherit' });
if (status === 0 && args[0] === 'up') {
  console.log('Sistema: http://localhost:8080');
  console.log('Correos: http://localhost:8025');
  console.log('Apagar:  npm run docker:demo:off');
}
process.exit(status ?? 1);
