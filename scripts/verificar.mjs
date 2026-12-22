// Comprueba el despliegue endurecido y muestra la evidencia de cada fase. No necesita instalar nada más que Node y Docker.
//   node scripts/verificar.mjs             todas las pruebas
//   node scripts/verificar.mjs puertos     solo una: despliegue, usuarios, puertos, e2e, recursos, reinicio, persistencia
import { spawnSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { connect } from 'node:net';
import { hostname, userInfo } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
let failures = 0;

/** Ejecuta docker sin pasar por la consola, para que las comillas funcionen igual en Windows, macOS y Linux. */
function docker(args, { show = true } = {}) {
  if (show) console.log(`\n$ docker ${args.map((a) => (/[\s"']/.test(a) ? `'${a}'` : a)).join(' ')}`);
  const r = spawnSync('docker', args, { cwd: root, encoding: 'utf8' });
  const out = `${r.stdout ?? ''}${r.status ? (r.stderr ?? '') : ''}`.trim();
  if (show && out) console.log(out);
  return { ok: r.status === 0, out };
}
const compose = (...args) => docker(['compose', ...args]);
const quiet = (...args) => docker(['compose', ...args], { show: false });
const check = (ok, text) => {
  if (!ok) failures++;
  console.log(`  ${ok ? '[CUMPLE]' : '[FALLA] '} ${text}`);
};

const base = () => `http://localhost:${quiet('port', 'web', '8000').out.split(':').pop() || 8000}`;
async function api(method, path, { token, body, headers = {}, show = true } = {}) {
  const res = await fetch(`${base()}/api/v1${path}`, {
    method,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token && { Authorization: `Bearer ${token}` }), ...headers },
    body: body && JSON.stringify(body),
  });
  const json = await res.json().catch(() => ({}));
  if (show) console.log(`  ${method} /api/v1${path}  ->  ${res.status}`);
  return { status: res.status, json, data: json.data ?? json };
}
async function login(email) {
  const { status, json, data } = await api('POST', '/auth/login', { body: { email, password: 'Demo1234' }, show: false });
  if (status !== 200) throw new Error(`No se pudo entrar como ${email} (${status}): ${json.message ?? ''}. Espera un minuto si repetiste la prueba.`);
  console.log(`  Token de Sanctum para ${email}: ${String(data.token).slice(0, 6)}...`);
  return data.token;
}
const psql = (sql) => ['exec', '-T', 'db', 'sh', '-c', `psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -tAc "${sql}"`];

/** ¿Algo acepta conexiones en ese puerto de esta máquina? */
const open = (port) => new Promise((resolve) => {
  const s = connect({ host: '127.0.0.1', port, timeout: 2000 });
  s.on('connect', () => { s.destroy(); resolve(true); });
  for (const e of ['error', 'timeout']) s.on(e, () => { s.destroy(); resolve(false); });
});
async function untilHealthy(seconds = 90) {
  for (let i = 0; i < seconds; i++) {
    const states = ['db', 'redis', 'web'].map((s) => docker(['inspect', '-f', '{{.State.Health.Status}}', quiet('ps', '-aq', s).out], { show: false }).out);
    if (states.every((s) => s === 'healthy')) return true;
    await wait(1000);
  }
  return false;
}

let order; // el pedido de la prueba E2E se vuelve a buscar en la de persistencia

