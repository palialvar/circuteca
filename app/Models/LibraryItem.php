<?php

namespace App\Models;

use App\Support\BookDescription;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Representa el ejemplar físico de un usuario, con lectura, puntaje y disponibilidad propios.
 */
#[Fillable([
    'user_id',
    'book_id',
    'reading_status',
    'availability_status',
    'rating',
])]
class LibraryItem extends Model
{
    /** Busca el título visible del ejemplar o sus autores antes de paginar. */
    public function scopeMatchingBook(Builder $query, string $term, bool $includeIsbn = false): void
    {
        $term = trim($term);
        if ($term === '') return;

        $pattern = fn (string $value) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
        $text = $pattern($term);
        $encoded = $pattern(substr(json_encode($term, JSON_UNESCAPED_SLASHES), 1, -1));

        $query->where(function (Builder $matches) use ($text, $encoded, $includeIsbn) {
            $matches->whereRaw("LOWER(custom_title) LIKE LOWER(?) ESCAPE '!'", [$text])
                ->orWhere(fn (Builder $original) => $original->whereNull('custom_title')
                    ->whereHas('book', fn (Builder $books) => $books
                        ->whereRaw("LOWER(title) LIKE LOWER(?) ESCAPE '!'", [$text])))
                ->orWhereHas('book', function (Builder $books) use ($text, $encoded, $includeIsbn) {
                    $books->where(function (Builder $fields) use ($text, $encoded, $includeIsbn) {
                        $fields->whereRaw("LOWER(authors) LIKE LOWER(?) ESCAPE '!'", [$text])
                            ->orWhereRaw("LOWER(authors) LIKE LOWER(?) ESCAPE '!'", [$encoded]);
                        if ($includeIsbn) $fields->orWhereRaw("isbn LIKE ? ESCAPE '!'", [$text]);
                    });
                });
        });
    }

    protected $hidden = ['cover_path'];

    protected $appends = ['cover_url'];

    protected function synopsis(): Attribute
    {
        return Attribute::make(get: fn (?string $value) => BookDescription::plainText($value));
    }

    public function effectiveTitle(): ?string
    {
        return $this->custom_title ?? $this->book?->title;
    }

    public function effectiveLanguage(): ?string
    {
        return $this->custom_language ?? $this->book?->language;
    }

    /** Aplica las correcciones solo a la representación de este ejemplar. */
    public function toArray(): array
    {
        $data = parent::toArray();
        if (isset($data['book'])) {
            $data['book']['title'] = $this->effectiveTitle();
            $data['book']['language'] = $this->effectiveLanguage();
        }

        return $data;
    }

    /** Obtiene la portada personalizada sin modificar los metadatos compartidos. */
    protected function coverUrl(): Attribute
    {
        return Attribute::make(get: fn () => $this->cover_path
            ? url(Storage::disk(config('filesystems.book_covers_disk'))->url($this->cover_path))
            : null);
    }

    /** Resuelve la imagen del ejemplar o, en su defecto, la del catálogo. */
    public function effectiveThumbnail(): ?string
    {
        return $this->cover_url ?? $this->book?->thumbnail;
    }

    public const READING_STATUSES = [
        'to_read',
        'reading',
        'read',
    ];

    public const CIRCLE_VISIBLE_STATUSES = [
        'available_for_loan', 'available_for_gift', 'available_for_loan_and_gift',
        'reserved', 'loaned', 'gift_pending', 'gifted',
    ];

    public const MANUAL_AVAILABILITY_STATUSES = [
        'not_offered',
        'available_for_loan',
        'available_for_gift',
        'available_for_loan_and_gift',
    ];

    public const LOAN_AVAILABILITY_STATUSES = [
        'available_for_loan',
        'available_for_loan_and_gift',
    ];

    public const GIFT_AVAILABILITY_STATUSES = [
        'available_for_gift',
        'available_for_loan_and_gift',
    ];

    public const AVAILABILITY_STATUSES = [
        'not_offered',
        'available_for_loan',
        'available_for_gift',
        'available_for_loan_and_gift',
        'loaned',
        'gift_pending',
        'gifted',
        'reserved',
    ];

    /**
     * Define las conversiones de los atributos al leer y guardar el modelo.
     *
     * @return array<string, string> Tipos de conversión por atributo.
     */
    protected function casts(): array
    {
        return [
            'rating' => 'float',
        ];
    }

    /**
     * Relaciona el ejemplar físico con sus metadatos bibliográficos compartidos.
     *
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * Relaciona el ejemplar físico con su propietario.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Obtiene los movimientos históricos registrados para este ejemplar.
     *
     * @return HasMany<Circulation, $this>
     */
    public function circulations(): HasMany
    {
        return $this->hasMany(Circulation::class);
    }

    /**
     * Obtiene el movimiento vigente más reciente del ejemplar.
     *
     * @return HasOne<Circulation, $this>
     */
    public function activeCirculation(): HasOne
    {
        return $this->hasOne(Circulation::class)
            ->whereIn('status', Circulation::ACTIVE_STATUSES)
            ->latest('id');
    }

    /**
     * Obtiene la reserva vigente o la solicitud de regalo que bloquea el ejemplar.
     *
     * @return HasOne<BookRequest, $this>
     */
    public function activeReservation(): HasOne
    {
        return $this->hasOne(BookRequest::class)
            ->where(function (Builder $requests) {
                $requests->where('status', 'reserved')
                    ->orWhere(fn (Builder $pending) => $pending
                        ->where('type', 'gift')->where('status', 'pending'));
            })
            ->select(
                'id',
                'library_item_id',
                'requester_id',
                'type',
                'status',
                'reserved_at'
            )
            ->with('requester:id,name');
    }

    /**
     * Lista regalos de cuentas activas, incluidas sus reservas hasta registrar la entrega.
     *
     * @param Builder<LibraryItem> $query Consulta sobre la que se aplica el filtro público.
     * @return Builder<LibraryItem>
     */
    public function scopePublicGifts(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $gifts) {
                $gifts->whereIn('availability_status', self::GIFT_AVAILABILITY_STATUSES)
                    ->orWhere(fn (Builder $reserved) => $reserved
                        ->where('availability_status', 'reserved')
                        ->whereHas('activeReservation', fn (Builder $requests) => $requests->where('type', 'gift')));
            })
            ->whereHas('book')
            ->whereHas('owner', fn (Builder $owners) => $owners->where('is_active', true))
            ->whereDoesntHave('activeCirculation')
            ->whereDoesntHave('activeReservation', fn (Builder $requests) => $requests->where('type', 'loan'));
    }
}
