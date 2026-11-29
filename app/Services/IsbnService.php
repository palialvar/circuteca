<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Valida y normaliza identificadores ISBN procedentes de Google Books o de carga manual.
 */
class IsbnService
{
    /**
     * Selecciona un ISBN válido de los identificadores y convierte ISBN-10 a ISBN-13 cuando corresponde.
     *
     * @param array<int, array<string, mixed>> $identifiers Identificadores bibliográficos recibidos del proveedor.
     */
    public function normalize(array $identifiers): ?string
    {
        foreach (['ISBN_13', 'ISBN_10'] as $type) {
            foreach ($identifiers as $identifier) {
                if (($identifier['type'] ?? null) !== $type) {
                    continue;
                }

                $value = strtoupper(preg_replace(
                    '/[\s-]+/',
                    '',
                    $identifier['identifier'] ?? ''
                ));

                if (
                    $type === 'ISBN_13'
                    && preg_match('/^\d{13}$/', $value)
                ) {
                    return $value;
                }

                if (
                    $type === 'ISBN_10'
                    && preg_match('/^\d{9}[\dX]$/', $value)
                ) {
                    $base = '978' . substr($value, 0, 9);
                    $sum = 0;

                    for ($i = 0; $i < 12; $i++) {
                        $sum += (int) $base[$i]
                            * ($i % 2 === 0 ? 1 : 3);
                    }

                    $checkDigit = (10 - ($sum % 10)) % 10;

                    return $base . $checkDigit;
                }
            }
        }

        return null;
    }

    /**
     * Normaliza el ISBN ingresado a mano y rechaza los valores que no superan la validación.
     *
     * @throws ValidationException Si el ISBN ingresado no es válido.
     */
    public function normalizeManual(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = strtoupper(preg_replace(
            '/[\s-]+/',
            '',
            $value
        ));

        if (preg_match('/^97[89]\d{10}$/', $value)) {
            $sum = 0;

            for ($i = 0; $i < 12; $i++) {
                $sum += (int) $value[$i]
                    * ($i % 2 === 0 ? 1 : 3);
            }

            $expected = (10 - ($sum % 10)) % 10;

            if ($expected === (int) $value[12]) {
                return $value;
            }
        }

        if (preg_match('/^\d{9}[\dX]$/', $value)) {
            $sum = 0;

            for ($i = 0; $i < 10; $i++) {
                $digit = $value[$i] === 'X'
                    ? 10
                    : (int) $value[$i];

                $sum += $digit * (10 - $i);
            }

            if ($sum % 11 === 0) {
                return $this->normalize([
                    [
                        'type' => 'ISBN_10',
                        'identifier' => $value,
                    ],
                ]);
            }
        }

        throw ValidationException::withMessages([
            'isbn' => 'Ingresá un ISBN válido de 10 o 13 caracteres, o dejá el campo vacío.',
        ]);
    }
}