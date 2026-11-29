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
            $table->string('google_volume_id', 100)
                ->nullable()
                ->change();

            $table->text('source_url')
                ->nullable()
                ->change();

            $table->json('genres')
                ->nullable();
        });
    }

    public function down(): void
    {
        $hasBooksWithoutGoogleData = DB::table('books')
            ->where(function ($query) {
                $query->whereNull('google_volume_id')
                    ->orWhereNull('source_url');
            })
            ->exists();

        if ($hasBooksWithoutGoogleData) {
            throw new RuntimeException(
                'No se puede revertir esta migracion mientras '
                . 'existan libros sin identificador o enlace de Google.'
            );
        }

        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('genres');

            $table->string('google_volume_id', 100)
                ->nullable(false)
                ->change();

            $table->text('source_url')
                ->nullable(false)
                ->change();
        });
    }
};