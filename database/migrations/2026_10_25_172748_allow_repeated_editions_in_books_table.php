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
            $table->dropUnique('books_identity_key_unique');
            $table->dropUnique('books_google_volume_id_unique');

            $table->index('identity_key');
            $table->index('google_volume_id');
        });
    }

    public function down(): void
    {
        $repeatedIdentity = DB::table('books')
            ->select('identity_key')
            ->groupBy('identity_key')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        $repeatedGoogleId = DB::table('books')
            ->select('google_volume_id')
            ->groupBy('google_volume_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($repeatedIdentity || $repeatedGoogleId) {
            throw new RuntimeException(
                'No se puede revertir esta migracion mientras existan '
                .'libros con identificadores bibliograficos repetidos.'
            );
        }

        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex('books_identity_key_index');
            $table->dropIndex('books_google_volume_id_index');

            $table->unique('identity_key');
            $table->unique('google_volume_id');
        });
    }
};