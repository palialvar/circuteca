<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relaciona a un usuario con una edición que desea conseguir, sin representar una copia propia.
 */
#[Fillable(['user_id', 'book_id'])]
class WishlistItem extends Model
{
    /**
     * Relaciona la entrada de wishlist con la edición deseada.
     *
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
