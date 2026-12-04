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
    public function index(EditorRequest $request, PronunciationCatalog $catalog): Response
    {
        abort_unless(app()->environment('local'), 404);

        return Inertia::render('DailySession/Pronunciation', [
            'authUser' => Helper::getUserData(),
            'rows' => fn () => array_values(array_map(fn ($row) => $row + ['files' => PronunciationRecordings::files($row['key'])], $catalog->rows())),
        ]);
    }

    public function generate(EditorRequest $request, PronunciationCatalog $catalog): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);
        $input = $request->validate(['key' => ['sometimes', 'required', 'regex:/\A[a-f0-9]{64}\z/'],
            'mode' => 'required|in:missing,replace', 'voice' => 'sometimes|required|in:lea,paul']);
        $key = $input['key'] ?? null;
        $replace = $input['mode'] === 'replace';
        abort_if(($replace || isset($input['voice'])) && $key === null, 422);
        $selected = isset($input['voice']) ? [$input['voice']] : PronunciationRecordings::VOICES;
        $rows = $catalog->rows();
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

        return response()->json(LocalPronunciationWorker::request('post', 'jobs', ['items' => $items, 'replace' => $replace]), 202);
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

        $catalogKeys = array_keys($catalog->rows());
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
