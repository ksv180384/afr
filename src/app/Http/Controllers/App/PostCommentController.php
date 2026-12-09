<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\PostComment\CreatePostCommentRequest;
use App\Services\App\PostComment\PostCommentService;
use Illuminate\Support\Facades\Redirect;

class PostCommentController extends Controller
{
    public function store(
        CreatePostCommentRequest $request,
        PostCommentService $commentService
    )
    {
        $commentData = $request->validated();
        $commentService->create($commentData);

        return Redirect::route('post.show', ['id' => $commentData['post_id']]);
    }
}
