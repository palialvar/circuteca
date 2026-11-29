<?php

namespace App\Services;

use App\Models\Friendship;
use App\Models\User;

/**
 * Centraliza el permiso de consulta de perfiles y colecciones dentro del círculo.
 */
class CircleAccessService
{
    /**
     * Exige cuentas activas y una relación aceptada antes de permitir la consulta.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException Si falta una cuenta activa o una relación aceptada.
     */
    public function authorize(User $viewer, User $member): void
    {
        abort_unless(
            $viewer->is_active && $member->is_active,
            403,
            'Esta cuenta no está disponible.'
        );

        $accepted = Friendship::query()
            ->where(
                'user_low_id',
                min($viewer->id, $member->id)
            )
            ->where(
                'user_high_id',
                max($viewer->id, $member->id)
            )
            ->where('status', 'accepted')
            ->exists();

        abort_unless(
            $accepted,
            403,
            'Solo podés consultar esta información de personas de tu círculo.'
        );
    }
}
