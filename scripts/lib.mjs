import { spawn, spawnSync } from 'node:child_process';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { rootCertificates } from 'node:tls';
import { fileURLToPath } from 'node:url';

export const root = join(dirname(fileURLToPath(import.meta.url)), '..');
export const backend = join(root, 'backend');
export const frontend = join(root, 'frontend');

// En Windows se usan las extensiones y OPcache de backend/php-local sin tocar el php.ini global.
export const env = { ...process.env };
if (process.platform === 'win32') {
  const dir = join(backend, 'php-local');
  env.PHP_INI_SCAN_DIR = dir;

  // PHP en Windows no trae certificados raíz y rechazaría toda conexión HTTPS (SRI, PayPhone, WhatsApp). Se usan los de Node.
  const pem = join(dir, 'cacert.pem');
  const save = (file, text) => (existsSync(file) && readFileSync(file, 'utf8') === text) || writeFileSync(file, text);
  save(pem, rootCertificates.join('\n'));
  save(join(dir, 'zz-certificados.ini'), `curl.cainfo="${pem}"\nopenssl.cafile="${pem}"\n`);
}

export function run(command, args, cwd) {
  // npm y composer son .cmd/.bat en Windows y necesitan shell; los argumentos son fijos, no vienen de fuera.
  const shell = process.platform === 'win32' && command !== 'php';
  const result = spawnSync(shell ? [command, ...args].join(' ') : command, shell ? [] : args, { cwd, env, stdio: 'inherit', shell });
  if (result.status !== 0) {
    console.error(`\nFalló: ${command} ${args.join(' ')}`);
    process.exit(result.status ?? 1);
  }
}

export const artisan = (...args) => run('php', ['artisan', ...args], backend);
export const start = (command, args, cwd) => spawn(command, args, { cwd, env, stdio: ['ignore', 'inherit', 'inherit'] });
export const has = (path) => existsSync(path);
