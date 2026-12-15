<?php

namespace App\Models\Post;

use App\Models\PostComment\PostComment;
use App\Models\User\User;
use App\Services\App\HtmlTruncatorService;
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

    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            if ($post->isDirty(['content', 'preview'])) {
                $post->forceFill($post->feedGalleryAttributes());
            }
        });
    }

    public function feedGalleryAttributes(): array
    {
        if (stripos($this->attributes['content'] ?? '', '<img') === false) {
            return ['images_count' => 0, 'feed_preview' => null];
        }

        return (new HtmlTruncatorService)->feedGallery($this->content, $this->preview ?? '');
    }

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

    public function scopeWithViewCount(Builder $query): Builder
    {
        return $query->selectRaw(
            'posts.anonymous_views_count + (SELECT COUNT(*) FROM post_views WHERE post_views.post_id = posts.id) AS views_count'
        );
    }

    public function comments()
    {
        return $this->hasMany(PostComment::class, 'post_id');
    }
}
