<?php

namespace App\Services\Learning;

use App\Models\Learning\PracticeLexeme;
use App\Models\Learning\SessionLexeme;
use App\Models\Word\Word;

final class PronunciationCatalog
{
    /** Key by spoken text, including lesson-specific variants and examples. */
    public function rows(): array
    {
        $rows = [];
        $add = static function (?string $text, array $translations) use (&$rows): void {
            if ($text === null || trim($text) === '') {
                return;
            }
            $key = PronunciationRecordings::key($text);
            $rows[$key] ??= ['key' => $key, 'text' => $text, 'ru' => []];
            $rows[$key]['ru'] = array_values(array_unique([...$rows[$key]['ru'], ...$translations]));
        };
        $cards = PracticeLexeme::pluck('content', 'lexeme_key');
        $entries = SessionLexeme::join('learning_sessions', 'learning_sessions.id', '=', 'learning_session_lexemes.session_id')
            ->whereIn('level', LessonDialogueService::LEVELS)
            ->select('lexeme_key', 'context->fr as fr', 'context->ru as ru',
            'context->example->fr as example_fr', 'context->example->ru as example_ru')
            ->toBase()->cursor();
        foreach ($entries as $entry) {
            $card = $cards[$entry->lexeme_key];
            $add($card['fr'], $card['ru']);
            if ($entry->fr !== null || $entry->ru !== null) {
                $add($entry->fr ?? $card['fr'], $entry->ru === null ? $card['ru'] : json_decode($entry->ru, true, flags: JSON_THROW_ON_ERROR));
            }
            $add($entry->example_fr, $entry->example_ru === null ? [] : [$entry->example_ru]);
        }

        return array_diff_key($rows, $this->protectedKeys());
    }

    public function dictionaryRows(?int $wordId = null, bool $includeReadOnly = false): array
    {
        $words = Word::query()->when($wordId !== null, fn ($query) => $query->whereKey($wordId))
            ->orderBy('word')->get(['word', 'translation']);
        $protected = $this->protectedKeys();
        $rows = [];
        foreach ($words as $word) {
            $text = PronunciationRecordings::text($word->word);
            if ($text === '') {
                continue;
            }
            $key = PronunciationRecordings::key($text);
            $readOnly = isset($protected[$key]);
            if ($readOnly && !$includeReadOnly) {
                continue;
            }
            $rows[$key] ??= ['key' => $key, 'text' => $text, 'ru' => [], 'read_only' => $readOnly];
            if ($word->translation && !in_array($word->translation, $rows[$key]['ru'], true)) {
                $rows[$key]['ru'][] = $word->translation;
            }
        }

        return $rows;
    }

    /** A recording is shared wherever the same French text occurs. */
    private function protectedKeys(): array
    {
        $keys = [];
        $entries = SessionLexeme::join('learning_sessions', 'learning_sessions.id', '=', 'learning_session_lexemes.session_id')
            ->join('learning_lexemes', 'learning_lexemes.lexeme_key', '=', 'learning_session_lexemes.lexeme_key')
            ->whereNotIn('level', LessonDialogueService::LEVELS)
            ->select('content->fr as base_fr', 'context->fr as fr', 'context->example->fr as example_fr')
            ->toBase()->cursor();
        foreach ($entries as $entry) {
            foreach ([$entry->fr ?? $entry->base_fr, $entry->example_fr] as $text) {
                if ($text !== null) {
                    $keys[PronunciationRecordings::key($text)] = true;
                }
            }
        }

        return $keys;
    }
}
