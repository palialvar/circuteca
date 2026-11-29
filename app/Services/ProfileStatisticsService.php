<?php

namespace App\Services;

use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;

/**
 * Calcula las estadísticas privadas de biblioteca, wishlist y circulación de una cuenta.
 */
class ProfileStatisticsService
{
    /**
     * Obtiene los contadores privados de biblioteca, wishlist y circulación de la cuenta.
     *
     * @return array<string, int>
     */
    public function forUser(User $user): array
    {
        $library = LibraryItem::query()
            ->where('user_id', $user->id);

        return [
            'library_total' => (clone $library)->count(),

            'read_total' => (clone $library)
                ->where('reading_status', 'read')
                ->count(),

            'wishlist_total' => WishlistItem::query()
                ->where('user_id', $user->id)
                ->count(),

            'loaned_total' => (clone $library)
                ->where('availability_status', 'loaned')
                ->count(),

            'available_for_gift_total' => (clone $library)
                ->whereIn(
                    'availability_status',
                    LibraryItem::GIFT_AVAILABILITY_STATUSES
                )
                ->count(),
        ];
    }
}
