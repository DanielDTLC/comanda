// Levanta todo con un comando: servidor, cola de avisos y tareas programadas; luego calienta la aplicación.
import { join } from 'node:path';
import { backend, env, has, start } from './lib.mjs';
import { spawnSync } from 'node:child_process';

if (!has(join(backend, 'vendor')) || !has(join(backend, 'public', 'app', 'index.html'))) {
  console.error('Falta preparar el proyecto. Ejecuta primero: npm run setup');
  process.exit(1);
}

const port = process.env.PORT || '8000';
const url = `http://127.0.0.1:${port}`;

const children = [
  start('php', ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`], backend),
  start('php', ['artisan', 'queue:work', '--queue=notifications,default', '--sleep=1', '--tries=3', '--quiet'], backend),
  start('php', ['artisan', 'schedule:work', '--quiet'], backend),
];

let stopping = false;
function stop(code = 0) {
  if (stopping) return;
  stopping = true;
  for (const c of children) {
    // "artisan serve" crea un proceso hijo: en Windows hay que cerrar el árbol completo o el puerto queda ocupado.
    if (process.platform === 'win32') spawnSync('taskkill', ['/pid', String(c.pid), '/T', '/F'], { stdio: 'ignore' });
    else c.kill();
  }
  process.exit(code);
}
children.forEach((c) => c.on('exit', (code) => !stopping && (console.error(`Un proceso terminó (código ${code}). Se detiene todo.`), stop(1))));
process.on('SIGINT', () => stop());
process.on('SIGTERM', () => stop());

// Espera a que responda antes de calentar
for (let i = 0; i < 60; i++) {
  try {
    if ((await fetch(`${url}/up`)).ok) break;
  } catch {
    await new Promise((r) => setTimeout(r, 250));
  }
}
console.log('\nCalentando la aplicación…');
spawnSync('php', ['artisan', 'app:warm', `--url=${url}`], { cwd: backend, env, stdio: 'inherit' });
console.log(`\nListo: ${url}\nAPI:   ${url}/docs/api\nCtrl+C para detener`);
