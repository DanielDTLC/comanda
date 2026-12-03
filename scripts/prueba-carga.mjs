// npm run test:carga
// Prueba con varios procesos PHP reales sobre una copia de la base (no toca tus datos):
//   1. latencia de la primera petición, en frío y después de calentar
//   2. 12 clientes compran a la vez un producto del que quedan 5 unidades
//   3. la misma compra enviada 6 veces a la vez
import { spawn, spawnSync } from 'node:child_process';
import { copyFileSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { backend, env as baseEnv } from './lib.mjs';

const dir = mkdtempSync(join(tmpdir(), 'delivery-carga-'));
const db = join(dir, 'prueba.sqlite');
// test:postgres la ejecuta con su propia base temporal; sola, usa una copia de SQLite
const isPostgres = process.env.DB_CONNECTION === 'pgsql';
const env = { ...baseEnv, APP_ENV: 'local', QUEUE_CONNECTION: 'database', ...(!isPostgres && { DB_CONNECTION: 'sqlite', DB_DATABASE: db, CACHE_STORE: 'database' }) };
const php = (...args) => {
  const r = spawnSync('php', ['artisan', ...args], { cwd: backend, env, encoding: 'utf8' });
  if (r.status !== 0) throw new Error(r.stdout + r.stderr);
  return r.stdout;
};

const ports = [8101, 8102, 8103, 8104];
const router = join(backend, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
const servers = [];
const boot = async (port) => {
  servers.push(spawn('php', ['-S', `127.0.0.1:${port}`, router], { cwd: join(backend, 'public'), env, stdio: 'ignore' }));
  await new Promise((r) => setTimeout(r, 1200));
};

const call = async (port, path, { method = 'GET', body, token, key } = {}) => {
  const start = performance.now();
  const res = await fetch(`http://127.0.0.1:${port}/api/v1${path}`, {
    method,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token && { Authorization: `Bearer ${token}` }), ...(key && { 'Idempotency-Key': key }) },
    body: body && JSON.stringify(body),
  });
  const data = await res.json();
  return { status: res.status, data, ms: performance.now() - start };
};

let failed = false;
const check = (name, ok, detail) => {
  console.log(`${ok ? 'OK   ' : 'FALLA'} ${name}: ${detail}`);
  failed ||= !ok;
};

try {
  if (!isPostgres) copyFileSync(join(backend, 'database', 'database.sqlite'), db);
  php('migrate:fresh', '--seed', '--force');

  // 1. Latencia
  await boot(ports[0]);
  const cold = await call(ports[0], '/branches/1/menu');
  const warm = [];
  for (let i = 0; i < 40; i++) warm.push((await call(ports[0], '/branches/1/menu')).ms);
  warm.sort((a, b) => a - b);

  await boot(ports[1]);
  php('app:warm', `--url=http://127.0.0.1:${ports[1]}`);
  const afterWarm = await call(ports[1], '/branches/1/menu');
  console.log(`\nMenú, primera petición en frío:        ${cold.ms.toFixed(0)} ms`);
  console.log(`Menú, primera petición tras calentar:  ${afterWarm.ms.toFixed(0)} ms`);
  console.log(`Menú en caliente:                      p50 ${warm[19].toFixed(0)} ms, p95 ${warm[37].toFixed(0)} ms\n`);
  check('calentar reduce la primera espera', afterWarm.ms < cold.ms, `${cold.ms.toFixed(0)} a ${afterWarm.ms.toFixed(0)} ms`);

  // 2. Sobreventa
  await Promise.all(ports.slice(2).map(boot));
  await Promise.all(ports.map((p) => call(p, '/health')));
  const admin = (await call(ports[0], '/auth/login', { method: 'POST', body: { email: 'admin@demo.test', password: 'Demo1234' } })).data.token;
  const stockOf = async (product) => (await call(ports[0], '/admin/inventory?branch_id=1', { token: admin })).data.data.find((r) => r.product_id === product).stock;
  const adjust = (product, quantity) => call(ports[0], '/admin/inventory/adjust', { method: 'POST', token: admin, body: { branch_id: 1, product_id: product, quantity, reason: 'Prueba de carga' } });
  await adjust(1, 5 - (await stockOf(1)));

  const tokens = [];
  for (let i = 0; i < 12; i++) {
    const r = await call(ports[0], '/auth/register', { method: 'POST', body: { name: `Carga ${i}`, email: `carga${i}@demo.test`, phone: '099', password: 'Carga1234' } });
    tokens.push(r.data.token);
  }
  const order = (product) => ({ branch_id: 1, type: 'PICKUP', payment_method: 'CASH', items: [{ product_id: product, quantity: 1 }] });
  const rush = await Promise.all(tokens.map((token, i) => call(ports[i % 4], '/orders', { method: 'POST', token, key: `carga-cliente-${i}`, body: order(1) })));
  const count = (list, status) => list.filter((r) => r.status === status).length;
  check('sin sobreventa', count(rush, 201) === 5 && count(rush, 409) === 7 && (await stockOf(1)) === 0, `${count(rush, 201)} pedidos, ${count(rush, 409)} rechazos, quedan ${await stockOf(1)} unidades`);

  // 3. Doble envío
  const before = await stockOf(2);
  const same = await Promise.all([0, 1, 2, 3, 4, 5].map((i) => call(ports[i % 4], '/orders', { method: 'POST', token: tokens[0], key: 'carga-repetida', body: order(2) })));
  const ids = new Set(same.map((r) => r.data.data?.id));
  check('un solo pedido por compra repetida', ids.size === 1 && count(same, 201) === 1 && before - (await stockOf(2)) === 1, `6 envíos, ${ids.size} pedido, ${before - (await stockOf(2))} unidad descontada`);
} catch (e) {
  console.error(e);
  failed = true;
} finally {
  servers.forEach((s) => s.kill());
  await new Promise((r) => setTimeout(r, 500));
  rmSync(dir, { recursive: true, force: true, maxRetries: 5 });
}
process.exit(failed ? 1 : 0);
