// Prepara el proyecto desde cero. Se puede repetir: no borra datos existentes.
import { copyFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { artisan, backend, frontend, has, run } from './lib.mjs';

run('composer', ['install', '--no-interaction'], backend);
if (!has(join(backend, '.env'))) {
  copyFileSync(join(backend, '.env.example'), join(backend, '.env'));
  artisan('key:generate');
}
const db = join(backend, 'database', 'database.sqlite');
const isNew = !has(db);
if (isNew) writeFileSync(db, '');
artisan('migrate', '--force');
if (isNew) artisan('db:seed', '--force');
run('npm', ['install'], frontend);
run('npm', ['run', 'build'], frontend);
console.log('\nListo. Para arrancar: npm run dev');
