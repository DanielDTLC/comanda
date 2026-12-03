<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class BenchHttp extends Command
{
    protected $signature = 'app:bench {url : URL completa a medir} {--n=50 : Cantidad de peticiones}';

    protected $description = 'Mide la primera peticion (arranque en frio) frente a p50 y p95 en caliente';

    public function handle(): int
    {
        $times = [];
        $errors = 0;
        for ($i = 0; $i < max(2, (int) $this->option('n')); $i++) {
            $start = microtime(true);
            $response = Http::timeout(120)->get($this->argument('url'));
            $times[] = (microtime(true) - $start) * 1000;
            $errors += $response->successful() ? 0 : 1; // un 500 rapido no es una buena medicion
        }

        $first = array_shift($times);
        sort($times);
        $at = fn (float $p) => $times[max(0, (int) ceil($p * count($times)) - 1)];

        $this->table(['Primera (ms)', 'p50 (ms)', 'p95 (ms)', 'Errores'], [[round($first, 1), round($at(0.5), 1), round($at(0.95), 1), $errors]]);

        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
