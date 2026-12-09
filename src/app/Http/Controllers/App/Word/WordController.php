<?php

namespace App\Http\Controllers\App\Word;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\SearchWordResource;
use App\Http\Resources\PaginateResource;
use App\Services\App\ProverbService;
use App\Services\App\WordExerciseDictionary;
use App\Services\App\WordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Inertia\Inertia;

class WordController extends Controller
{
    public function search(Request $request, WordService $wordService, ProverbService $proverbService)
    {
        $searchText = $request->text;
        $lang = Helper::isLatin($searchText) ? 'fr' : 'ru';
        $authUser = Helper::getUserData();
        $wordsSearch = Str::length($searchText) > 2 ? $wordService->getWordsPaginate(null, $lang) : null;
        $words = $wordService->wordsRandom();
        $proverb = $proverbService->proverbRandomOne();

        return Inertia::render('Word/SearchWord', [
            'authUser' => $authUser,
            'words' => $words,
            'proverb' => $proverb,
            'searchText' => $searchText,
            'wordSearch' => $wordsSearch ? SearchWordResource::collection($wordsSearch->items()) : null,
            'pagination' => $wordsSearch ? PaginateResource::make($wordsSearch) : null,
        ]);
    }

    public function exercise(Request $request, WordExerciseDictionary $dictionary, string $mode): JsonResponse
    {
        return response()->json($dictionary->batch($request->user(), $mode))->header('Cache-Control', 'private, no-store');
    }

    public function updateExerciseDictionary(Request $request): Response|RedirectResponse
    {
        $data = $request->validate(['source' => ['required', 'in:site,personal,difficult']]);
        $user = $request->user();
        $user->word_exercise_dictionary = $data['source'];
        $user->save();

        return $request->header('X-Inertia') ? back(303) : response()->noContent();
    }
}
