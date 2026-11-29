<?php

namespace App\Services;

use App\Models\Activity;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Registra actividad dentro de la misma transacción que la operación de negocio.
 */
class ActivityRecorder
{
    /**
     * Guarda el evento y sus metadatos; exige una transacción activa para evitar registros parciales.
     *
     * @param array<string, mixed> $metadata Datos del evento que se conservarán en el historial.
     * @throws LogicException Si se intenta registrar actividad fuera de una transacción.
     */
    public function record(
        int $userId,
        string $type,
        string $description,
        array $metadata = []
    ): Activity {
        if (DB::transactionLevel() < 1) {
            throw new LogicException(
                'La actividad debe registrarse dentro de una transaccion.'
            );
        }

        return Activity::create([
            'user_id' => $userId,
            'type' => $type,
            'description' => $description,
            'metadata' => $metadata,
        ]);
    }
}