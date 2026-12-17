<?php

namespace App\Http\Controllers\App;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Post\SavePostRequest;
use App\Http\Resources\App\PostComment\PostShowCommentResource;
use App\Http\Resources\App\Post\PostShowResource;
use App\Models\Post\PostStatus;
use App\Models\Post\PostTag;
use App\Services\App\PostComment\PostCommentService;
use App\Services\App\Post\PostService;
use App\Services\App\Post\PostStatusService;
use App\Services\App\ProverbService;
use App\Services\App\WordExerciseDictionary;
use App\Support\CookiePreferences;
use App\Support\InertiaSeoMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
/*
    public function index(PostService $postService)
    {
        $posts = $postService->getPostPaginate(PostService::POSTS_PAGINATE);

        $paginate = PaginateResource::make($posts);
    }
*/
    /**
     * @param PostStatusService $postStatusService
     * @return \Inertia\Response
     */
    public function create(PostStatusService $postStatusService): Response
    {
        $authUser = Helper::getUserData();
        $statuses = $postStatusService->getCreatePostStatuses();

        return Inertia::render('Post/PostCreate', [
            'authUser' => $authUser,
            'statuses' => $statuses,
            'availableTags' => PostTag::catalog(),
        ]);
    }

    public function preview(SavePostRequest $request): JsonResponse
    {
        return response()->json(['content' => $request->validated('content') ?? ''])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * @param SavePostRequest $request
     * @param PostService $postService
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(SavePostRequest $request, PostService $postService): RedirectResponse
    {
        $postService->create($request->validated());

        return Redirect::route('user.posts');
    }

    /**
     * @param int $id
     * @param PostStatusService $postStatusService
     * @return Response
     *
     */
    public function edit(int $id, PostStatusService $postStatusService, PostService $postService): Response
    {
        $authUser = Helper::getUserData();
        $post = $postService->getOwnedPost($id);
        $statuses = $postStatusService->getCreatePostStatuses();

        return Inertia::render('Post/PostEdit', [
            'authUser' => $authUser,
            'statuses' => $statuses,
            'availableTags' => PostTag::catalog(),
            'post' => PostShowResource::make($post),
        ]);
    }

    /**
     * @param int $id
     * @param SavePostRequest $request
     * @param PostService $postService
     * @return RedirectResponse
     */
    public function update(int $id, SavePostRequest $request, PostService $postService): RedirectResponse
    {
        $postService->update($id, $request->validated());

        return Redirect::route('user.posts');
    }

    public function content(int $id, PostService $postService): JsonResponse
    {
        return response()->json($postService->readPublishedContent($id))->header('Cache-Control', 'private, no-store');
    }

    public function anonymousView(int $id, PostService $postService): HttpResponse
    {
        if (! CookiePreferences::allowsAnalytics(request())) {
            $postService->countAnonymousView($id);
        }

        return response()->noContent();
    }

    public function images(int $id, PostService $postService): JsonResponse
    {
        return response()->json($postService->galleryImages($id))->header('Cache-Control', 'private, no-store');
    }

    /**
     * @param int $id
     * @param WordExerciseDictionary $dictionary
     * @param ProverbService $proverbService
     * @return Response
     */
    public function show(
        int $id,
        WordExerciseDictionary $dictionary,
        ProverbService $proverbService,
        PostService $postService,
        PostCommentService $postCommentService
    ): Response
    {
        $authUser = Helper::getUserData();
        $proverb = $proverbService->proverbRandomOne();
        $post = $postService->getPostByIdAvailable($id);

        $comments = $postCommentService->getPostComments($post->id);
        $anonymousPostViewUrl = null;
        if ($post->status?->alias === PostStatus::PUBLISHED_ALIAS && $postService->isViewRequest()) {
            if (request()->inertia() || CookiePreferences::allowsAnalytics(request())) {
                $postService->markViewedPost($post->id);
            } else {
                // Only the browser can distinguish a new document visit from a reload.
                $anonymousPostViewUrl = route('post.view', $post->id, absolute: false);
            }
        }

        return InertiaSeoMeta::render('Post/PostShow', [
            'authUser' => $authUser,
            'wordTraining' => fn () => $dictionary->batch(request()->user(), 'preview'),
            'proverb' => $proverb,
            'post' => PostShowResource::make($post)->resolve(),
            'comments' => PostShowCommentResource::collection($comments),
        ])->withViewData('anonymousPostViewUrl', $anonymousPostViewUrl);
    }
}
