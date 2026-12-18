<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bocatto:setup')]
#[Description('Aplica las migraciones y, solo si la base está vacía, carga los datos iniciales (arranque del contenedor)')]
class SetupPlatform extends Command
{
    public function handle(): int
    {
        $this->call('migrate', ['--force' => true]);

        // Repetir el arranque no vuelve a sembrar: los datos solo se cargan la primera vez.
        if (PlatformAdmin::query()->exists()) {
            $this->components->info('La base ya tiene datos: no se vuelve a sembrar.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--force' => true]);

        return self::SUCCESS;
    }
}
