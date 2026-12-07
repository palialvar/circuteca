<?php

namespace App\Services\Admin;

use App\Exceptions\Admin\AccountChangeNotAllowed;
use App\Models\User;
use App\Rules\UniqueUsername;
use App\Services\ActivityRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Crea y actualiza cuentas, conservando sus permisos, sesiones y auditoría en una transacción.
 */
class UserManagementService
{
    private const AUDIT_FIELDS = ['name', 'email', 'location', 'is_admin', 'is_subscriber', 'is_active'];

    /**
     * Recibe el servicio que registra los cambios administrativos.
     */
    public function __construct(private ActivityRecorder $activities) {}

    /**
     * Guarda los datos validados y comprueba los permisos con las cuentas bloqueadas.
     *
     * @param  array<string, mixed>  $input  Datos previamente validados por el controlador.
     *
     * @throws AuthorizationException Si quien realiza el cambio ya no tiene acceso administrativo.
     * @throws ModelNotFoundException Si la cuenta seleccionada ya no existe.
     * @throws AccountChangeNotAllowed Si el administrador intenta quitarse su propio acceso.
     * @throws ValidationException Si el correo ya fue registrado por otra cuenta.
     */
    public function save(User $administrator, ?User $target, array $input): User
    {
        try {
            return DB::transaction(function () use ($administrator, $target, $input): User {
                $accounts = $this->lockAccounts($administrator, $target);
                $actor = $accounts->find($administrator->id);

                if (! $actor?->isActiveAdministrator()) {
                    throw new AuthorizationException('Solo los administradores activos pueden gestionar cuentas.');
                }

                $user = $target ? $accounts->findOrFail($target->id) : new User;
                $before = $user->exists ? $user->only(self::AUDIT_FIELDS) : null;

                $user->fill(Arr::only($input, ['name', 'email', 'location', 'password']));
                $user->forceFill(Arr::only($input, ['is_admin', 'is_subscriber', 'is_active']));

                // Quien realiza el cambio conserva su acceso: siempre queda un administrador activo.
                if ($user->is($actor) && ! $user->isActiveAdministrator()) {
                    throw new AccountChangeNotAllowed(
                        'No podés desactivar tu propia cuenta ni quitarte el acceso de administrador.'
                    );
                }

                if ($user->isDirty('email')) {
                    $user->email_verified_at = null;
                }

                $this->revokeCredentialsWhenNeeded($user);

                if (! $user->exists || $user->isDirty()) {
                    $user->save();
                    $this->recordChange($actor, $user, $before);
                }

                return $user->refresh();
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $field = str_contains($exception->getMessage(), 'name_key') ? 'name' : 'email';
            throw ValidationException::withMessages([
                $field => $field === 'name' ? UniqueUsername::MESSAGE : 'Este email ya está registrado.',
            ]);
        }
    }

    /**
     * Bloquea las cuentas involucradas en un orden estable para serializar cambios simultáneos.
     *
     * @return Collection<int, User>
     */
    private function lockAccounts(User $administrator, ?User $target): Collection
    {
        $ids = [$administrator->id];

        if ($target) {
            $ids[] = $target->id;
        }

        return User::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Revoca sesiones y enlaces de recuperación al desactivar una cuenta o cambiar su rol o correo.
     */
    private function revokeCredentialsWhenNeeded(User $user): void
    {
        if (! $user->exists || ($user->is_active && ! $user->isDirty(['is_admin', 'email']))) {
            return;
        }

        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $user->getRawOriginal('email'))->delete();
        $user->remember_token = Str::random(60);
    }

    /**
     * Registra la creación o actualización sin incluir contraseñas ni tokens.
     *
     * @param  array<string, mixed>|null  $before  Datos anteriores; null indica una cuenta nueva.
     */
    private function recordChange(User $actor, User $user, ?array $before): void
    {
        $created = $before === null;

        $this->activities->record(
            $actor->id,
            $created ? 'admin.user_created' : 'admin.user_updated',
            ($created ? 'Creaste la cuenta de ' : 'Actualizaste la cuenta de ').$user->name.'.',
            [
                'target_user_id' => $user->id,
                'before' => $before,
                'after' => $user->only(self::AUDIT_FIELDS),
            ]
        );
    }
}
