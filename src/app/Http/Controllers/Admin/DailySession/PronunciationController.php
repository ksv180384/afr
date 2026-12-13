<?php

namespace App\Http\Controllers\Admin\DailySession;

use App\Helpers\Helper;
use App\Http\Requests\Admin\DailySession\EditorRequest;
use App\Services\Learning\PronunciationCatalog;
use App\Services\Learning\PronunciationRecordings;
use App\Services\Learning\LocalPronunciationWorker;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PronunciationController
{
    private function rows(EditorRequest $request, PronunciationCatalog $catalog): array
    {
        return $request->routeIs('admin.dictionary.pronunciation.*')
            ? $catalog->dictionaryRows($request->route('word'))
            : $catalog->rows();
    }

    public function index(EditorRequest $request, PronunciationCatalog $catalog): Response
    {
        return Inertia::render('DailySession/Pronunciation', [
            'authUser' => Helper::getUserData(),
            'dictionary' => $request->routeIs('admin.dictionary.pronunciation.*'),
            'rows' => fn () => PronunciationRecordings::withFiles($this->rows($request, $catalog)),
        ]);
    }

    public function generate(EditorRequest $request, PronunciationCatalog $catalog): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);
        $input = $request->validate(['key' => ['sometimes', 'required', 'regex:/\A[a-f0-9]{64}\z/'],
            'mode' => 'required|in:missing,replace', 'voice' => 'sometimes|required|in:lea,paul',
            'model' => LocalPronunciationWorker::MODEL_RULE]);
        $key = $input['key'] ?? null;
        $replace = $input['mode'] === 'replace';
        abort_if(isset($input['voice']) && $key === null, 422, 'Выберите фразу для озвучки одним голосом.');
        if ($replace && $key === null) {
            $request->validate(['confirmed' => 'required|accepted']);
        }
        $selected = isset($input['voice']) ? [$input['voice']] : PronunciationRecordings::VOICES;
        $rows = $this->rows($request, $catalog);
        if ($key !== null) {
            abort_unless(isset($rows[$key]), 404);
            $rows = [$rows[$key]];
        }
        $items = [];
        foreach ($rows as $row) {
            $voices = $replace ? $selected : array_values(array_diff(
                $selected, array_keys(PronunciationRecordings::files($row['key']))
            ));
            if ($voices) {
                $items[] = ['text' => PronunciationRecordings::text($row['text']), 'voices' => $voices];
            }
        }

        return response()->json(LocalPronunciationWorker::request('post', 'jobs', [
            'items' => $items, 'replace' => $replace, 'model' => $input['model'] ?? 'drama-3',
        ]), 202);
    }

    public function stop(EditorRequest $request): JsonResponse
    {
        return response()->json(LocalPronunciationWorker::request('post', 'jobs/stop', []));
    }

    public function removeRecordings(EditorRequest $request, PronunciationCatalog $catalog): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);
        $request->validate(['confirmed' => 'required|accepted']);

        return response()->json(LocalPronunciationWorker::request('post', 'jobs/remove-recordings', [
            'keys' => array_keys($catalog->rows()),
        ]));
    }

    public function status(EditorRequest $request, PronunciationCatalog $catalog): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);
        $keys = $request->validate(['keys' => 'sometimes|array|max:50', 'keys.*' => ['string', 'regex:/\A[a-f0-9]{64}\z/']])['keys'] ?? [];
        $queue = LocalPronunciationWorker::request('get', 'jobs', ['keys' => implode(',', $keys)]);
        $files = [];
        foreach ($keys as $key) {
            $files[$key] = PronunciationRecordings::files($key);
        }

        $catalogKeys = array_keys($this->rows($request, $catalog));
        if ($request->route('word') !== null) {
            $queue['jobs'] = array_values(array_filter($queue['jobs'], fn ($job) => in_array($job['key'], $catalogKeys, true)));
            $queue['failed'] = count(array_filter($queue['jobs'], fn ($job) => !empty($job['error'])));
            $queue['pending'] = count($queue['jobs']) - $queue['failed'];
        }
        $ready = 0;
        $voiceCount = count(PronunciationRecordings::VOICES);
        foreach ($catalogKeys as $key) {
            $recordings = $files[$key] ?? PronunciationRecordings::files($key);
            if (count($recordings) === $voiceCount) {
                $ready++;
            }
        }

        return response()->json($queue + ['files' => $files, 'coverage' => ['ready' => $ready, 'total' => count($catalogKeys)]]);
    }

}
