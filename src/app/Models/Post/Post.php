<?php

namespace App\Models\Post;

use App\Models\PostComment\PostComment;
use App\Models\User\User;
use App\Traits\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Stevebauman\Purify\Casts\PurifyHtmlOnGet;

class Post extends Model
{
    use Filterable;

    protected $fillable = [
        'user_id',
        'title',
        'preview',
        'content',
        'status_id',
        'scheduled_at',
        'published_at',
    ];

    protected $casts = [
        'preview' => PurifyHtmlOnGet::class.':post',
        'content' => PurifyHtmlOnGet::class.':post',
        'scheduled_at' => 'immutable_datetime',
        'published_at' => 'immutable_datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function status()
    {
        return $this->belongsTo(PostStatus::class, 'status_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PostTag::class, 'post_tag_assignments')->orderBy('post_tags.title');
    }

    public function scopeWithAnyTag(Builder $query, array $tagIds): Builder
    {
        return $tagIds ? $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($tagIds)) : $query;
    }

    public function scopeWithStatusAlias(Builder $query, string $alias): Builder
    {
        return $query->whereHas('status', fn (Builder $statuses) => $statuses->where('alias', $alias));
    }

    public function views()
    {
        return $this->hasMany(PostView::class, 'post_id');
    }

    public function comments()
    {
        return $this->hasMany(PostComment::class, 'post_id');
    }
}
