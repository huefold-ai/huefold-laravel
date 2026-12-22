<?php

namespace HueFold\Laravel\Models;

use Illuminate\Database\Eloquent\Model;

/** A post published from HueFold, as the latest delivery left it. */
class HueFoldPost extends Model
{
    protected $table = 'huefold_posts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['images' => 'array', 'json_ld' => 'array', 'published_at' => 'datetime', 'unpublished_at' => 'datetime', 'sequence' => 'integer', 'version' => 'integer'];
    }

    public function scopeLive($query)
    {
        return $query->where('status', 'live');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
