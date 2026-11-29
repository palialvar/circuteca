<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Comprueba la disponibilidad del nombre sin depender de la intercalación del motor SQL. */
class UniqueUsername implements ValidationRule
{
    public const MESSAGE = 'Este nombre de usuario ya está en uso. Elegí otro.';

    /** Permite conservar el nombre de la propia cuenta al editarla. */
    public function __construct(private ?int $ignoreId = null) {}

    /** Rechaza nombres equivalentes, incluidas las cuentas desactivadas. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $query = User::where('name_key', User::usernameKey($value));
        if ($this->ignoreId !== null) {
            $query->where('id', '!=', $this->ignoreId);
        }
        if ($query->exists()) {
            $fail(self::MESSAGE);
        }
    }
}
