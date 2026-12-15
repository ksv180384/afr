<?php

namespace App\Services\App\Post;

use App\Helpers\Helper;
use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\Post\PostTag;
use App\Models\Post\PostView;
use App\Services\App\HtmlTruncatorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PostService
{
    const POSTS_PAGINATE = 10;

    const POST_PREVIEW_LENGTH = 400;

    public function __construct(private readonly PostPublicationService $publication) {}

    private function postCards(array $tagIds): Builder
    {
        return Post::query()
            ->select([
                'id',
                'user_id',
                'title',
                DB::raw('COALESCE(feed_preview, preview) AS preview'),
                'images_count',
                'published_at',
                'created_at',
                'updated_at',
            ])
            ->with('tags')
            ->withAnyTag($tagIds)
            ->withViewCount()
            ->withCount(['comments' => function ($q) {
                $q->where('is_show', true);
            }]);
    }

    public function getPostPaginate(int $paginateCount, array $tagIds = []): Paginator
    {
        return $this->postCards($tagIds)
            ->with('user:id,name,avatar')
            ->withStatusAlias(PostStatus::PUBLISHED_ALIAS)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->simplePaginate($paginateCount);
    }

    public function getPostByUserIdPaginate(int $userId, int $paginateCount, array $tagIds = [], ?string $status = null): LengthAwarePaginator
    {
        return $this->postCards($tagIds)
            ->addSelect(['status_id', 'scheduled_at'])
            ->with([
                'user:id,name,avatar,rang_id',
                'user.rang',
                'status',
            ])
            ->when($status, fn ($q) => $q->whereHas('status', fn ($statuses) => $statuses->where('alias', $status)))
            ->where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->paginate($paginateCount);
    }

    public function getPostByIdAvailable(int $id): Post
    {
        return Post::query()->with('tags')
            ->where(function ($q) {
                $q->withStatusAlias(PostStatus::PUBLISHED_ALIAS)->orWhere(function ($q) {
                    $q->withStatusAlias('draft')->whereNotNull('user_id')->where('user_id', Auth::id());
                });
            })
            ->where('id', $id)
            ->firstOrFail();
    }

    public function getOwnedPost(int $id): Post
    {
        return Post::query()->with('tags')->where('user_id', Auth::id())->findOrFail($id);
    }

    public function readPublishedContent(int $id): array
    {
        $post = Post::query()->withStatusAlias(PostStatus::PUBLISHED_ALIAS)->findOrFail($id, ['id', 'content']);
        if ($this->isViewRequest()) {
            $this->markViewedPost($post->id);
        }

        return [
            'content' => $post->content,
            'views_count' => (int) Post::query()->withViewCount()->whereKey($id)->value('views_count'),
        ];
    }

    public function galleryImages(int $id): array
    {
        // Feed cards show published posts, while the author's own list includes every status.
        $post = Post::query()
            ->where(function ($query) {
                $query->withStatusAlias(PostStatus::PUBLISHED_ALIAS);
                if (Auth::check()) {
                    $query->orWhere('user_id', Auth::id());
                }
            })
            ->findOrFail($id, ['content']);

        return (new HtmlTruncatorService)->previewImages($post->content);
    }

    public function create(array $postData): Post
    {
        return DB::transaction(function () use ($postData) {
            $post = new Post($this->withPreview([
                'user_id' => Auth::id(),
                'title' => $postData['title'],
                'content' => $postData['content'],
            ]));
            $this->publication->submit($post, Auth::user(), $postData['status_id'], $postData['scheduled_at'] ?? null);
            $post->save();
            $this->syncTags($post, $postData['tag_ids'] ?? []);

            return $post;
        });
    }

    public function update(int $postId, array $postData): Post
    {
        return DB::transaction(function () use ($postId, $postData) {
            $post = Post::query()->where('user_id', Auth::id())->lockForUpdate()->findOrFail($postId);
            abort_if($post->status?->alias === PostStatus::LOCKED_ALIAS, 403);

            if (isset($postData['status_id'])) {
                $post->title = $postData['title'];
                if ($postData['content'] !== $post->content) {
                    $post->fill($this->withPreview(['content' => $postData['content']]));
                }
                $this->publication->submit($post, Auth::user(), $postData['status_id'], $postData['scheduled_at'] ?? null);
            }

            if ($post->isDirty()) {
                $post->save();
            }
            if (isset($postData['tag_ids'])) {
                $this->syncTags($post, $postData['tag_ids']);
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
        $postData['preview'] = (new HtmlTruncatorService)->truncateTextInHtml($postData['content'], self::POST_PREVIEW_LENGTH);

        return $postData;
    }

    public function isViewRequest(): bool
    {
        $request = request();

        // A stale Inertia visit gets a 409 and is retried as a document navigation.
        if ($request->inertia() && $request->header('X-Inertia-Version', '') !== Inertia::getVersion()) {
            return false;
        }

        return $request->isMethod('GET') && ! $request->prefetch()
            && ! $request->hasHeader('X-Inertia-Partial-Component')
            && $request->header('X-Post-Continuation') !== '1';
    }

    public function countAnonymousView(int $postId): void
    {
        // Check publication at increment time, without changing the post's updated_at.
        $counted = Post::query()->whereKey($postId)->withStatusAlias(PostStatus::PUBLISHED_ALIAS)
            ->toBase()->increment('anonymous_views_count');
        abort_unless($counted, 404);
    }

    public function markViewedPost(int $postId): void
    {
        $userKey = Helper::getUserKey();
        if ($userKey === null) {
            $this->countAnonymousView($postId);

            return;
        }

        $userId = Auth::id();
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
