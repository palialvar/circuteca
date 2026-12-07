<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Publicación de un miembro; las imágenes permanecen en almacenamiento privado. */
class CommunityPost extends Model
{
    protected $fillable = ['body', 'image_path', 'image_disk'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function comments(): HasMany { return $this->hasMany(CommunityComment::class); }
}
