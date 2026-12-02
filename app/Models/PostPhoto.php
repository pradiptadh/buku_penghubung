<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostPhoto extends Model
{
    protected $guarded = ['id'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * URL publik foto (path absolut — aman di balik proxy HTTPS).
     */
    public function url(): string
    {
        return '/storage/'.$this->path;
    }
}
