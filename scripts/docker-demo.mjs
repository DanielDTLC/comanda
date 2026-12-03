// npm run docker:demo: entorno completo de demostración en Docker, con secretos de un solo uso.
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { root } from './lib.mjs';

// Claves fijas y públicas: solo protegen datos de prueba en tu propia máquina.
const key = 'base64:' + createHash('sha256').update('comanda-demo').digest('base64');
const env = { ...process.env, APP_KEY: key, DB_PASSWORD: 'demo', WEB_PORT: '8080', APP_URL: 'http://localhost:8080' };
const compose = ['compose', '-f', 'docker-compose.yml', '-f', 'docker-compose.demo.yml'];
const args = process.argv[2] === 'off' ? ['down', '--volumes'] : ['up', '--build', '--detach', '--wait', '--wait-timeout', '180'];

const { status } = spawnSync('docker', [...compose, ...args], { cwd: root, env, stdio: 'inherit' });
if (status === 0 && args[0] === 'up') {
  console.log('Sistema: http://localhost:8080');
  console.log('Correos: http://localhost:8025');
  console.log('Apagar:  npm run docker:demo:off');
}
process.exit(status ?? 1);
