<?php

namespace App\Services\App\Post;

use App\Exceptions\Admin\Post\StatusCannotBeDeletedException;
use App\Models\Post\PostStatus;
use Illuminate\Database\Eloquent\Collection;

class PostStatusService
{
    public function getCreatePostStatuses(): Collection
    {
        $postStatuses = PostStatus::query()
            ->where('for_create', true)
            ->whereNotIn('alias', PostStatus::INTERNAL_ALIASES)
            ->get(['id', 'title', 'alias']);

        return $postStatuses;
    }

    public function getPostStatuses(): Collection
    {
        $postStatuses = PostStatus::query()
            ->get(['id', 'title', 'alias']);

        return $postStatuses;
    }

    public function create(array $postData): PostStatus
    {
        $postStatus = PostStatus::query()->create($postData);

        return $postStatus;
    }

    public function update(int $id, array $postData): PostStatus
    {
        $postStatus = PostStatus::query()->findOrFail($id);

        $postStatus->update($postData);

        return $postStatus;
    }

    public function delete(int $id): void
    {
        $postStatus = PostStatus::query()->findOrFail($id);

        if (in_array($postStatus->alias, [PostStatus::MODERATION_ALIAS, PostStatus::SCHEDULED_ALIAS, PostStatus::PUBLISHED_ALIAS], true)
            || $postStatus->posts()->exists()) {
            throw new StatusCannotBeDeletedException;
        }

        $postStatus->delete();
    }
}