const tests = {
  async despliegue() {
    console.log(`Equipo: ${hostname()}   Usuario: ${userInfo().username}   Fecha: ${new Date().toLocaleString('es-EC')}`);
    docker(['--version']);
    compose('version');
    compose('ps', '-a');
    docker(['images', 'comanda-app']);
    check(await untilHealthy(), 'PostgreSQL, Redis y la API están healthy');
    check(docker(['inspect', '-f', '{{.State.ExitCode}}', quiet('ps', '-aq', 'migrate').out], { show: false }).out === '0', 'Las migraciones terminaron sin errores');
  },

  async usuarios() {
    for (const s of ['web', 'worker', 'scheduler']) {
      const { out } = compose('exec', '-T', s, 'sh', '-c', 'whoami; id');
      check(out.includes('appuser') && !out.includes('uid=0'), `${s} no se ejecuta como root`);
    }
    for (const s of ['db', 'redis']) {
      const { out } = compose('exec', '-T', s, 'stat', '-c', '%U', '/proc/1');
      check(out === (s === 'db' ? 'postgres' : 'redis'), `el proceso de ${s} no es de root`);
    }
    const w = compose('exec', '-T', 'web', 'sh', '-c', 'touch /app/app/prueba.php || echo código protegido; touch /app/storage/logs/prueba && echo storage permite escribir');
    check(w.out.includes('código protegido') && w.out.includes('storage permite'), 'Solo se puede escribir donde Laravel lo necesita');
  },

  async puertos() {
    compose('ps', '--format', 'table {{.Service}}\t{{.Ports}}');
    for (const [service, port] of [['db', 5432], ['redis', 6379]]) {
      const id = quiet('ps', '-q', service).out;
      const published = docker(['inspect', '-f', '{{json .HostConfig.PortBindings}}', id], { show: false }).out;
      const answers = await open(port);
      console.log(`\nConexión desde esta máquina a localhost:${port}: ${answers ? 'ACEPTADA' : 'RECHAZADA'}`);
      if (answers) console.log(`  La atiende otro programa instalado en esta máquina, no Docker. Ciérralo y repite para la captura.`);
      check(['{}', 'null'].includes(published), `${service} no publica el puerto ${port}`);
    }
    const dns = compose('exec', '-T', 'web', 'sh', '-c', 'for h in db redis; do getent hosts $h; done; nc -zv db 5432; nc -zv redis 6379');
    check(dns.ok, 'La API llega a db y redis por su nombre interno');
    const { status, json } = await api('GET', '/health');
    console.log(`  ${JSON.stringify(json.checks)}`);
    check(status === 200, 'La API usa PostgreSQL y Redis con normalidad');
  },

  async e2e() {
    const anon = await api('GET', '/orders');
    check(anon.status === 401, 'Sin token no hay acceso');
    const customer = await login('cliente@demo.test');
    const branch = (await api('GET', '/branches', { show: false })).data[0];
    const menu = (await api('GET', `/branches/${branch.id}/menu`, { show: false })).json;
    const product = findProduct(menu);
    const created = await api('POST', '/pedidos', {
      token: customer, headers: { 'Idempotency-Key': randomUUID() },
      body: { branch_id: branch.id, type: 'PICKUP', payment_method: 'CASH', items: [{ product_id: product.id, quantity: 1 }] },
    });
    order = created.data;
    console.log(`  Pedido ${order.id} de "${product.name}" en ${branch.name}: ${order.status}`);
    check(created.status === 201, 'POST /pedidos crea el pedido');

    const staff = { cashier: await login('caja@demo.test'), kitchen: await login('cocina@demo.test') };
    for (const [who, status] of [['cashier', 'CONFIRMED'], ['kitchen', 'PREPARING'], ['kitchen', 'READY'], ['cashier', 'DELIVERED']]) {
      const r = await api('PUT', `/pedidos/${order.id}/estado`, { token: staff[who], body: { status } });
      check(r.status === 200 && r.data.status === status, `PUT /pedidos/{id}/estado -> ${status}`);
    }
    await wait(4000);
    const { out } = compose('logs', '--tail', '14', 'worker');
    check(/SendOrderNotification.*DONE/.test(out), 'El worker procesó los avisos en cola');
    check(/ProcessInvoice.*DONE/.test(quiet('logs', '--tail', '40', 'worker').out), 'El worker generó la factura');
  },

  async recursos() {
    check(compose('stats', '--no-stream').ok, 'Consumo registrado');
  },

  async reinicio() {
    console.log('Se mata el proceso desde dentro, como en una caída real.');
    console.log('"docker stop" y "docker kill" no sirven: Docker los toma como una orden tuya y no reinicia.');
    const crash = { web: 'pkill -9 frankenphp', worker: 'kill 1', redis: 'kill 1', db: 'kill -QUIT 1' };
    for (const [service, command] of Object.entries(crash)) {
      const id = quiet('ps', '-q', service).out;
      const count = () => Number(docker(['inspect', '-f', '{{.RestartCount}}', id], { show: false }).out);
      const before = count();
      compose('exec', '-T', service, 'sh', '-c', command);
      for (let i = 0; i < 40 && count() === before; i++) await wait(500);
      console.log(`  Reinicios de ${service}: ${before} -> ${count()}`);
      check(count() > before, `Docker volvió a levantar ${service}`);
    }
    check(await untilHealthy(), 'Todo volvió a healthy sin intervención');
    compose('ps');
  },

  async persistencia() {
    const sql = "select 'sucursales=' || (select count(*) from branches) || ' pedidos=' || (select count(*) from orders) || ' items=' || (select count(*) from order_items)";
    const before = compose(...psql(sql)).out;
    compose('down');
    compose('up', '-d', '--wait');
    const after = compose(...psql(sql)).out;
    check(before !== '' && before === after, 'Los registros siguen intactos después de destruir los contenedores');
    if (order) {
      const token = await login('cliente@demo.test');
      const again = await api('GET', `/orders/${order.id}`, { token });
      check(again.data.id === order.id, 'El pedido de la prueba E2E sigue ahí');
    }
    docker(['volume', 'ls', '--filter', 'name=comanda']);
  },
};

function findProduct(node) {
  if (Array.isArray(node)) return node.map(findProduct).find(Boolean);
  if (node && typeof node === 'object') {
    if (node.id && 'price_cents' in node && 'name' in node && !('delivery_base_cents' in node)) return node;
    return Object.values(node).map(findProduct).find(Boolean);
  }
}

const wanted = process.argv.slice(2);
const unknown = wanted.filter((n) => !tests[n]);
if (unknown.length) {
  console.error(`No existe: ${unknown.join(', ')}. Opciones: ${Object.keys(tests).join(', ')}`);
  process.exit(1);
}
for (const name of wanted.length ? wanted : Object.keys(tests)) {
  console.log(`\n=========== ${name.toUpperCase()} ===========`);
  try {
    await tests[name]();
  } catch (e) {
    check(false, e.message);
  }
}
console.log(failures ? `\n${failures} comprobaciones fallaron` : '\nTodas las comprobaciones se cumplen');
process.exit(failures ? 1 : 0);
