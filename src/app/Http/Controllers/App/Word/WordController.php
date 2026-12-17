<?php

namespace App\Http\Controllers\App\Word;

use App\Http\Controllers\Controller;
use App\Services\App\WordExerciseDictionary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WordController extends Controller
{
    public function redirectToDictionary(Request $request): RedirectResponse
    {
        $text = $request->query('text');
        $text = is_string($text) ? trim($text) : '';

        return redirect()->route('dictionary', $text === '' ? [] : ['text' => $text], 301);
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
