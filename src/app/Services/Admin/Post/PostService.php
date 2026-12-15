<?php

namespace App\Services\Admin\Post;

use App\Filters\PostFilter;
use App\Helpers\Helper;
use App\Models\Post\Post;
use App\Models\Post\PostView;
use App\Services\App\HtmlTruncatorService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class PostService
{
    const POSTS_PAGINATE = 10;

    const POST_PREVIEW_LENGTH = 400;

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getPostPaginate(int $paginateCount, array $tagIds = [], ?string $status = null): LengthAwarePaginator
    {
        $posts = Post::query()
            ->select([
                'id',
                'user_id',
                'title',
                'preview',
                'status_id',
                'scheduled_at',
                'created_at',
                'updated_at',
            ])
            ->with([
                'user:id,name,avatar,rang_id',
                'user.rang',
                'status',
                'tags',
            ])
            ->withViewCount()
            ->withCount(['comments' => function ($q) {
                $q->where('is_show', true);
            }])
            ->withAnyTag($tagIds)
            ->when($status, fn ($query) => $query->withStatusAlias($status))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($paginateCount);

        return $posts;
    }

    public function getPostByUserIdPaginate(int $userId, int $paginateCount): LengthAwarePaginator
    {
        $filter = new PostFilter(request());

        $posts = Post::query()
            ->select([
                'id',
                'user_id',
                'title',
                'preview',
                'status_id',
                'scheduled_at',
                'created_at',
                'updated_at',
            ])
            ->with([
                'user:id,name,avatar,rang_id',
                'user.rang',
                'status',
                'tags',
            ])
            ->withViewCount()
            ->withCount(['comments' => function ($q) {
                $q->where('is_show', true);
            }])
            ->filter($filter)
            ->where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->paginate($paginateCount);

        return $posts;
    }

    /**
     * @return mixed
     */
    public function create(array $postData): Post
    {
        $htmlTruncator = new HtmlTruncatorService;
        $preview = $htmlTruncator->truncateTextInHtml($postData['content'], self::POST_PREVIEW_LENGTH);

        $post = Post::create([
            'user_id' => Auth::id(),
            'title' => $postData['title'],
            'preview' => $preview,
            'content' => $postData['content'],
            'status_id' => $postData['status_id'],
        ]);

        return $post;
    }

    public function update(int $postId, array $postData): Post
    {
        $post = Post::query()->findOrFail($postId);

        if (! empty($postData['content'])) {
            $htmlTruncator = new HtmlTruncatorService;
            $preview = $htmlTruncator->truncateTextInHtml($postData['content'], self::POST_PREVIEW_LENGTH);
        }

        $post->update([
            //            'user_id' => Auth::id(),
            'title' => $postData['title'] ?? $post->title,
            'preview' => $preview ?? $post->preview,
            'content' => $postData['content'] ?? $post->content,
            'status_id' => $postData['status_id'] ?? $post->status_id,
        ]);

        return $post;
    }

    /**
     * Помечаем пост прочитанным определенным пользователем
     *
     * @return void
     */
    public function markViewedPost(int $postId)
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

        if (! $postView) {
            PostView::query()->create([
                'user_id' => $userId ?? null,
                'post_id' => $postId,
                'user_key' => $userKey,
            ]);
        } else {
            if (! $postView->user_id && $userId) {
                $postView->user_id = $userId;
            }
            if (! $postView->user_key) {
                $postView->user_key = $userKey;
            }
            $postView->save();
        }
    }
}
