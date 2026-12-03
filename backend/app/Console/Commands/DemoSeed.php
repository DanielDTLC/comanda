<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class DemoSeed extends Command
{
    protected $signature = 'demo:seed';

    protected $description = 'Carga los datos de prueba si la base está vacía (nunca en producción)';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->info('La base ya tiene datos: no se cambia nada.');

            return self::SUCCESS;
        }

        return $this->call('db:seed', ['--force' => true]);
    }
}
