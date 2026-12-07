<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Comentario asociado a una publicación y a su autor. */
class CommunityComment extends Model
{
    protected $fillable = ['body', 'user_id'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function post(): BelongsTo { return $this->belongsTo(CommunityPost::class, 'community_post_id'); }
}
