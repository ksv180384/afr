<?php

namespace App\Http\Controllers\App;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\DictionaryWordsFrResource;
use App\Http\Resources\App\DictionaryWordsRuResource;
use App\Http\Resources\PaginateResource;
use App\Services\App\WordService;
use App\Services\App\WordsPartOfSpeechService;
use App\Services\Learning\PronunciationRecordings;
use App\Support\InertiaSeoMeta;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DictionaryController extends Controller
{
    public function index(
        Request $request,
        WordService $wordService,
        WordsPartOfSpeechService $wordsPartOfSpeechService,
    )
    {
        $authUser = Helper::getUserData();

        $partsOfSpeech = $request->integer('parts_of_speech') ?: null;
        $text = $request->query('text');
        $text = is_string($text) ? trim($text) : '';
        $selectedLang = $request->query('lang');
        $selectedLang = in_array($selectedLang, ['fr', 'ru'], true) ? $selectedLang : null;
        $lang = $selectedLang ?? ($text === '' || Helper::isLatin($text) ? 'fr' : 'ru');

        $dictionaryWordsList = $wordService->getWordsPaginate($partsOfSpeech, $lang, 24);
        $partOfSpeechList = $wordsPartOfSpeechService->getAll();
        $pagination = PaginateResource::make($dictionaryWordsList);

        $dictionaryWords = $lang === 'ru'
            ? DictionaryWordsRuResource::collection($dictionaryWordsList->items())
            : DictionaryWordsFrResource::collection($dictionaryWordsList->items());


        return InertiaSeoMeta::render('Dictionary/Dictionary', [
            'authUser' => $authUser,
            'dictionaryWords' => $dictionaryWords,
            'partOfSpeechList' => $partOfSpeechList,
            'lang' => $lang,
            'pagination' => $pagination,
            'query' => (object) array_filter([
                'text' => $text,
                'lang' => $selectedLang,
                'parts_of_speech' => $partsOfSpeech,
                'page' => $request->integer('page') ?: null,
            ], static fn ($value) => $value !== null && $value !== ''),
        ]);
    }

    public function show(int $id, WordService $wordService)
    {
        $word = $wordService->getById($id);
        $authUser = Helper::getUserData();

        return Inertia::render('Dictionary/DictionaryShow', [
            'authUser' => $authUser,
            'word' => $word->toArray() + ['recordings' => PronunciationRecordings::forText($word->word)],
        ]);
    }
}
