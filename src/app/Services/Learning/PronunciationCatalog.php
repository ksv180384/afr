<?php

namespace App\Services\Learning;

use App\Models\Learning\PracticeLexeme;
use App\Models\Learning\SessionLexeme;
use App\Models\Word\Word;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PronunciationCatalog
{
    /** One recording per complete spoken text across vocabulary and exercises. */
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
        $lessons = DB::table('learning_sessions')->whereIn('level', LessonDialogueService::LEVELS);
        foreach ($this->promptTexts($lessons) as $text) {
            $add($text, []);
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

    /** Read the same prompt.audio that the question's play button looks up. */
    private function promptTexts(Builder $lessons): \Generator
    {
        $tasks = (clone $lessons)->select('id', 'payload->tasks as tasks')->lazyById(50);
        $reviewItems = DB::table('learning_session_lexemes')
            ->whereIn('session_id', $lessons->select('id'))
            ->where('context', 'like', '%"audio"%')
            ->select('id', 'context->review_items as tasks')->lazyById(100);

        foreach ($tasks->concat($reviewItems) as $row) {
            foreach (json_decode($row->tasks ?? '[]', true, flags: JSON_THROW_ON_ERROR) ?? [] as $task) {
                $audio = $task['prompt']['audio'] ?? [];
                $text = $audio['text'] ?? null;
                if (is_string($text) && trim($text) !== '' && empty($audio['asset_id'])
                    && preg_match('/^fr(?:[-_]|$)/i', $audio['lang'] ?? 'fr')) {
                    yield $text;
                }
            }
        }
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
        $lessons = DB::table('learning_sessions')->whereNotIn('level', LessonDialogueService::LEVELS);
        foreach ($this->promptTexts($lessons) as $text) {
            $keys[PronunciationRecordings::key($text)] = true;
        }

        return $keys;
    }
}
