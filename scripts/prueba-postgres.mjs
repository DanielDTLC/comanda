// npm run test:postgres: repite las pruebas automáticas y la de carga sobre PostgreSQL y Redis reales.
// Usa contenedores temporales propios (necesita Docker encendido) y los borra al terminar.
import { spawnSync } from 'node:child_process';
import { env, root } from './lib.mjs';
import { join } from 'node:path';

const docker = (...args) => spawnSync('docker', args, { encoding: 'utf8' });
const names = ['delivery-test-pg', 'delivery-test-redis'];
const clean = () => docker('rm', '-f', ...names);

if (docker('info').status !== 0) {
  console.error('Docker no está encendido. Abre Docker Desktop e inténtalo de nuevo.');
  process.exit(1);
}
clean();
const started = [
  docker('run', '-d', '--name', names[0], '-p', '127.0.0.1:55432:5432', '-e', 'POSTGRES_PASSWORD=prueba', '-e', 'POSTGRES_USER=delivery', '-e', 'POSTGRES_DB=delivery', 'postgres:17-alpine'),
  docker('run', '-d', '--name', names[1], '-p', '127.0.0.1:56379:6379', 'redis:8-alpine'),
];
const testEnv = {
  ...env, DB_CONNECTION: 'pgsql', DB_HOST: '127.0.0.1', DB_PORT: '55432', DB_DATABASE: 'delivery', DB_USERNAME: 'delivery', DB_PASSWORD: 'prueba',
  REDIS_CLIENT: 'predis', REDIS_HOST: '127.0.0.1', REDIS_PORT: '56379', CACHE_STORE: 'redis',
};

let status = 1;
try {
  if (started.some((r) => r.status !== 0)) throw new Error(started.map((r) => r.stderr).join('\n'));
  // Se comprueba por TCP: durante la primera inicialización PostgreSQL solo escucha por socket local.
  let ready = false;
  for (let i = 0; i < 60 && !ready; i++) {
    ready = docker('exec', names[0], 'pg_isready', '-h', '127.0.0.1', '-U', 'delivery').status === 0;
    if (!ready) await new Promise((r) => setTimeout(r, 500));
  }
  if (!ready) throw new Error('PostgreSQL no arrancó');

  console.log('Pruebas automáticas sobre PostgreSQL y Redis');
  const tests = spawnSync('php', ['artisan', 'test'], { cwd: join(root, 'backend'), env: testEnv, stdio: 'inherit' });
  console.log('\nCompras simultáneas sobre PostgreSQL y Redis');
  const load = spawnSync('node', [join(root, 'scripts', 'prueba-carga.mjs')], { env: testEnv, stdio: 'inherit' });
  status = tests.status || load.status;
} catch (e) {
  console.error(e.message);
} finally {
  clean();
}
process.exit(status);
