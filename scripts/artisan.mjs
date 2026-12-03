// npm run artisan -- <comando>: usa la configuración de PHP del proyecto.
import { artisan } from './lib.mjs';
artisan(...process.argv.slice(2));
