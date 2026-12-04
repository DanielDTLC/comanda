<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\DemoCashSeeder;
use Illuminate\Console\Command;
use Throwable;

class DemoSeed extends Command
{
    protected $signature = 'demo:seed';

    protected $description = 'Carga los datos de prueba que falten, sin cambiar los que ya existen (nunca en producción)';

    public function handle(): int
    {
        if (User::query()->exists()) {
            try {
                $this->call('db:seed', ['--class' => DemoCashSeeder::class, '--force' => true]); // no hace nada si ya se cargó
            } catch (Throwable $e) {
                report($e); // son solo ejemplos: no deben frenar un despliegue
                $this->warn('No se cargaron los cierres de ejemplo: '.$e->getMessage());
            }

            return self::SUCCESS;
        }

        return $this->call('db:seed', ['--force' => true]);
    }
}
