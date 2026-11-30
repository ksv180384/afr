<?php

namespace App\Services\App\Post;

use App\Helpers\Helper;
use App\Models\Post\Post;
use App\Models\Post\PostView;
use App\Models\Post\PostStatus;
use App\Models\Post\PostTag;
use App\Services\App\HtmlTruncatorService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostService
{
    const POSTS_PAGINATE = 10;

    const POST_PREVIEW_LENGTH = 400;

    /**
     * @param int $paginateCount
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getPostPaginate(int $paginateCount, array $tagIds = []): LengthAwarePaginator
    {
        $post = Post::query()
            ->select([
                'id',
                'user_id',
                'title',
                'preview',
                'created_at',
                'updated_at',
            ])
            ->with(['user:id,name,avatar', 'tags'])
            ->withAnyTag($tagIds)
            ->withCount(['views', 'comments' => function ($q) {
                $q->where('is_show', true);
            }])
            ->whereHas('status', function ($q) {
                $q->where('alias', 'published');
            })
            ->orderByDesc('created_at')
            ->paginate($paginateCount);

        return $post;
    }

    public function getPostByUserIdPaginate(int $userId, int $paginateCount, array $tagIds = [], ?string $status = null): LengthAwarePaginator
    {
        $posts = Post::query()
            ->select([
                'id',
                'user_id',
                'title',
                'preview',
                'status_id',
                'created_at',
                'updated_at',
            ])
            ->with([
                'user:id,name,avatar,rang_id',
                'user.rang',
                'status',
                'tags',
            ])
            ->withCount(['views', 'comments' => function ($q) {
                $q->where('is_show', true);
            }])
            ->withAnyTag($tagIds)
            ->when($status, fn ($q) => $q->whereHas('status', fn ($statuses) => $statuses->where('alias', $status)))
            ->where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->paginate($paginateCount);

        return $posts;
    }

    /**
     * @param int $id
     * @return Post
     */
    public function getPostByIdAvailable(int $id): Post
    {
        return Post::query()->with('tags')
            ->where(function ($q) {
                $q->whereHas('status', function ($q) {
                    $q->where('alias', 'published');
                })->orWhere(function ($q){
                    $q->whereHas('status', function ($q) {
                        $q->where('alias', 'draft');
                    })->whereNotNull('user_id')->where('user_id', Auth::id());
                });
            })
            ->where('id', $id)
            ->firstOrFail();
    }

    public function getOwnedPost(int $id): Post
    {
        return Post::query()->with('tags')->where('user_id', Auth::id())->findOrFail($id);
    }

    public function create(array $postData): Post
    {
        return DB::transaction(function () use ($postData) {
            $tagIds = $postData['tag_ids'] ?? [];
            unset($postData['tag_ids']);
            $post = Post::create([...$this->withPreview($postData), 'user_id' => Auth::id()]);
            $this->syncTags($post, $tagIds);

            return $post;
        });
    }

    public function update(int $postId, array $postData): Post
    {
        return DB::transaction(function () use ($postId, $postData) {
            $post = Post::query()->where('user_id', Auth::id())->lockForUpdate()->findOrFail($postId);
            abort_if($post->status?->alias === PostStatus::LOCKED_ALIAS, 403);

            $tagIds = $postData['tag_ids'] ?? null;
            unset($postData['tag_ids']);
            if (isset($postData['content'])) {
                if ($postData['content'] === $post->content) {
                    unset($postData['content']);
                } else {
                    $postData = $this->withPreview($postData);
                }
            }

            $post->fill($postData);
            if ($post->isDirty()) {
                $post->save();
            }
            if ($tagIds !== null) {
                $this->syncTags($post, $tagIds);
            }

            return $post;
        });
    }

    private function syncTags(Post $post, array $tagIds): void
    {
        // Keep selected tags available until the surrounding post transaction commits.
        if ($tagIds) {
            $available = PostTag::query()->whereKey($tagIds)->orderBy('id')->sharedLock()->pluck('id');
            if ($available->count() !== count($tagIds)) {
                throw ValidationException::withMessages(['tag_ids' => 'Список тегов изменился. Проверьте выбранные теги.']);
            }
        }

        $post->tags()->sync($tagIds);
    }

    private function withPreview(array $postData): array
    {
        $postData['preview'] = (new HtmlTruncatorService())->truncateTextInHtml($postData['content'], self::POST_PREVIEW_LENGTH);

        return $postData;
    }

    /**
     * Помечаем пост прочитанным определенным пользователем
     * @param int $postId
     * @return void
     */
    public function markViewedPost(int $postId): void
    {
        $userId = Auth::id();
        $userKey = Helper::getUserKey();
        if ($userKey === null) {
            return;
        }

        $postView = PostView::query()
            ->where('post_id', $postId)
            ->where(function ($q) use ($userId, $userKey) {
                $q->where('user_key', $userKey);
                if ($userId !== null) {
                    $q->orWhere('user_id', $userId);
                }
            })
            ->first();

        if(!$postView){
            PostView::query()->create([
                'user_id' => $userId ?? null,
                'post_id' => $postId,
                'user_key' => $userKey,
            ]);
        }
        else{
            if(!$postView->user_id && $userId){
                $postView->user_id = $userId;
            }
            if(!$postView->user_key){
                $postView->user_key = $userKey;
            }
            $postView->save();
        }
    }
}
