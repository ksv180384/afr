<?php

namespace App\Http\Controllers\Admin;

use App\Services\Books\BookLibrary;
use App\Services\Books\ChapterValidator;
use App\Services\Learning\LocalPronunciationWorker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class BookEditorController
{
    public function __construct(private BookLibrary $library, private ChapterValidator $validator) {}

    public function index(): Response
    {
        return Inertia::render('BookEditor/Index', ['catalog' => array_values($this->library->catalog(true))]);
    }

    private function read(Request $request): array
    {
        $key = $request->validate(ChapterValidator::KEY);

        return $this->library->chapter($key['slug'], $key['number'], true);
    }

    public function chapter(Request $request): JsonResponse
    {
        return response()->json($this->read($request));
    }

    public function save(Request $request): JsonResponse
    {
        $request->validate(['publish' => 'required|boolean', 'data' => 'required|array']);
        $publish = $request->boolean('publish');
        $chapter = $this->validator->validate($request->input('data'), $publish);
        $this->library->save($chapter, $publish);

        return response()->json([
            'catalog' => array_values($this->library->catalog(true)),
            'transcriptions' => array_map(fn ($line) => $line['transcription'] ?? '', $chapter['sentences']),
        ]);
    }

    public function audio(string $take): BinaryFileResponse
    {
        $path = $this->library->take($take);
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'audio/mpeg']);
    }

    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fr' => 'required|string|max:1200', 'voice' => ChapterValidator::VOICE,
            'narration' => 'nullable|string|max:1200',
            'prompt' => 'sometimes|uuid',
        ]);
        $answer = LocalPronunciationWorker::request('post', 'books', $data);
        if (isset($answer['audio'])) {
            $this->library->storeTake($answer['take'], $answer['audio']);
            unset($answer['audio']);
        }

        return response()->json($answer);
    }

    public function export(Request $request): JsonResponse
    {
        $data = $this->read($request);
        $audio = [];
        foreach (array_unique(array_column($data['sentences'], 'take')) as $take) {
            if ($take) {
                $path = $this->library->take($take);
                abort_unless(is_file($path), 404, 'Не хватает записей для экспорта главы.');
                $audio[$take] = base64_encode(file_get_contents($path));
            }
        }

        return response()->json(compact('data', 'audio'), 200, [
            'Content-Disposition' => 'attachment; filename="'.$data['slug'].'-'.$data['number'].'.json"',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate(['file' => 'required|file|max:49152']);
        $package = json_decode($request->file('file')->get(), true);
        if (! is_array($package['data']['sentences'] ?? null) || ! is_array($package['audio'] ?? null)) {
            throw ValidationException::withMessages(['file' => 'Выберите файл главы из раздела «Книги».']);
        }
        foreach ($package['audio'] as $hash => $encoded) {
            if (! is_string($encoded) || ! is_string($hash)) {
                throw ValidationException::withMessages(['file' => 'Некорректная запись.']);
            }
            $this->library->storeTake($hash, $encoded);
        }

        // Import opens the editor. Only an explicit save can replace an existing chapter.
        return response()->json($this->validator->validate($package['data'], false));
    }
}
