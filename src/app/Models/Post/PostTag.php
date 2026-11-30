<?php

namespace App\Models\Post;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PostTag extends Model
{
    public $timestamps = false;

    protected $fillable = ['title'];

    protected $hidden = ['pivot'];

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_tag_assignments');
    }

    public static function catalog(): Collection
    {
        return static::query()->orderBy('title')->get(['id', 'title']);
    }
}
