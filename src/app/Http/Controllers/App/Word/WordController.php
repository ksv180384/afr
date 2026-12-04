<?php

namespace App\Http\Controllers\App\Word;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\SearchWordResource;
use App\Http\Resources\PaginateResource;
use App\Models\Learning\PersonalVocabulary;
use App\Services\App\ProverbService;
use App\Services\App\WordService;
use App\Services\Learning\VocabularyTestService;
use Illuminate\Http\JsonResponse;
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

    public function exercise(Request $request, WordService $wordService, VocabularyTestService $vocabulary, string $mode): JsonResponse
    {
        $user = $request->user();
        $hasPersonal = $user && PersonalVocabulary::where('user_id', $user->id)->exists();
        $usePersonal = $hasPersonal && $user->word_exercise_dictionary !== 'site';
        $listening = $mode === 'listening';
        $count = $listening ? 50 : 10;
        $words = $usePersonal
            ? $vocabulary->randomExerciseWords($user, $count)
            : $wordService->wordsRandom(['id', 'word', 'translation', 'transcription'], $count)->toArray();

        return response()->json([
            'dictionary' => ['source' => $usePersonal ? 'personal' : 'site', 'has_personal' => $hasPersonal],
            'words' => $listening ? $wordService->wordsListToWordsTestYourSelf($words) : $words,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updateExerciseDictionary(Request $request): Response
    {
        $data = $request->validate(['source' => ['required', 'in:site,personal']]);
        $user = $request->user();
        $user->word_exercise_dictionary = $data['source'];
        $user->save();

        return response()->noContent();
    }
}
