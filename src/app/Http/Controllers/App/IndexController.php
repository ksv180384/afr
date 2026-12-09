<?php

namespace App\Http\Controllers\App;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Post\PostListRequest;
use App\Http\Resources\App\Post\PostResource;
use App\Models\Post\PostTag;
use App\Services\App\Post\PostService;
use App\Services\App\ProverbService;
use App\Services\App\WordService;
use App\Support\InertiaSeoMeta;

class IndexController extends Controller
{
    public function index(
        PostListRequest $request,
        PostService $postService,
        WordService $wordService,
        ProverbService $proverbService,
    )
    {
        $posts = $postService->getPostPaginate(PostService::POSTS_PAGINATE, $request->tagIds());

        $words = $wordService->wordsRandom();
        $proverb = $proverbService->proverbRandomOne();
        $authUser = Helper::getUserData();

        return InertiaSeoMeta::render('Index/Index', [
            'words' => $words,
            'proverb' => $proverb,
            'authUser' => $authUser,
            'posts' => PostResource::collection($posts->items()),
            'availableTags' => PostTag::catalog(),
            'selectedTags' => $request->tagIds(),
            'paginate' => [
                'current_page' => $posts->currentPage(),
                'has_more' => $posts->hasMorePages(),
            ],
        ]);
    }
}

