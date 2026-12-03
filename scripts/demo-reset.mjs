// npm run demo:reset: borra la base de desarrollo (SQLite) y vuelve a cargar los datos de prueba.
import { existsSync, renameSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { artisan, backend } from './lib.mjs';

const db = join(backend, 'database', 'database.sqlite');
const port = process.env.PORT || '8000';
const refuse = () => {
  console.error('El sistema está encendido. Detén "npm run dev" con Ctrl+C y vuelve a intentarlo. No se borró nada.');
  process.exit(1);
};

// Vaciar una base SQLite que otro proceso tiene abierta la daña: primero se comprueba que nadie la use.
if (await fetch(`http://127.0.0.1:${port}/up`).then(() => true, () => false)) refuse();
if (existsSync(db)) {
  try {
    renameSync(db, `${db}.old`); // en Windows falla si la cola u otro proceso la tiene abierta
  } catch {
    refuse();
  }
}
for (const suffix of ['.old', '-wal', '-shm']) rmSync(db + suffix, { force: true });
writeFileSync(db, '');
artisan('migrate', '--seed', '--force');
