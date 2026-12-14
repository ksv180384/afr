<?php

namespace App\Services\App;

use App\Models\Word\Word;
use App\Services\Learning\PronunciationRecordings;

class FallingTranslationsService
{
    public function questions(int $limit): array
    {
        $words = Word::query()
            ->whereNotNull('word')->where('word', '!=', '')
            ->whereNotNull('translation')->where('translation', '!=', '')
            ->inRandomOrder()
            ->limit(max(60, $limit * 3))
            ->get(['id', 'word', 'translation'])
            ->map(fn (Word $word) => [
                'id' => $word->id,
                'text' => trim($word->word),
                'translation' => trim(explode(',', $word->translation, 2)[0]),
            ])
            ->filter(fn (array $word) =>
                $word['text'] !== '' && mb_strlen($word['text']) <= 28
                && $word['translation'] !== '' && mb_strlen($word['translation']) <= 20
            )
            ->unique(fn (array $word) => mb_strtolower($word['text']))
            ->values();

        abort_if($words->count() < $limit, 422, 'В словаре недостаточно слов для выбранного режима.');

        $questions = [];
        foreach ($words->take($limit) as $index => $target) {
            $level = intdiv($index, 4) + 1;
            $count = 3 + intdiv($level - 1, 2);
            // Keep the correct answer when several words share a translation.
            $options = $words->shuffle()->prepend($target)
                ->unique(fn (array $word) => mb_strtolower($word['translation']))
                ->take($count);

            abort_if($options->count() < $count, 422, 'В словаре недостаточно уникальных переводов для игры.');

            $questions[] = [
                'word' => ['id' => $target['id'], 'text' => $target['text']],
                'recordings' => PronunciationRecordings::forText($target['text']),
                'options' => $options->map(fn (array $word) => [
                    'id' => $word['id'],
                    'text' => $word['translation'],
                ])->shuffle()->values()->all(),
                'level' => $level,
                'duration_ms' => 14000 - intdiv($level, 2) * 1200,
            ];
        }

        return $questions;
    }
}
