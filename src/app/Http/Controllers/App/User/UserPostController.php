<?php

namespace App\Http\Controllers\App\User;

use App\Helpers\Helper;
use App\Models\Post\PostTag;
use App\Http\Requests\Post\PostListRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Post\SavePostRequest;
use App\Http\Resources\App\Post\PostResource;
use App\Http\Resources\App\Post\PostShowResource;
use App\Http\Resources\PaginateResource;
use App\Services\App\Post\PostService;
use App\Services\App\Post\PostStatusService;
use App\Jobs\SendTelegramLogJob;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class UserPostController extends Controller
{
    /**
     * @param PostService $postService
     * @return \Inertia\Response
     */
    public function index(
        PostListRequest $request,
        PostService $postService,
    ): Response
    {
        $posts = $postService->getPostByUserIdPaginate(Auth::id(), PostService::POSTS_PAGINATE, $request->tagIds(), $request->validated('status'));
        $authUser = Helper::getUserData();

        return Inertia::render('UserPost/UserPosts', [
            'authUser' => $authUser,
            'posts' => PostResource::collection($posts->items()),
            'availableTags' => PostTag::catalog(),
            'selectedTags' => $request->tagIds(),
            'pagination' => PaginateResource::make($posts),
        ]);
    }

    /**
     * @param int $id
     * @param PostStatusService $postStatusService
     * @return Response
     */
    public function edit(int $id, PostStatusService $postStatusService, PostService $postService): Response
    {
        $authUser = Helper::getUserData();
        $post = $postService->getOwnedPost($id);
        $statuses = $postStatusService->getCreatePostStatuses();

        return Inertia::render('UserPost/UserPostEdit', [
            'authUser' => $authUser,
            'statuses' => $statuses,
            'availableTags' => PostTag::catalog(),
            'post' => PostShowResource::make($post),
            'listQuery' => $this->listQuery(),
        ]);
    }

    /**
     * @param int $id
     * @param SavePostRequest $request
     * @param \App\Services\App\Post\PostService $postService
     * @return RedirectResponse
     */
    public function update(int $id, SavePostRequest $request, PostService $postService): RedirectResponse
    {
        $post = $postService->update($id, $request->validated());

        if ($post->wasChanged(['title', 'content', 'status_id'])) {
            SendTelegramLogJob::dispatch('Обновлен пост: ' . route('post.show', ['id' => $post->id]))->afterResponse();
        }

        return Redirect::route('user.posts', $this->listQuery());
    }

    private function listQuery(): array
    {
        $page = request()->integer('page', 1);
        $status = request()->query('status');

        return array_filter([
            'page' => $page > 1 ? $page : null,
            'status' => is_string($status) ? $status : null,
            'tags' => request()->query('tags'),
        ]);
    }
}
