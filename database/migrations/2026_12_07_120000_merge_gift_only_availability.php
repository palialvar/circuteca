<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Unifica las ofertas antiguas y la disponibilidad que recuperan los movimientos. */
    public function up(): void
    {
        DB::transaction(function () {
            foreach ([
                'library_items' => 'availability_status',
                'circulations' => 'previous_availability',
                'book_requests' => 'previous_availability',
            ] as $table => $column) {
                DB::table($table)->where($column, 'available_for_gift')
                    ->update([$column => 'available_for_loan_and_gift']);
            }
        });
    }

    /** La unificación no se revierte: no es posible distinguir las ofertas originales. */
    public function down(): void
    {
        // Se conserva la disponibilidad para evitar modificar ofertas posteriores.
    }
};
