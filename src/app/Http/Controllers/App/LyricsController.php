<?php

namespace App\Http\Controllers\App;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\ArtistIndexResource;
use App\Http\Resources\App\ArtistShowResource;
use App\Http\Resources\App\SongComment\SongCommentResource;
use App\Http\Resources\App\SongShowResource;
use App\Services\App\ProverbService;
use App\Services\App\Song\SongService;
use App\Services\App\SongComment\SongCommentService;
use Inertia\Inertia;
use Inertia\Response;

class LyricsController extends Controller
{
    public function index(
        ProverbService $proverbService,
        SongService $songService,
    ): Response {
        $authUser = Helper::getUserData();
        $proverb = $proverbService->proverbRandomOne();
        $artists = $songService->getArtistsSongs();

        return Inertia::render('Lyrics/Lyrics', [
            'proverb' => $proverb,
            'authUser' => $authUser,
            'artists' => ArtistIndexResource::collection($artists),
        ]);
    }

    public function artist(
        int $id,
        ProverbService $proverbService,
        SongService $songService,
    ): Response {
        return Inertia::render('Lyrics/ArtistShow', [
            'proverb' => $proverbService->proverbRandomOne(),
            'authUser' => Helper::getUserData(),
            'artist' => ArtistShowResource::make($songService->getArtistWithSongs($id)),
        ]);
    }

    public function show(int $id, SongService $songService, SongCommentService $commentService): Response
    {
        $authUser = Helper::getUserData();
        $song = $songService->getById($id);
        $comments = $commentService->getSongCommentsBySongId($id);

        return Inertia::render('Lyrics/LyricShow', [
            'authUser' => $authUser,
            'song' => SongShowResource::make($song),
            'comments' => SongCommentResource::collection($comments),
        ]);
    }
}
