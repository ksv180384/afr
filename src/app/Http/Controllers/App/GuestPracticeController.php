<?php

namespace App\Http\Controllers\App;

use App\Enums\Learning\LearningLevel;
use App\Enums\Learning\PracticeErrorCode;
use App\Http\Controllers\Controller;
use App\Models\Learning\LearningMedia;
use App\Models\Learning\LearningSession;
use App\Models\Learning\LearningSessionDialogue;
use App\Services\Learning\AccountRunView;
use App\Services\Learning\AnswerCheckingException;
use App\Services\Learning\AvailableLevels;
use App\Services\Learning\CheckingPolicy;
use App\Services\Learning\LearningAccessService;
use App\Services\Learning\MediaLibraryService;
use App\Services\Learning\TrainingSelection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GuestPracticeController extends Controller
{
    private function published()
    {
        return LearningSession::query()->select('learning_sessions.*')
            ->join('learning_units', 'learning_units.id', '=', 'learning_sessions.unit_id')
            ->published()
            ->whereHas('unit', fn ($query) => $query->whereNotNull('published_at')->whereNull('archived_at'))
            ->whereHas('levelDefinition', fn ($query) => $query->published())
            ->with('unit')->orderBy('learning_units.sort_order')
            ->orderBy('learning_sessions.sort_order')->orderBy('learning_sessions.external_id');
    }

    public function training(Request $request, TrainingSelection $training, LearningAccessService $access)
    {
        $input = $request->validate([
            'mode' => 'required|in:recall,dialogue',
            'unit' => 'sometimes|required|string|max:128',
            'current_level' => ['sometimes', Rule::enum(LearningLevel::class)],
            'completed' => 'sometimes|array|max:2000', 'completed.*' => 'string|max:160',
            'current' => 'nullable|string|max:160', 'seen' => 'sometimes|array|max:1000', 'seen.*' => 'string|max:160',
            'previous' => isset($request->unit) ? 'sometimes|array|max:100' : 'sometimes|array|max:6',
            'previous.*' => 'string|max:400',
        ]);
        $previous = $input['previous'] ?? [];
        [$completed, $current, $seen] = $request->user()
            ? $training->accountProgress($request->user())
            : [$input['completed'] ?? [], $input['current'] ?? null, $input['seen'] ?? []];
        if (isset($input['unit'])) {
            $states = $request->user()
                ? $access->forUser($request->user())
                : $access->states($access->outline(), $input['completed'] ?? [], $input['current_level'] ?? AvailableLevels::first());
            $topic = $states['units'][$input['unit']] ?? null;
            if ($topic === null) {
                return response()->json(['items' => []]);
            }
            if ($topic['locked']) {
                throw new AnswerCheckingException(PracticeErrorCode::Forbidden, $topic['reason']);
            }
            return response()->json(['items' => $training->selectTopic($this->published(), $input['mode'], $input['unit'], $previous, $completed, $current, $seen)]);
        }
        return response()->json(['items' => $training->select($this->published(), $input['mode'], $completed,
            $current, $seen, $previous)]);
    }

    public function dictionaryUpdates(Request $request)
    {
        $input = $request->validate(['sessions' => 'required|array|min:1|max:25', 'sessions.*.id' => 'required|integer|min:1',
            'sessions.*.session' => 'required|string|max:128|distinct', 'sessions.*.checksum' => 'nullable|string|size:64']);
        $keys = array_column($input['sessions'], 'session');
        $known = LearningSession::whereIn('external_id', $keys)->whereNotNull('published_at')
            ->get(['id', 'legacy_content_id', 'external_id'])->keyBy('external_id');
        $visible = $this->published()->whereIn('learning_sessions.external_id', $keys)
            ->select('learning_sessions.id', 'learning_sessions.external_id', 'learning_sessions.checksum')->get()->keyBy('external_id');
        $updates = [];
        $removed = [];
        foreach ($input['sessions'] as $source) {
            $key = $source['session'];
            $lesson = $known->get($key);
            if (!$lesson || !in_array((int) $source['id'], [$lesson->id, (int) $lesson->legacy_content_id], true)) {
                $removed[] = $key;
                continue;
            }
            $lesson = $visible->get($key);
            if ($lesson && $lesson->checksum !== ($source['checksum'] ?? null)) {
                $updates[] = ['session' => $key, 'checksum' => $lesson->checksum,
                    'vocabulary' => app(\App\Services\Learning\SessionContentCache::class)->payload($lesson)['vocabulary'] ?? []];
            }
        }

        return response()->json(['updated' => $updates, 'removed' => $removed]);
    }

    public function index()
    {
        return response()->json(['access_outline' => app(\App\Services\Learning\LearningAccessService::class)->outline(), 'sessions' => $this->published()->select(['learning_sessions.id', 'learning_sessions.unit_id', 'learning_sessions.level', 'learning_sessions.external_id',
            'learning_sessions.content_duration', 'learning_sessions.content_title', 'learning_sessions.content_goal', 'learning_sessions.content_prerequisites'])->get()->map(fn ($session) => [
            'id' => $session->external_id, 'theme' => $session->unit->title, 'duration_minutes' => (int) $session->content_duration, 'title' => $session->content_title,
            'level' => $session->getRawOriginal('level'), 'goal' => $session->content_goal, 'session_version_id' => $session->id,
            'prerequisite_ids' => json_decode($session->content_prerequisites, true),
        ])], options: JSON_UNESCAPED_UNICODE);
    }

    private function publishedDialogue(string $session): ?LearningSessionDialogue
    {
        $lesson = $this->published()->without('unit')->where('learning_sessions.external_id', $session)
            ->select('learning_sessions.id')->firstOrFail();
        return $lesson->dialogue()->available()->with('media')->first();
    }

    public function dialogue(string $session)
    {
        $dialogue = $this->publishedDialogue($session);
        return response()->json(['dialogue' => $dialogue?->forPlayer(route('daily.content.dialogue.audio', [$session, $dialogue->media_id], false))]);
    }

    public function dialogueAudio(string $session, string $media, MediaLibraryService $library)
    {
        $dialogue = $this->publishedDialogue($session);
        abort_unless($dialogue && $dialogue->media_id === $media, 404);
        return response()->file($library->file($dialogue->media), ['Content-Type' => $dialogue->media->mime_type,
            'X-Content-Type-Options' => 'nosniff'])->setContentDisposition('inline', basename($dialogue->media->path));
    }

    public function show(string $session, AccountRunView $view, \App\Services\Learning\SessionContentCache $cache)
    {
        $row = $this->published()->where('learning_sessions.external_id', $session)
            ->select('learning_sessions.id', 'learning_sessions.unit_id', 'learning_sessions.checksum')->firstOrFail();
        $payload = $cache->payload($row);
        $assets = $view->assets($payload);

        // Guest checking is local. Only the active published teaching payload is exposed.
        return response()->json(['access_outline' => app(\App\Services\Learning\LearningAccessService::class)->outline(), 'session_version_id' => $row->id,
            'checking_policy_version' => CheckingPolicy::CURRENT_VERSION, 'snapshot' => $payload,
            'checksum' => $row->checksum,
            'audioUrls' => array_combine($assets, array_map(fn ($id) => route('daily.content.media', ['session' => $session, 'media' => $id], false), $assets)) ?: []]);
    }

    public function media(string $session, string $media, AccountRunView $view, MediaLibraryService $library, \App\Services\Learning\SessionContentCache $cache)
    {
        $row = $this->published()->where('learning_sessions.external_id', $session)
            ->select('learning_sessions.id', 'learning_sessions.unit_id', 'learning_sessions.checksum')->firstOrFail();
        abort_unless(in_array($media, $view->assets($cache->payload($row)), true), 404);
        $asset = LearningMedia::query()->where('review_status', 'approved')->whereNull('archived_at')->findOrFail($media);

        return response()->file($library->file($asset), ['Content-Type' => $asset->mime_type,
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
