<?php

namespace App\Console\Commands\Admin;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Permite otorgar el rol de administrador desde la consola a una cuenta activa existente.
 */
class GrantAdministrator extends Command
{
    protected $signature = 'admin:grant {email : Email de una cuenta existente y activa}';

    protected $description = 'Habilita una cuenta existente para administrar Circuteca';

    /**
     * Busca la cuenta por email y otorga el permiso, devolviendo el código de salida del comando.
     */
    public function handle(): int
    {
        $user = User::where('email', strtolower(trim($this->argument('email'))))->first();
        if (! $user || ! $user->is_active) {
            $this->error('No existe una cuenta activa con ese email.');

            return self::FAILURE;
        }
        $user->forceFill(['is_admin' => true])->save();
        $this->info('Acceso de administrador habilitado. Volve a iniciar sesion.');

        return self::SUCCESS;
    }
}
