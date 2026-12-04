<?php

namespace App\Http\Controllers\Admin\DailySession;

use App\Http\Requests\Admin\DailySession\EditorRequest;
use App\Models\Learning\LearningSession;
use App\Models\User\User;
use App\Services\Learning\LessonDialogueService;
use App\Services\Learning\LocalPronunciationWorker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

final class DialogueRecordingController
{
    public function generate(EditorRequest $request, LearningSession $session): JsonResponse
    {
        $input = $request->validate(['text' => ['required', 'string', 'max:16000'], 'expected_revision' => ['present', 'nullable', 'uuid']]);
        $text = LessonDialogueService::transcript($input['text']);
        abort_if($session->dialogue?->revision !== $input['expected_revision'], 409, 'Диалог уже изменён. Обновите страницу.');
        $callback = URL::signedRoute('local.dialogues.receive', [
            'session' => $session->id, 'take' => (string) Str::uuid(), 'actor' => $request->user()->id,
            'revision' => $input['expected_revision'] ?? 'new', 'hash' => hash('sha256', $text),
        ], absolute: false);
        $result = LocalPronunciationWorker::request('post', 'dialogues', ['lesson' => $session->id, 'text' => $text, 'callback' => $callback]);

        return response()->json($result, 202);
    }

    public function status(EditorRequest $request, LearningSession $session): JsonResponse
    {
        $queue = LocalPronunciationWorker::request('get', 'dialogues', ['lesson' => $session->id]);
        return response()->json($queue + ['dialogue' => $session->dialogue()->with('media')->first()?->forEditor()]);
    }

    public function receive(Request $request, LearningSession $session, string $take, LessonDialogueService $dialogues): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);
        $input = $request->validate(['text' => ['required', 'string', 'max:16000'], 'file' => ['required', 'file', 'max:10240']]);
        abort_unless(hash_equals($request->query('hash'), hash('sha256', $input['text'])), 403);
        $actor = User::findOrFail($request->query('actor'));
        $revision = $request->query('revision');
        $dialogues->receive($actor, $session->id, $revision === 'new' ? null : $revision, $take, $input['text'], $request->file('file'));

        return response()->json(['saved' => true]);
    }
}
