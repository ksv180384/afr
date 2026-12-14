<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\App\FallingTranslationsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FallingTranslationsController extends Controller
{
    public function __invoke(Request $request, FallingTranslationsService $game): JsonResponse
    {
        $data = $request->validate(['word_limit' => ['sometimes', 'integer', 'in:10,40']]);

        return response()->json([
            'questions' => $game->questions((int) ($data['word_limit'] ?? 10)),
        ])->header('Cache-Control', 'no-store');
    }
}
