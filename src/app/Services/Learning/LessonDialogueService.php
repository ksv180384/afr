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

    public function receive(User $actor, int $id, ?string $expected, string $take, string $text, UploadedFile $file): void
    {
        $this->transaction->run($actor, function () use ($actor, $id, $expected, $take, $text, $file) {
            $lesson = LearningSession::query()->lockForUpdate()->findOrFail($id);
            // A retry after a lost response must also respect a later edit or removal.
            if (LearningMedia::whereKey($take)->exists()) {
                return;
            }
            abort_if($lesson->dialogue?->revision !== $expected, 409, 'Диалог уже изменён. Обновите страницу.');
            $media = $this->library->upload($actor, $file, $lesson->external_id, $take);
            $this->library->approve($actor, $media->id);
            $lesson->dialogue()->updateOrCreate([], ['media_id' => $media->id, 'text' => $text,
                'word_starts_ms' => [], 'revision' => $take]);
        });
    }

    public function save(User $actor, int $id, array $input): ?array
    {
        return $this->transaction->run($actor, function () use ($actor, $id, $input) {
            $lesson = LearningSession::query()->lockForUpdate()->findOrFail($id);
            $dialogue = $lesson->dialogue;
            abort_if($dialogue?->revision !== $input['expected_revision'], 409, 'Диалог уже изменён. Обновите страницу.');
            if ($input['remove'] ?? false) {
                $dialogue?->delete();
                return null;
            }

            $text = self::transcript($input['text']);
            $starts = array_map('intval', $input['word_starts_ms'] ?? []);
            $media = $this->library->approve($actor, $input['media_id']);
            if ($starts && count($starts) !== self::wordCount($text) && count($starts) !== self::wordCount($text, includeSpeakers: true)) {
                throw ValidationException::withMessages(['word_starts_ms' => 'Отметьте начало каждого слова или очистите разметку.']);
            }
            $previous = -1;
            foreach ($starts as $start) {
                if ($start <= $previous || $start >= $media->duration_ms) {
                    throw ValidationException::withMessages(['word_starts_ms' => 'Метки должны идти по порядку и находиться внутри записи.']);
                }
                $previous = $start;
            }
            $dialogue = $lesson->dialogue()->updateOrCreate([], ['media_id' => $media->id, 'text' => $text,
                'word_starts_ms' => $starts, 'revision' => (string) Str::uuid()]);

            return $dialogue->setRelation('media', $media)->forEditor();
        });
    }
}
