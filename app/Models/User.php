<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * Representa una cuenta, sus permisos y sus datos de perfil; oculta las credenciales al serializar.
 */
#[Fillable([
    'name',
    'email',
    'password',
    'photo_path',
    'location',
])]
#[Hidden(['password', 'remember_token', 'name_key'])]
class User extends Authenticatable
{
    /** Calcula una clave única sin distinguir mayúsculas ni espacios sobrantes. */
    public static function usernameKey(string $name): string
    {
        return hash('sha256', Str::lower(Str::squish($name)));
    }

    /** Conserva el nombre visible y actualiza su clave interna al crear o editar la cuenta. */
    protected function name(): Attribute
    {
        return Attribute::make(set: fn (string $name) => [
            'name' => Str::squish($name),
            'name_key' => self::usernameKey($name),
        ]);
    }

    /** Devuelve la URL privada de la foto propia, sin exponer su ruta de almacenamiento. */
    protected function photoUrl(): Attribute
    {
        return Attribute::make(get: fn () => $this->photo_path
            ? '/api/profile/photo?v=' . substr(hash('sha256', $this->photo_path), 0, 16)
            : null);
    }

    protected $attributes = [
        'is_admin' => false,
        'is_subscriber' => false,
        'is_active' => true,
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Define las conversiones de atributos, incluido el hash automático de la contraseña.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'is_subscriber' => 'boolean',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Indica si la cuenta conserva permisos para administrar la aplicación.
     */
    public function isActiveAdministrator(): bool
    {
        return $this->is_admin && $this->is_active;
    }

    /** Solicita el correo de recuperación sin cambiar la validación de tokens de Laravel. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token, $this->email));
    }

    /**
     * Obtiene los eventos del historial privado de esta cuenta.
     *
     * @return HasMany<Activity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }
}
