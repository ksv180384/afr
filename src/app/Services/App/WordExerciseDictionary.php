<?php

namespace App\Services\App;

use App\Models\Learning\PersonalVocabulary;
use App\Models\User\User;
use App\Services\Learning\PronunciationRecordings;
use App\Services\Learning\VocabularyTestService;

class WordExerciseDictionary
{
    public function __construct(private WordService $site, private VocabularyTestService $personal) {}

    public function batch(?User $user, string $mode): array
    {
        $hasPersonal = $user && PersonalVocabulary::where('user_id', $user->id)->exists();
        $source = $hasPersonal ? ($user->word_exercise_dictionary ?? 'personal') : 'site';
        $columns = ['id', 'word', 'translation', 'transcription'];
        if ($mode === 'preview') {
            $columns[] = 'example';
        }
        $limit = $mode === 'preview' ? 7 : 10;
        $words = $source === 'site'
            ? $this->site->wordsRandom($columns, $limit)->toArray()
            : $this->personal->randomExerciseWords($user, $limit, $source === 'difficult');
        if ($mode === 'preview' || $mode === 'listening') {
            $words = array_map(fn ($word) => $word + ['recordings' => PronunciationRecordings::forText($word['word'])], $words);
        }

        return [
            'dictionary' => ['source' => $source, 'has_personal' => $hasPersonal],
            'words' => $mode === 'listening' ? $this->site->wordsListToWordsTestYourSelf($words) : $words,
        ];
    }
}
