<?php

namespace App\Services\Books;

use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

final class BookLibrary
{
    public function __construct(private ?string $root = null)
    {
        $this->root ??= storage_path('app/books');
    }

    // Bundled originals are immutable. Published revisions and drafts live outside the web root.
    private function folders(bool $editing): array
    {
        $paths = [resource_path('books'), $this->root.'/published'];
        if ($editing) {
            $paths[] = $this->root.'/drafts';
        }

        return $paths;
    }

    public function catalog(bool $editing = false): array
    {
        $files = [];
        foreach ($this->folders($editing) as $folder) {
            foreach (glob("$folder/*/*.json") as $path) {
                $files[basename(dirname($path)).'/'.basename($path)] = $path;
            }
        }
        ksort($files, SORT_NATURAL);
        $catalog = [];
        foreach ($files as $path) {
            $data = File::json($path, JSON_THROW_ON_ERROR);
            $slug = $data['slug'];
            $catalog[$slug] ??= [
                'slug' => $slug, 'title' => $data['title'], 'author' => $data['author'],
                'fr' => $data['fr'], 'chapters' => [],
            ];
            $catalog[$slug]['chapters'][] = [
                'number' => $data['number'], 'chapter' => $data['chapter'],
                'ms' => array_sum(array_column($data['sentences'], 'ms')),
                'draft' => $editing && str_starts_with($path, $this->root.'/drafts/'),
                ...($editing ? [
                    'count' => count($data['sentences']),
                    'recorded' => count(array_filter(array_column($data['sentences'], 'take'))),
                ] : []),
            ];
        }

        return $catalog;
    }

    public function chapter(string $slug, int $number, bool $editing = false): array
    {
        foreach (array_reverse($this->folders($editing)) as $folder) {
            $path = "$folder/$slug/$number.json";
            if (is_file($path)) {
                $chapter = File::json($path, JSON_THROW_ON_ERROR);
                foreach ($chapter['sentences'] as $i => $line) {
                    if (str_contains($line['transcription'] ?? '', '[')) {
                        $chapter['sentences'][$i]['transcription'] = ChapterValidator::transcription($line['fr'], $line['transcription']);
                    }
                }

                return $chapter;
            }
        }
        abort(404);
    }

    public function save(array $data, bool $publish): void
    {
        $name = $data['slug'].'/'.$data['number'].'.json';
        $draft = $this->root.'/drafts/'.$name;
        $path = $publish ? $this->root.'/published/'.$name : $draft;
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 0644);
        if ($publish && is_file($draft)) {
            File::delete($draft);
        }
    }

    public function take(string $hash): string
    {
        $path = $this->root."/audio/$hash.mp3";

        return is_file($path) ? $path : resource_path("books/audio/$hash.mp3");
    }

    public function storeTake(string $hash, string $encoded): void
    {
        $bytes = base64_decode($encoded, true);
        if (! preg_match('/^[a-f0-9]{64}$/D', $hash) || ! $bytes || hash('sha256', $bytes) !== $hash
            || strlen($bytes) % 192 !== 0 || ! str_starts_with($bytes, "\xff\xf3")) {
            throw ValidationException::withMessages(['audio' => 'Повреждён аудиофрагмент главы.']);
        }

        if (is_file($this->take($hash)) && hash_file('sha256', $this->take($hash)) === $hash) {
            return;
        }
        $path = $this->root."/audio/$hash.mp3";
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, $bytes, 0644);
    }

    public function track(array $chapter): string
    {
        $parts = array_column($chapter['sentences'], 'take');
        $key = hash('sha256', implode('', $parts));
        $path = $this->root."/tracks/$key.mp3";
        if (! is_file($path)) {
            File::ensureDirectoryExists(dirname($path));
            // The local encoder emits complete headerless CBR streams at 8 bytes/ms.
            // Copy frame boundaries without transcoding or duplicating the full book in memory.
            $tmp = tempnam(dirname($path), 'track');
            $out = fopen($tmp, 'wb');
            try {
                foreach ($parts as $part) {
                    $source = $this->take($part);
                    abort_unless(is_file($source), 404, 'Запись главы недоступна.');
                    $in = fopen($source, 'rb');
                    try {
                        abort_unless(stream_copy_to_stream($in, $out) === fstat($in)['size'], 500);
                    } finally {
                        fclose($in);
                    }
                }
                fclose($out);
                chmod($tmp, 0644);
                rename($tmp, $path);
            } finally {
                if (is_resource($out)) {
                    fclose($out);
                }
                if (is_file($tmp)) {
                    unlink($tmp);
                }
            }
        }

        return $path;
    }
}
