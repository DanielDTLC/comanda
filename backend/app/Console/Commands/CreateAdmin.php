<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {email} {--name=Administración}';

    protected $description = 'Crea la primera cuenta de administración y muestra su clave una sola vez';

    public function handle(): int
    {
        $data = ['email' => strtolower($this->argument('email')), 'name' => $this->option('name')];
        $validator = Validator::make($data, ['email' => ['required', 'email', 'unique:users'], 'name' => ['required', 'max:255']]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $password = Str::password(16, symbols: false);
        User::create($data + ['password' => $password, 'role' => UserRole::Admin]);
        $this->info("Cuenta creada: {$data['email']}");
        $this->line("Clave (guárdala, no se vuelve a mostrar): {$password}");

        return self::SUCCESS;
    }
}
