<?php

namespace App\Models\Post;

use Illuminate\Database\Eloquent\Model;

class PostStatus extends Model
{
    public const LOCKED_ALIAS = 'hidden-no-publishing';

    public const MODERATION_ALIAS = 'under-moderation';

    public const SCHEDULED_ALIAS = 'scheduled';

    public const PUBLISHED_ALIAS = 'published';

    public const INTERNAL_ALIASES = [self::LOCKED_ALIAS, self::MODERATION_ALIAS, self::SCHEDULED_ALIAS];

    protected $fillable = [
        'title',
        'alias',
        'for_create',
    ];

    public $timestamps = false;

    protected $casts = [
        'for_create' => 'boolean',
    ];

    public static function idFor(string $alias): int
    {
        return static::query()->where('alias', $alias)->firstOrFail(['id'])->id;
    }

    public function posts()
    {
        return $this->hasMany(Post::class, 'status_id');
    }
}
