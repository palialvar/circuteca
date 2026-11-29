<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa un evento persistente del historial privado de un usuario.
 */
#[Fillable([
    'user_id',
    'type',
    'description',
    'metadata',
])]
class Activity extends Model
{
    /**
     * Define las conversiones de los atributos al leer y guardar el modelo.
     *
     * @return array<string, string> Tipos de conversión por atributo.
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    /**
     * Relaciona el evento con la cuenta a cuyo historial pertenece.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}