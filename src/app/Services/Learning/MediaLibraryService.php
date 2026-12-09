<?php

namespace App\Services\Learning;

use App\Models\Learning\LearningMedia;
use App\Models\Learning\LearningSessionDialogue;
use App\Models\User\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MediaLibraryService
{
    public function forContent(array $content): \Illuminate\Support\Collection
    {
        $ids = app(AccountRunView::class)->assets($content);

        return LearningMedia::query()->whereIn('id', $ids)->get();
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['file' => 'Нужен целый PCM WAV: 16 бит, 1–2 канала, 8–96 кГц, до 10 МБ и 5 минут.']);
    }

    public function inspect(string $bytes): int
    {
        $size = strlen($bytes);
        // The dialogue encoder emits untagged MPEG-2 Layer III, mono, 24 kHz, 64 kb/s.
        // Each frame contains 576 samples and 192 bytes (plus one optional padding byte).
        if (str_starts_with($bytes, "\xff\xf3")) {
            $offset = $frames = 0;
            while ($offset + 4 <= $size) {
                if (substr($bytes, $offset, 2) !== "\xff\xf3" || (ord($bytes[$offset + 2]) & 0xfc) !== 0x84
                    || (ord($bytes[$offset + 3]) & 0xc0) !== 0xc0) {
                    break;
                }
                $offset += 192 + ((ord($bytes[$offset + 2]) >> 1) & 1);
                $frames++;
            }
            // LAME adds encoder delay and up to two trailing frames.
            if ($frames < 2 || $offset !== $size || $frames * 24 > 300072) {
                throw ValidationException::withMessages(['file' => 'Повреждённая или слишком длинная MP3-запись.']);
            }
            return min(300000, $frames * 24);
        }
        if ($size < 44 || $size > 10 * 1024 * 1024 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WAVE' || unpack('V', substr($bytes, 4, 4))[1] !== $size - 8) {
            $this->invalid();
        }
        $format = null;
        $dataSize = null;
        $offset = 12;
        while ($offset < $size) {
            if ($offset + 8 > $size) {
                $this->invalid();
            }
            $name = substr($bytes, $offset, 4);
            $length = unpack('V', substr($bytes, $offset + 4, 4))[1];
            $offset += 8;
            if ($length > $size - $offset) {
                $this->invalid();
            }
            if ($name === 'fmt ') {
                if ($format !== null || $length < 16) {
                    $this->invalid();
                }
                $format = unpack('vcodec/vchannels/Vrate/Vbytes/vblock/vbits', substr($bytes, $offset, 16));
            }
            if ($name === 'data') {
                if ($dataSize !== null) {
                    $this->invalid();
                }
                $dataSize = $length;
            }
            $offset += $length + ($length % 2);
        }
        if ($offset !== $size || ! $format || ! $dataSize || $format['codec'] !== 1 || ! in_array($format['channels'], [1, 2], true)
            || $format['bits'] !== 16 || $format['rate'] < 8000 || $format['rate'] > 96000
            || $format['block'] !== $format['channels'] * 2 || $format['bytes'] !== $format['rate'] * $format['block']
            || $dataSize % $format['block'] !== 0) {
            $this->invalid();
        }
        $duration = (int) ceil($dataSize * 1000 / $format['bytes']);
        if ($duration < 1 || $duration > 300000) {
            $this->invalid();
        }

        return $duration;
    }

    public function upload(User $actor, UploadedFile $file, ?string $lessonCode = null, ?string $mediaId = null): LearningMedia
    {
        app(ContentAccess::class)->check($actor);
        $bytes = file_get_contents($file->getRealPath());
        $mp3 = $lessonCode !== null && $file->getMimeType() === 'audio/mpeg' && str_starts_with($bytes, "\xff\xf3");
        if (! $mp3 && ! in_array($file->getMimeType(), ['audio/wav', 'audio/x-wav', 'audio/vnd.wave'], true)) {
            $this->invalid();
        }
        $duration = $this->inspect($bytes);
        $id = $mediaId ?? (string) Str::uuid();
        abort_if($lessonCode !== null && ! preg_match('/\A[A-Za-z0-9_-]+\z/', $lessonCode), 422, 'Некорректный код занятия.');
        $path = 'media/'.$id.($lessonCode === null ? '' : '/'.$lessonCode).($mp3 ? '.mp3' : '.wav');
        if (! Storage::disk('learning_private')->put($path, $bytes)) {
            throw new ContentOperationException(\App\Enums\Learning\PracticeErrorCode::Unavailable, 'Не удалось сохранить аудиофайл. Повторите загрузку.');
        }
        try {
            return DB::transaction(function () use ($actor, $bytes, $duration, $path, $id, $mp3) {
                $media = new LearningMedia(['disk' => 'learning_private', 'path' => $path, 'mime_type' => $mp3 ? 'audio/mpeg' : 'audio/wav',
                    'size' => strlen($bytes), 'duration_ms' => $duration, 'checksum' => hash('sha256', $bytes), 'created_by' => $actor->id, 'review_status' => 'pending']);

                $media->id = $id;
                $media->save();
                return $media;
            });
        } catch (\Throwable $error) {
            Storage::disk('learning_private')->delete($path);
            throw $error;
        }
    }

    public function releaseDialogueAudio(array $media): void
    {
        $paths = [];
        foreach ($media as $asset) {
            if ($asset->disk === 'learning_private' && str_starts_with($asset->path, 'media/'.$asset->id.'/')) {
                $paths[$asset->id] = $asset->path;
            }
        }
        if (! $paths) {
            return;
        }
        foreach (LearningSessionDialogue::whereIn('media_id', array_keys($paths))->pluck('media_id') as $shared) {
            unset($paths[$shared]);
        }
        // Audio can also be referenced in lesson tasks, vocabulary and saved learner runs.
        foreach ([['learning_sessions', 'payload', 'id'], ['learning_runs', 'snapshot', 'id'],
            ['learning_lexemes', 'content', 'lexeme_key'], ['learning_session_lexemes', 'context', 'id']] as [$table, $column, $key]) {
            if (! $paths) {
                return;
            }
            $pattern = count($paths) === 1 ? '%'.array_key_first($paths).'%' : '%asset_id%';
            foreach (DB::table($table)->select($key, $column)->where($column, 'like', $pattern)->lazyById(25, $key) as $row) {
                preg_match_all('/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}/i', $row->$column, $ids);
                foreach ($ids[0] as $id) {
                    unset($paths[strtolower($id)]);
                }
            }
        }
        // Keep the UUID as a receipt so a retried generation callback remains idempotent.
        LearningMedia::whereIn('id', array_keys($paths))->update(['archived_at' => now()]);
        if ($paths) {
            DB::afterCommit(fn () => Storage::disk('learning_private')->delete(array_values($paths)));
        }
    }

    public function file(LearningMedia $media): string
    {
        abort_unless(str_starts_with($media->mime_type, 'audio/') && $media->disk === 'learning_private' && preg_match('~^[a-zA-Z0-9/_-]+\.(wav|mp3|ogg|m4a)$~D', $media->path), 404);
        $disk = Storage::disk('learning_private');
        abort_unless($disk->exists($media->path) && hash_equals($media->checksum, hash_file('sha256', $disk->path($media->path))), 404);

        return $disk->path($media->path);
    }

    public function approve(User $actor, string $id): LearningMedia
    {
        app(ContentAccess::class)->check($actor);

        return DB::transaction(function () use ($actor, $id) {
            $media = LearningMedia::query()->lockForUpdate()->findOrFail($id);
            abort_if($media->archived_at !== null, 409, 'Архивный файл нельзя одобрить.');
            $this->file($media);
            $media->update(['review_status' => 'approved', 'reviewed_by' => $actor->id, 'reviewed_at' => now('UTC')]);

            return $media;
        });
    }
}
