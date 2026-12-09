<?php

namespace App\Http\Controllers\Admin\DailySession;

use App\Http\Requests\Admin\DailySession\EditorRequest;
use App\Models\Learning\LearningSession;
use App\Models\User\User;
use App\Services\Learning\ContentTransaction;
use App\Services\Learning\LessonDialogueService;
use App\Services\Learning\LocalPronunciationWorker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class DialogueRecordingController
{
    public function generate(EditorRequest $request, LearningSession $session, LessonDialogueService $dialogues): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);
        $input = $request->validate(['text' => ['required', 'string', 'max:16000'], 'expected_revision' => ['present', 'nullable', 'uuid'],
            'model' => LocalPronunciationWorker::MODEL_RULE]);
        $text = LessonDialogueService::transcript($input['text']);
        $dialogues->saveTranscript($request->user(), $session->id, $input['expected_revision'], $text);
        try {
            $result = LocalPronunciationWorker::request('post', 'dialogues',
                $this->job($session, $request->user(), $text, $input['expected_revision']) + ['model' => $input['model'] ?? 'qwen3-tts']);
        } catch (HttpExceptionInterface $error) {
            return response()->json(['text_saved' => true, 'message' => 'Текст сохранён в занятии. '.$error->getMessage()], $error->getStatusCode());
        }

        return response()->json($result, 202);
    }

    private function job(LearningSession $lesson, User $actor, string $text, ?string $revision, ?string $batch = null): array
    {
        $callback = URL::signedRoute('local.dialogues.receive', [
            'session' => $lesson->id, 'take' => (string) Str::uuid(), 'actor' => $actor->id,
            'revision' => $revision ?? 'new', 'hash' => hash('sha256', $text),
            'epoch' => $lesson->dialogue_audio_epoch, 'batch' => $batch,
        ], absolute: false);
        return ['lesson' => $lesson->id, 'text' => $text, 'callback' => $callback];
    }

    public function bulkStatus(EditorRequest $request): JsonResponse
    {
        return response()->json(LocalPronunciationWorker::request('get', 'dialogues/bulk', []));
    }

    public function startBulk(EditorRequest $request, ContentTransaction $transaction): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);
        $input = $request->validate(['mode' => 'required|in:missing,all', 'model' => LocalPronunciationWorker::MODEL_RULE]);
        $result = $transaction->run($request->user(), function () use ($request, $input) {
            $state = LocalPronunciationWorker::request('get', 'dialogues/bulk', []);
            abort_if($state['pending'] > 0, 409, 'Массовая озвучка уже идёт.');
            $lessons = LearningSession::whereIn('level', LessonDialogueService::LEVELS)->whereNotNull('payload')
                ->where(fn ($q) => $q->whereNotNull('dialogue_draft_text')->orWhereHas('dialogue'))
                ->with('dialogue:session_id,revision,text');
            if ($input['mode'] === 'missing') {
                $lessons->whereDoesntHave('dialogue', fn ($query) => $query->available());
            }
            $batch = (string) Str::uuid();
            $items = [];
            foreach ($lessons->orderBy('id')->get(['id', 'dialogue_audio_epoch', 'dialogue_draft_text']) as $lesson) {
                $text = $lesson->dialogue_draft_text ?? $lesson->dialogue?->text;
                if (trim($text ?? '') !== '') {
                    $items[] = $this->job($lesson, $request->user(), $text, $lesson->dialogue?->revision, $batch);
                }
            }
            $result = LocalPronunciationWorker::request('post', 'dialogues/bulk', ['items' => $items, 'model' => $input['model'] ?? 'qwen3-tts']);
            LearningSession::whereIntegerInRaw('id', $result['added'])->update(['dialogue_batch_id' => $batch]);
            return ['queued' => count($result['added']), 'errors' => $result['errors']];
        });
        return response()->json($result, 202);
    }

    public function stopBulk(EditorRequest $request, ContentTransaction $transaction): JsonResponse
    {
        return response()->json($transaction->run($request->user(), function () {
            $result = LocalPronunciationWorker::request('post', 'dialogues/stop', ['stop' => true]);
            LearningSession::whereIn('level', LessonDialogueService::LEVELS)->whereNotNull('dialogue_batch_id')
                ->update(['dialogue_batch_id' => null]);
            return $result;
        }));
    }

    public function status(EditorRequest $request, LearningSession $session): JsonResponse
    {
        $queue = LocalPronunciationWorker::request('get', 'dialogues', ['lesson' => $session->id]);
        return response()->json($queue + ['draft_text' => $session->dialogue_draft_text,
            'dialogue' => $session->dialogue()->with('media')->first()?->forEditor()]);
    }

    public function receive(Request $request, LearningSession $session, string $take, LessonDialogueService $dialogues): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);
        if (is_string($request->input('word_starts_ms'))) {
            $request->merge(['word_starts_ms' => json_decode($request->input('word_starts_ms'), true)]);
        }
        $input = $request->validate(['text' => ['required', 'string', 'max:16000'], 'file' => ['required', 'file', 'max:10240'],
            'word_starts_ms' => ['sometimes', 'array', 'list', 'max:1000'], 'word_starts_ms.*' => ['integer', 'min:0']]);
        abort_unless(hash_equals($request->query('hash'), hash('sha256', $input['text'])), 403);
        $actor = User::findOrFail($request->query('actor'));
        $revision = $request->query('revision');
        $dialogues->receive($actor, $session->id, $revision === 'new' ? null : $revision, $take, $input['text'], $request->file('file'),
            $input['word_starts_ms'] ?? [], epoch: $request->query('epoch'), batch: $request->query('batch'));

        return response()->json(['saved' => true]);
    }
}
