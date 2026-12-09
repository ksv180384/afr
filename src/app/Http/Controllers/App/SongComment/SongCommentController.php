<?php

namespace App\Http\Controllers\App\SongComment;

use App\Http\Controllers\Controller;
use App\Http\Requests\SongComment\CreateSongCommentRequest;
use App\Services\App\SongComment\SongCommentService;
use Illuminate\Http\RedirectResponse;

class SongCommentController extends Controller
{
    public function store(CreateSongCommentRequest $request, SongCommentService $songCommentService): RedirectResponse
    {
        $songCommentService->create($request->validated());

        return back()->with('status', 'Комментарий успешно отправлен.');
    }
}
