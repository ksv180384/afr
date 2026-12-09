<?php

namespace App\Http\Controllers\Admin\Post;

use App\Helpers\Helper;
use App\Models\Post\Post;
use App\Models\Post\PostTag;
use App\Http\Requests\Post\PostListRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Post\UpdatePostStatusRequest;
use App\Http\Resources\Admin\PaginateResource;
use App\Http\Resources\Admin\Post\PostResource;
use App\Services\Admin\Post\PostService;
use App\Services\App\Post\PostStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    /**
     * @param PostService $postService
     * @param PostStatusService $postStatusService
     * @return \Inertia\Response
     */
    public function index(PostListRequest $request, PostService $postService, PostStatusService $postStatusService): Response|RedirectResponse
    {
        $authUser = Helper::getUserData();
        $posts = $postService->getPostPaginate(PostService::POSTS_PAGINATE, $request->tagIds(), $request->validated('status'));
        if ($posts->currentPage() > $posts->lastPage()) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $posts->lastPage()]));
        }
        $postStatuses = $postStatusService->getPostStatuses();

        return Inertia::render('Post/Posts', [
            'authUser' => $authUser,
            'postStatuses' => $postStatuses,
            'posts' => PostResource::collection($posts->items()),
            'availableTags' => PostTag::catalog(),
            'selectedTags' => $request->tagIds(),
            'paginate' => PaginateResource::make($posts),
        ]);
    }

    public function show(int $id)
    {

    }

    public function updateStatus(int $id, UpdatePostStatusRequest $request): JsonResponse|RedirectResponse
    {
        Post::findOrFail($id)->update($request->validated());
        if ($request->header('X-Inertia')) {
            return back(303);
        }

        return response()->json(['message' => 'Статус поста успешно обновлен']);
    }
}
