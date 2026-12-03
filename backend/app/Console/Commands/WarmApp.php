<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Services\CatalogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

class WarmApp extends Command
{
    protected $signature = 'app:warm {--url= : URL base del servidor, p. ej. http://127.0.0.1:8000} {--hits=3 : Peticiones por ruta}';

    protected $description = 'Calienta cache, conexion y OPcache para que el primer cliente no pague el arranque';

    public function handle(CatalogService $catalog): int
    {
        $catalog->menu();
        $this->info('Menú en caché');

        if (! $url = rtrim((string) $this->option('url'), '/')) {
            return self::SUCCESS;
        }

        // OPcache vive en el proceso web, no en esta consola: solo se calienta con peticiones HTTP reales.
        $paths = ['/up', '/api/v1/health', '/api/v1/branches'];
        if ($branch = Branch::query()->where('is_active', true)->value('id')) {
            $paths[] = "/api/v1/branches/{$branch}/menu";
        }

        foreach ($paths as $path) {
            for ($i = 1; $i <= (int) $this->option('hits'); $i++) {
                $start = microtime(true);
                try {
                    $status = Http::timeout(30)->retry(5, 500, throw: false)->get($url.$path)->status();
                } catch (Throwable $e) {
                    $this->error("{$path}: {$e->getMessage()}");

                    return self::FAILURE;
                }
                $this->line(sprintf('%-28s #%d  %d  %6.1f ms', $path, $i, $status, (microtime(true) - $start) * 1000));
            }
        }

        return self::SUCCESS;
    }
}
