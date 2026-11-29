<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            // Los registros históricos se conservan; la clave se asigna al reutilizarlos.
            $table->string('catalog_key', 128)->nullable()->unique();
        });
        Schema::table('library_items', function (Blueprint $table) {
            $table->index(['user_id', 'book_id']);
            $table->dropUnique(['user_id', 'book_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('library_items')->select('user_id', 'book_id')
            ->groupBy('user_id', 'book_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('No se puede revertir mientras una biblioteca tenga varios ejemplares del mismo libro.');
        }
        Schema::table('library_items', function (Blueprint $table) {
            $table->unique(['user_id', 'book_id']);
            $table->dropIndex(['user_id', 'book_id']);
        });
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('catalog_key');
        });
    }
};
