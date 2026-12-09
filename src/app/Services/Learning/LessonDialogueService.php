<?php

namespace App\Services\Learning;

use App\Models\Learning\LearningSession;
use App\Models\Learning\LearningMedia;
use App\Models\User\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LessonDialogueService
{
    public const LEVELS = ['PRE_A1', 'A1', 'A2', 'B1', 'B2'];

    public function __construct(private ContentTransaction $transaction, private MediaLibraryService $library) {}

    public static function transcript(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        $words = self::wordCount($text);
        if ($words < 1 || $words > 1000) {
            throw ValidationException::withMessages(['text' => 'В диалоге должно быть от 1 до 1000 слов.']);
        }
        return $text;
    }

    private static function wordCount(string $text, bool $includeSpeakers = false): int
    {
        if (! $includeSpeakers) {
            $text = preg_replace('/^[^\S\r\n]*(?:[—–-][^\S\r\n]*)?(?:Léa|Lea|Paul)[^\S\r\n]*:/imu', '', $text);
        }
        return preg_match_all("/[\\p{L}\\p{N}][\\p{L}\\p{M}\\p{N}]*(?:[’'‑-][\\p{L}\\p{N}][\\p{L}\\p{M}\\p{N}]*)*/u", $text);
    }

    private function checkedStarts(string $text, array $marks, int $duration): array
    {
        $starts = array_map('intval', $marks);
        if ($starts && count($starts) !== self::wordCount($text) && count($starts) !== self::wordCount($text, includeSpeakers: true)) {
            throw ValidationException::withMessages(['word_starts_ms' => 'Отметьте начало каждого слова или очистите разметку.']);
        }
        $previous = -1;
        foreach ($starts as $start) {
            if ($start <= $previous || $start >= $duration) {
                throw ValidationException::withMessages(['word_starts_ms' => 'Метки должны идти по порядку и находиться внутри записи.']);
            }
            $previous = $start;
        }
        return $starts;
    }

    public function saveTranscript(User $actor, int $id, ?string $expected, string $text): void
    {
        $this->transaction->run($actor, function () use ($id, $expected, $text) {
            $lesson = LearningSession::whereIn('level', self::LEVELS)->lockForUpdate()->findOrFail($id);
            abort_if($lesson->dialogue?->revision !== $expected, 409, 'Диалог уже изменён. Обновите страницу.');
            $lesson->dialogue_draft_text = $text;
            $lesson->save();
        });
    }

    public function receive(User $actor, int $id, ?string $expected, string $take, string $text, UploadedFile $file, array $marks = [], bool $replaceDraft = false, ?string $epoch = null, ?string $batch = null): void
    {
        $this->transaction->run($actor, function () use ($actor, $id, $expected, $take, $text, $file, $marks, $replaceDraft, $epoch, $batch) {
            $lesson = LearningSession::whereIn('level', self::LEVELS)->lockForUpdate()->findOrFail($id);
            // A retry after a lost response must also respect a later edit or removal.
            if (LearningMedia::whereKey($take)->exists()) {
                return;
            }
            if (! $replaceDraft) {
                abort_if($lesson->dialogue_audio_epoch !== $epoch || ($batch !== null && $lesson->dialogue_batch_id !== $batch)
                    || ($lesson->dialogue_draft_text !== null && $lesson->dialogue_draft_text !== $text), 409, 'Задание на озвучку устарело.');
            }
            abort_if($lesson->dialogue?->revision !== $expected, 409, 'Диалог уже изменён. Обновите страницу.');
            $starts = $marks ? $this->checkedStarts($text, $marks, $this->library->inspect($file->get())) : [];
            $media = $this->library->upload($actor, $file, $lesson->external_id, $take);
            $this->library->approve($actor, $media->id);
            $previous = $lesson->dialogue?->media;
            $lesson->dialogue()->updateOrCreate([], ['media_id' => $media->id, 'text' => $text,
                'word_starts_ms' => $starts, 'revision' => $take]);
            $lesson->dialogue_batch_id = null;
            if ($replaceDraft || $lesson->dialogue_draft_text === $text) {
                $lesson->dialogue_draft_text = null;
            }
            $lesson->save();
            if ($previous) {
                $this->library->releaseDialogueAudio([$previous]);
            }
        });
    }

    public function removeAudio(User $actor, ?int $id = null, ?string $expected = null): array
    {
        return $this->transaction->run($actor, function () use ($id, $expected) {
            $lessons = LearningSession::whereIn('level', self::LEVELS);
            if ($id !== null) {
                $lessons->whereKey($id)->firstOrFail(['id']);
            } else {
                $lessons->whereNotNull('payload');
                if (app()->environment('local') && (clone $lessons)->whereNotNull('dialogue_batch_id')->exists()) {
                    LocalPronunciationWorker::request('post', 'dialogues/stop', ['stop' => true]);
                }
            }
            $removed = 0;
            $text = null;
            $epoch = (string) Str::uuid();
            $media = [];
            foreach ($lessons->whereHas('dialogue')->with('dialogue.media')->select('id', 'external_id', 'dialogue_draft_text')->lazyById(100) as $lesson) {
                $dialogue = $lesson->dialogue;
                abort_if($id !== null && $dialogue?->revision !== $expected, 409, 'Диалог уже изменён. Обновите страницу.');
                $text = $lesson->dialogue_draft_text ?? $dialogue->text;
                LearningSession::whereKey($lesson->id)->update(['dialogue_draft_text' => $text,
                    'dialogue_batch_id' => null, 'dialogue_audio_epoch' => $epoch]);
                $dialogue->delete();
                $media[$dialogue->media_id] = $dialogue->media;
                $removed++;
            }
            abort_if($id !== null && $removed === 0, 409, 'Запись уже удалена.');
            if ($id === null) {
                LearningSession::whereIn('level', self::LEVELS)->whereNotNull('payload')
                    ->update(['dialogue_batch_id' => null, 'dialogue_audio_epoch' => $epoch]);
            }
            $this->library->releaseDialogueAudio($media);
            return ['removed' => $removed, 'draft_text' => $id !== null ? $text : null];
        });
    }

    public function save(User $actor, int $id, array $input): ?array
    {
        return $this->transaction->run($actor, function () use ($actor, $id, $input) {
            $lesson = LearningSession::query()->lockForUpdate()->findOrFail($id);
            $dialogue = $lesson->dialogue;
            abort_if($dialogue?->revision !== $input['expected_revision'], 409, 'Диалог уже изменён. Обновите страницу.');
            $lesson->dialogue_draft_text = null;
            $lesson->dialogue_batch_id = null;
            $lesson->dialogue_audio_epoch = (string) Str::uuid();
            $lesson->save();
            $previous = $dialogue?->media;
            if ($input['remove'] ?? false) {
                $dialogue?->delete();
                if ($previous) {
                    $this->library->releaseDialogueAudio([$previous]);
                }
                return null;
            }

            $text = self::transcript($input['text']);
            $media = $this->library->approve($actor, $input['media_id']);
            $starts = $this->checkedStarts($text, $input['word_starts_ms'] ?? [], $media->duration_ms);
            $dialogue = $lesson->dialogue()->updateOrCreate([], ['media_id' => $media->id, 'text' => $text,
                'word_starts_ms' => $starts, 'revision' => (string) Str::uuid()]);
            if ($previous && $previous->id !== $media->id) {
                $this->library->releaseDialogueAudio([$previous]);
            }

            return $dialogue->setRelation('media', $media)->forEditor();
        });
    }
}
