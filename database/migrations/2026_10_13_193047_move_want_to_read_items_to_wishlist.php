<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('library_items')
                ->where('reading_status', 'want_to_read')
                ->chunkById(100, function ($items) {
                    foreach ($items as $item) {
                        $identity = [
                            'user_id' => $item->user_id,
                            'book_id' => $item->book_id,
                        ];

                        $exists = DB::table('wishlist_items')
                            ->where($identity)->exists();

                        if (! $exists) {
                            DB::table('wishlist_items')->insert([
                                ...$identity,
                                'created_at' => $item->created_at,
                                'updated_at' => now(),
                            ]);
                        }

                        DB::table('library_items')
                            ->where('id', $item->id)->delete();
                    }
                });
        });
    }

    public function down(): void
    {
        throw new \RuntimeException(
            'Este traslado de datos no tiene una reversion automatica.'
        );
    }
};