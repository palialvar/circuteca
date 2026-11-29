<?php

namespace App\Services\Admin;

use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;

/**
 * Calcula los indicadores globales que consulta el panel administrativo.
 */
class DashboardService
{
    /**
     * Cuenta usuarios, colecciones, préstamos, regalos y reservas según su estado actual.
     *
     * @return array<string, int> Contadores globales por indicador.
     */
    public function statistics(): array
    {
        return [
            'users' => User::count(),
            'active_users' => User::where('is_active', true)->count(),
            'inactive_users' => User::where('is_active', false)->count(),
            'administrators' => User::where('is_admin', true)->where('is_active', true)->count(),
            'library_items' => LibraryItem::count(),
            'wishlist_items' => WishlistItem::count(),
            'active_loans' => Circulation::where('type', 'loan')->where('status', 'loaned')->count(),
            'returned_loans' => Circulation::where('type', 'loan')->where('status', 'returned')->count(),
            'delivered_gifts' => Circulation::where('type', 'gift')->where('status', 'delivered')->count(),
            'public_gifts' => LibraryItem::publicGifts()->count(),
            'reservations' => BookRequest::where('status', 'reserved')->count(),
        ];
    }
}
