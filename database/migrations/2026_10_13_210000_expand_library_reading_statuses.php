<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('library_items', function (Blueprint $table) {
            $table->enum('reading_status', [
                'want_to_read', 'to_read', 'reading', 'read', 'loaned',
            ])->change();
        });
    }

    public function down(): void
    {
        if (DB::table('library_items')->whereIn('reading_status', ['to_read', 'loaned'])->exists()) {
            throw new RuntimeException('Hay libros Por leer o Prestados. Cambia su estado antes de revertir esta migracion.');
        }

        Schema::table('library_items', function (Blueprint $table) {
            $table->enum('reading_status', ['want_to_read', 'reading', 'read'])->change();
        });
    }
};
