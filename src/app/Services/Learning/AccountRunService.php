<?php

namespace App\Services\Learning;

use App\Enums\Learning\PracticeErrorCode;
use App\Enums\Learning\RunStatus;
use App\Models\Learning\DailyAssignment;
use App\Models\Learning\LearningAttempt;
use App\Models\Learning\LearningProfile;
use App\Models\Learning\LearningRun;
use App\Models\Learning\LearningRunOperation;
use App\Models\Learning\LearningSession;
use App\Models\Learning\VocabularyRunEffect;
use App\Models\User\User;
use App\Services\Learning\Validation\CanonicalJson;
use App\Support\Learning\PracticeTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AccountRunService
{
    public function __construct(private readonly AccountRunView $view, private readonly RunAnswerService $answers, private readonly RunIntegrations $integrations, private readonly SessionContentCache $content) {}

    public function owned(User $actor, string $id, bool $lock = false): LearningRun
    {
        $query = LearningRun::query()->where('user_id', $actor->id);
        if ($lock) {
            $query->lockForUpdate();
        }

        $run = $query->find($id) ?? throw new AnswerCheckingException(PracticeErrorCode::NotFound, 'Прохождение не найдено.');
        if ($lock) {
            app(PracticeDictionary::class)->checkReview($run);
        }

        return $run;
    }

    public function load(User $actor, string $id, bool $playback = false): array
    {
        return DB::transaction(fn () => $this->view->make($actor, $this->owned($actor, $id, true), $playback));
    }

    public function discard(User $actor, string $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            User::query()->lockForUpdate()->findOrFail($actor->id);
            $this->unfinishedRuns($actor)->reorder()->whereKey($id)->whereIn('kind', ['daily', 'extra'])->delete();
        }, 3);
    }

    public function profile(User $actor): array
    {
        $profile = LearningProfile::query()->where('user_id', $actor->id)->first();

        return ['owner_user_id' => $actor->id, 'current_level' => $profile?->getRawOriginal('current_level') ?? AvailableLevels::first(),
            'timezone' => $actor->timezone ?? PracticeTime::DEFAULT_TIMEZONE, 'revision' => $profile?->revision ?? 1, 'persisted' => $profile !== null,
            'timezone_configured' => $actor->timezone !== null,
            'review_suggestions' => app(ReviewSuggestionSettings::class)->view($profile)];
    }

    public function updateTimezone(User $actor, string $timezone): void
    {
        PracticeTime::timezone($timezone);
        DB::transaction(function () use ($actor, $timezone): void {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            if ($user->timezone === $timezone) {
                return;
            }
            $user->update(['timezone' => $timezone]);
            $actor->timezone = $timezone;
            LearningProfile::where('user_id', $user->id)->increment('revision');
        });
    }

    private function completed(User $actor): array
    {
        return app(LearningAccessService::class)->completed($actor);
    }

    private function available(LearningSession $session): bool
    {
        $session->loadMissing('unit', 'levelDefinition');

        return $session->archived_at === null && $session->status->value === 'published'
            && $session->unit->published_at !== null && $session->unit->archived_at === null && $session->levelDefinition->isPublished();
    }

    private function candidate(User $actor, ?array $access = null, bool $compact = false): ?LearningSession
    {
        $access ??= app(LearningAccessService::class)->forUser($actor);
        $allowed = array_keys(array_filter($access['sessions'], fn ($state) => ! $state['locked'] && ! $state['completed'] && ! $state['review_only']));
        $query = LearningSession::query()->select($compact ? ['learning_sessions.id', 'learning_sessions.external_id', 'learning_sessions.level',
            'learning_sessions.unit_id', 'learning_sessions.archived_at', 'learning_sessions.status', 'learning_sessions.content_duration',
            'learning_sessions.content_title', 'learning_sessions.content_goal'] : ['learning_sessions.*'])->join('learning_units', 'learning_units.id', '=', 'learning_sessions.unit_id')
            ->whereIn('learning_sessions.external_id', $allowed)->published()->with(['unit', 'levelDefinition'])
            ->orderBy('learning_units.sort_order')->orderBy('learning_sessions.sort_order')->orderBy('learning_sessions.external_id');
        foreach ($query->lazy(100) as $session) {
            if ($this->available($session)) {
                return $session;
            }
        }

        return null;
    }

    public function today(User $actor, array $selection = []): array
    {
        $profile = $this->profile($actor);
        $date = PracticeTime::localDate(PracticeTime::now(), $profile['timezone']);
        $assignment = DailyAssignment::query()->where('user_id', $actor->id)->orderByDesc('id')->first();
        $selected = $assignment?->selected_run_id ? $this->owned($actor, $assignment->selected_run_id) : null;
        $show = $selected && ($selected->status !== RunStatus::Completed || $assignment->local_date->format('Y-m-d') === $date);
        $accessService = app(LearningAccessService::class);
        $outline = $accessService->outline();
        $access = $accessService->states($outline, $accessService->completed($actor), $profile['current_level']);
        $candidate = $this->candidate($actor, $access, compact: true);
        $next = $candidate ? ['id' => $candidate->external_id, 'level' => $candidate->getRawOriginal('level'),
            'theme' => $candidate->unit->title, 'duration_minutes' => (int) $candidate->content_duration,
            'title' => $candidate->content_title, 'goal' => $candidate->content_goal] : null;
        $startedLessons = LearningSession::query()->whereIn('id',
            $this->unfinishedRuns($actor)->reorder()->whereIn('kind', ['daily', 'extra'])->select('session_id')
        )->pluck('external_id')->flip()->all();
        $unfinishedVocabulary = $this->unfinishedRuns($actor)->whereIn('kind', ['review', 'vocabulary_test']);
        $active = (clone $unfinishedVocabulary)->first();
        $activeSummary = $active ? $this->homeRun($active) : null;
        $resumeLesson = ! $active && $startedLessons ? $this->unfinishedRuns($actor)
            ->whereIn('kind', ['daily', 'extra'])
            ->whereHas('session', fn ($query) => $query->where('level', $profile['current_level']))
            ->first() : null;
        $vocabularyRuns = ['review' => null, 'vocabulary_test' => null];
        if ($active) {
            $otherKind = $active->kind === 'review' ? 'vocabulary_test' : 'review';
            $vocabularyRuns[$active->kind] = $active->id;
            $vocabularyRuns[$otherKind] = $unfinishedVocabulary->where('kind', $otherKind)->value('id');
        }
        $progress = app(LevelPromotionService::class)->progress($actor);

        return ['progress' => $progress, 'profile' => $profile, 'local_date' => $date, 'assignment' => $show ? ['id' => $assignment->id,
            'local_date' => $assignment->local_date->format('Y-m-d'), 'revision' => $assignment->revision, 'selected_run_id' => $selected->id] : null,
            'run' => $show ? $this->homeRun($selected) : null,
            'active_run' => $activeSummary,
            'resume_run' => $activeSummary ?? ($resumeLesson ? $this->homeRun($resumeLesson) : null),
            'vocabulary_runs' => $vocabularyRuns,
            'candidate' => $next,
            'route' => app(PracticeHomeRoute::class)->make($outline, $access, $profile['current_level'], $selection, $activeSummary, $next, $startedLessons),
            'activity_today' => $this->finishedOn($actor, $date),
            'review_suggestion' => ($review = app(VocabularyTestService::class)->shortPlan($actor, 'suggested'))['total'] ? array_diff_key($review, ['selection' => true]) : null,
            'exhausted' => $candidate === null];
    }

    private function finishedOn(User $actor, string $date): bool
    {
        $day = CarbonImmutable::parse($date, 'UTC');

        // A local completion date may fall on either adjacent UTC day.
        return LearningRun::query()->where('user_id', $actor->id)->where('status', RunStatus::Completed->value)
            ->where('finished_at', '>=', $day->subDay())->where('finished_at', '<', $day->addDays(2))
            ->select(['id', 'finished_at', 'timezone'])->lazyById(100)
            ->contains(fn (LearningRun $run) => PracticeTime::localDate($run->finished_at, $run->timezone) === $date);
    }

    private function unfinishedRuns(User $actor): Builder
    {
        return LearningRun::query()->where('user_id', $actor->id)->whereIn('status', ['in_progress', 'paused'])
            ->orderByRaw("CASE WHEN status = 'in_progress' THEN 0 ELSE 1 END")
            ->orderByDesc('started_at')->orderByDesc('id');
    }

    private function homeRun(LearningRun $run): array
    {
        $content = $run->summaryContent();
        $session = $run->lesson();
        $session?->loadMissing('unit:id,title');

        return ['id' => $run->id, 'status' => $run->status->value, 'kind' => $run->kind,
            'session_id' => $session?->external_id, 'level' => $content['level'] ?? null,
            'theme' => $session?->unit?->title, 'duration_minutes' => $content['duration_minutes'] ?? 3,
            'title' => $content['title'] ?? 'Повторение', 'goal' => $content['goal'] ?? $content['objectives'][0]['title'] ?? null];
    }

    private function envelope(LearningRunOperation $operation, array $receipt): array
    {
        return [...$receipt, 'accepted_event_id' => $operation->client_event_id, 'record_sequence' => $operation->id];
    }

    private function operation(User $actor, string $name, array $input, ?string $runId, \Closure $apply): array
    {
        if (! is_string($input['client_event_id'] ?? null) || ! Str::isUuid($input['client_event_id'])
            || ! is_int($input['expected_revision'] ?? null) || $input['expected_revision'] < 1) {
            AnswerChecker::invalid('Некорректный конверт события.');
        }
        $hash = CanonicalJson::hash(['operation' => $name, 'run_id' => $runId, 'input' => $input]);

        return DB::transaction(function () use ($actor, $name, $input, $runId, $apply, $hash) {
            if (! User::query()->lockForUpdate()->find($actor->id)) {
                throw new AnswerCheckingException(PracticeErrorCode::Unauthenticated, 'Войдите в аккаунт.');
            }
            $run = $runId ? $this->owned($actor, $runId, true) : null;
            $previous = LearningRunOperation::query()->where('user_id', $actor->id)->where('client_event_id', $input['client_event_id'])->first();
            if ($previous) {
                if (! hash_equals($previous->payload_hash, $hash)) {
                    throw new AnswerCheckingException(PracticeErrorCode::IdempotencyConflict, 'Этот ID уже принят с другим содержимым.');
                }

                $receipt = $previous->receipt;
                $target = $run ?? ($previous->run_id ? $this->owned($actor, $previous->run_id) : null);
                if ($target && ($target->status === RunStatus::Cancelled || isset($receipt['run_id']))) {
                    $receipt = ['state' => $this->view->make($actor, $target)];
                }

                return $this->envelope($previous, $receipt);
            }
            if (! in_array($name, ['answer', 'help'], true) && LearningAttempt::query()->where('user_id', $actor->id)->where('client_event_id', $input['client_event_id'])->exists()) {
                throw new AnswerCheckingException(PracticeErrorCode::IdempotencyConflict, 'Этот ID уже использован для ответа.');
            }
            if ($run?->status === RunStatus::Cancelled) {
                return ['state' => $this->view->make($actor, $run)];
            }
            $receipt = $apply($run);
            $record = LearningRunOperation::create(['user_id' => $actor->id, 'client_event_id' => $input['client_event_id'],
                'run_id' => $receipt['state']['run_id'] ?? $runId, 'operation' => $name, 'payload_hash' => $hash,
                'receipt' => $name === 'finish' ? null : $receipt, 'received_at' => PracticeTime::now()]);

            return $this->envelope($record, $receipt);
        }, 3);
    }

    public function profileUpdate(User $actor, array $input): array
    {
        return $this->operation($actor, 'profile', $input, null, function () use ($actor, $input) {
            if (! \App\Models\Learning\LearningLevel::where('code', $input['current_level'])->exists()) {
                throw new AnswerCheckingException(PracticeErrorCode::ValidationFailed, 'Этот уровень удалён. Выберите доступный уровень.');
            }
            PracticeTime::timezone($input['timezone']);
            $profile = LearningProfile::firstOrCreate(['user_id' => $actor->id], ['current_level' => AvailableLevels::first(), 'revision' => 1]);
            $this->revision($profile->revision, $input);
            $attributes = ['current_level' => $input['current_level'], 'revision' => $profile->revision + 1];
            if ($profile->getRawOriginal('current_level') !== $input['current_level']) {
                $attributes['last_manual_level_changed_at'] = PracticeTime::now();
                $attributes['last_level_change_automatic'] = false;
            }
            $profile->update($attributes);
            User::query()->whereKey($actor->id)->update(['timezone' => $input['timezone']]);
            $actor->timezone = $input['timezone'];

            return ['profile' => $this->profile($actor)];
        });
    }

    public function reviewSettings(User $actor, array $input): array
    {
        return $this->operation($actor, 'review_settings', $input, null, function () use ($actor, $input) {
            $settings = app(ReviewSuggestionSettings::class);
            if (! $settings->available()) {
                throw new AnswerCheckingException(PracticeErrorCode::Unavailable, 'Настройки повторения пока недоступны. Повторите позже.');
            }
            $profile = LearningProfile::firstOrCreate(['user_id' => $actor->id], ['current_level' => AvailableLevels::first(),
                'revision' => 1]);
            $this->revision($profile->revision, $input);
            $settings->apply($profile, $input);

            return ['profile' => $this->profile($actor)];
        });
    }

    private function revision(int $revision, array $input): void
    {
        if ($input['expected_revision'] !== $revision) {
            throw new AnswerCheckingException(PracticeErrorCode::RevisionConflict, 'Состояние изменено. Загрузите актуальные данные.');
        }
    }

    public function start(User $actor, array $input): array
    {
        if (isset($input['expected_owner_user_id']) && (int) $input['expected_owner_user_id'] !== $actor->id) {
            throw new AnswerCheckingException(PracticeErrorCode::Forbidden, 'Войдите в исходный аккаунт.');
        }

        return $this->operation($actor, 'start', $input, null, function () use ($actor, $input) {
            $kind = $input['kind'];
            if (! in_array($kind, ['daily', 'extra', 'review', 'vocabulary_test'], true)) {
                AnswerChecker::invalid('Неизвестный вид прохождения.');
            }
            if (($kind !== 'daily' && ! empty($input['replace_assignment'])) || ($kind !== 'extra' && ! empty($input['session_id']))
                || (! in_array($kind, ['review', 'vocabulary_test'], true) && (isset($input['word_ids']) || isset($input['continue_run_id']) || isset($input['filter']) || isset($input['source_session'])))) {
                AnswerChecker::invalid('Поля не соответствуют виду прохождения.');
            }
            $routeStart = (bool) ($input['route_start'] ?? false);
            $level = $this->profile($actor)['current_level'];
            if ($routeStart && ! in_array($kind, ['daily', 'extra'], true)) {
                AnswerChecker::invalid('Из маршрута можно запустить только урок.');
            }

            $timezone = User::query()->whereKey($actor->id)->value('timezone') ?? $input['timezone'] ?? PracticeTime::DEFAULT_TIMEZONE;
            PracticeTime::timezone($timezone);
            $profile = LearningProfile::firstOrCreate(['user_id' => $actor->id], ['current_level' => AvailableLevels::first(), 'revision' => 1]);
            $this->revision($profile->revision, $input);
            if ($actor->timezone === null) {
                User::query()->whereKey($actor->id)->whereNull('timezone')->update(['timezone' => $timezone]);
                $actor->timezone = $timezone;
            }
            $date = PracticeTime::localDate(PracticeTime::now(), $timezone);
            $latest = $kind === 'daily' ? DailyAssignment::query()->where('user_id', $actor->id)->orderByDesc('id')->first() : null;
            $selected = $latest?->selected_run_id ? $this->owned($actor, $latest->selected_run_id, true) : null;
            $replace = (bool) ($input['replace_assignment'] ?? false) || ($routeStart && $selected
                && ($selected->status === RunStatus::Completed || ($selected->summaryContent()['level'] ?? null) !== $level));
            if ($selected?->status === RunStatus::Completed && ! $replace && $latest->local_date->format('Y-m-d') === $date) {
                return ['state' => $this->view->make($actor, $selected)];
            }
            $version = null;
            if (in_array($kind, ['daily', 'extra'], true)) {
                $session = $kind === 'daily' ? $this->candidate($actor)
                    : LearningSession::query()->where('external_id', $input['session_id'] ?? '')->first();
                if (! $session) {
                    throw new AnswerCheckingException(PracticeErrorCode::NotFound, 'Подходящих опубликованных занятий пока нет.');
                }
                $session = LearningSession::query()->lockForUpdate()->findOrFail($session->id);
                $access = app(LearningAccessService::class)->forUser($actor)['sessions'][$session->external_id] ?? ['locked' => true, 'reason' => 'Занятие пока недоступно.'];
                if ($access['locked']) {
                    throw new AnswerCheckingException(PracticeErrorCode::ValidationFailed, $access['reason']);
                }
                $completed = $this->completed($actor);
                if (! $this->available($session)) {
                    $missing = array_diff($session->payload['prerequisite_ids'] ?? [], $completed);
                    if ($missing !== []) {
                        $previous = LearningSession::query()->where('external_id', reset($missing))->first();
                        $title = $previous?->payload['title'] ?? reset($missing);
                        throw new AnswerCheckingException(PracticeErrorCode::ValidationFailed, 'Сначала завершите предыдущее занятие «'.$title.'» ('.reset($missing).'). После этого станет доступно выбранное занятие.');
                    }
                    throw new AnswerCheckingException(PracticeErrorCode::ValidationFailed, 'Занятие сейчас недоступно. Выберите другое в практике.');
                }
                $version = $session;
                $snapshot = $this->content->payload($version);
                $taskIds = array_column($snapshot['tasks'], 'id');
                $this->unfinishedRuns($actor)->reorder()->whereIn('kind', ['daily', 'extra'])
                    ->where('session_id', $session->id)->delete();
            } else {
                [$snapshot, $items] = $this->reviewSnapshot($actor, $profile, $input);
                $taskIds = array_map(fn (array $item) => $item['task']['id'], $items);
            }
            $run = LearningRun::create(['user_id' => $actor->id, 'kind' => $kind, 'status' => 'in_progress', 'session_id' => $version?->id,
                'content_checksum' => $version?->checksum, 'snapshot' => $version ? null : $snapshot,
                'checking_policy_version' => CheckingPolicy::forVersion(config('daily_practice.checking.current_version'))->version,
                'timezone' => $timezone, 'local_date' => $date, 'started_at' => PracticeTime::now(), 'revision' => 1, 'cursor_position' => 1, 'introductions_seen' => []]);
            foreach ($taskIds as $index => $taskId) {
                $run->presentations()->create(['user_id' => $actor->id, 'task_id' => $taskId, 'position' => $index + 1,
                    'status' => 'pending', 'help_used' => false]);
            }
            if ($kind === 'daily') {
                $assignment = DailyAssignment::firstOrCreate(['user_id' => $actor->id, 'local_date' => $date], ['revision' => 1]);
                $assignment->update(['selected_run_id' => $run->id, 'revision' => $assignment->revision + 1]);
            }

            return ['state' => $this->view->make($actor, $run)];
        });
    }

    private function reviewSnapshot(User $actor, LearningProfile $profile, array $input): array
    {
        return app(VocabularyTestService::class)->snapshot($actor, $input, $profile->getRawOriginal('current_level'));
    }

    public function event(User $actor, string $runId, string $name, array $input): array
    {
        return $this->operation($actor, $name, $input, $runId, function (LearningRun $run) use ($actor, $name, $input) {
            $previous = LearningAttempt::query()->where('user_id', $actor->id)->where('client_event_id', $input['client_event_id'])->first();
            if (! $previous) {
                $this->revision($run->revision, $input);
                $current = $run->presentations()->where('position', $run->cursor_position)->firstOrFail();
                if ($current->id !== $input['presentation_id']) {
                    throw new AnswerCheckingException(PracticeErrorCode::RevisionConflict, 'Это не текущий шаг прохождения.');
                }
                if ($run->corrections && (! $run->corrections['started'] || $input['event_type'] === 'technical_skip')) {
                    AnswerChecker::invalid('Сначала начните работу над ошибками. Для задания со звуком можно открыть текст.');
                }
            }
            if (($name === 'answer') !== ($input['event_type'] === 'answer')) {
                AnswerChecker::invalid('Неверный endpoint события.');
            }
            $receipt = $this->answers->accept($actor, $run->id, $input);
            if (! $previous) {
                if ($run->corrections && $input['event_type'] !== 'help') {
                    // The checker already advanced the revision; attach the new answer to that same operation.
                    $run->update(['corrections' => [...$run->corrections, 'attempt_id' => $receipt['attempt_id']]]);
                }
                $this->integrations->accepted($run->fresh(), LearningAttempt::findOrFail($receipt['attempt_id']));
            }

            return ['state' => $this->view->make($actor, $run->fresh()), 'attempt' => $receipt];
        });
    }

    public function command(User $actor, string $runId, string $name, array $input): array
    {
        return $this->operation($actor, $name, $input, $runId, function (LearningRun $run) use ($actor, $name, $input) {
            if ($name === 'finish' && $run->status === RunStatus::Completed) {
                return ['state' => $this->view->make($actor, $run)];
            }
            $this->revision($run->revision, $input);
            if ($name === 'reviewMistakes') {
                if ($run->status !== RunStatus::InProgress || $run->corrections !== null) {
                    AnswerChecker::invalid('Работа над ошибками уже начата или занятие завершено.');
                }
                $summary = $this->answers->result($actor, $run->id);
                $positions = LessonCorrections::positions($run, $run->presentations()->with('firstAttempt')->orderBy('position')->get());
                if (! $summary['all_steps_processed'] || ! $positions) {
                    AnswerChecker::invalid('Нет обработанных заданий для работы над ошибками.');
                }
                $run->update([
                    'corrections' => ['positions' => $positions, 'index' => 0, 'started' => false, 'attempt_id' => null],
                    'cursor_position' => $positions[0], 'revision' => $run->revision + 1,
                ]);
            } elseif ($name === 'finish') {
                if ($run->status !== RunStatus::InProgress) {
                    throw new AnswerCheckingException(PracticeErrorCode::RevisionConflict, 'Сначала продолжите прохождение.');
                }
                $summary = $this->answers->result($actor, $run->id);
                if (! $summary['all_steps_processed']) {
                    AnswerChecker::invalid('Сначала обработайте все шаги.');
                }
                $corrections = $run->corrections;
                if ($corrections && ! LessonCorrections::canFinish($corrections, LessonCorrections::attempt($run)?->result['correct'] ?? null)) {
                    AnswerChecker::invalid('Сначала исправьте все задания с ошибками.');
                }
                $finishedAt = PracticeTime::now();
                $result = [...$summary, ...$this->integrations->finishing($run, $summary, $finishedAt)];
                $result['mistakes_count'] = $corrections['initial_total']
                    ?? count(LessonCorrections::positions($run, $run->presentations()->with('firstAttempt')->get()));
                $lesson = $run->session_id !== null;
                $snapshot = $lesson ? null : app(VocabularyTestService::class)->completionSnapshot($run->snapshot);
                $run->update(['status' => 'completed', 'finished_at' => $finishedAt,
                    'result' => $lesson ? array_intersect_key($result, array_flip(LearningRun::LESSON_RESULT_FIELDS)) : $result,
                    'promoted_to_level' => $result['promotion']['new_level'] ?? null,
                    'snapshot' => $snapshot, 'corrections' => null, 'introductions_seen' => [], 'revision' => $run->revision + 1]);
                VocabularyRunEffect::compactClosedRun($run);
                if ($run->import_meta === null) {
                    $run->presentations()->delete();
                } else {
                    LearningAttempt::trimClosedRun($run);
                }
                $operations = LearningRunOperation::forRun($run);
                (clone $operations)->where('operation', '!=', 'start')->delete();
                $operations->where('operation', 'start')->update(['receipt' => null]);
            } elseif (in_array($name, ['pause', 'resume'], true)) {
                if ($run->status === RunStatus::Completed) {
                    throw new AnswerCheckingException(PracticeErrorCode::RevisionConflict, 'Завершённое прохождение неизменно.');
                }
                $status = $name === 'pause' ? 'paused' : 'in_progress';
                if ($run->status->value !== $status) {
                    $run->update(['status' => $status, 'paused_at' => $name === 'pause' ? PracticeTime::now() : null, 'revision' => $run->revision + 1]);
                }
            } elseif (in_array($name, ['advance', 'introduction'], true)) {
                if ($run->status !== RunStatus::InProgress) {
                    throw new AnswerCheckingException(PracticeErrorCode::RevisionConflict, 'Прохождение сейчас не принимает переходы.');
                }
                $current = $run->presentations()->with('firstAttempt')->where('position', $run->cursor_position)->firstOrFail();
                if ($current->id !== $input['presentation_id']) {
                    throw new AnswerCheckingException(PracticeErrorCode::RevisionConflict, 'Шаг уже изменён.');
                }
                if ($name === 'advance') {
                    if ($run->corrections) {
                        $corrections = LessonCorrections::advance($run->corrections, LessonCorrections::attempt($run)?->result['correct'] ?? null);
                        $run->update(['corrections' => $corrections, 'cursor_position' => $corrections['positions'][$corrections['index']],
                            'revision' => $run->revision + 1]);
                    } elseif (! $current->firstAttempt || $run->cursor_position >= $run->presentations()->count()) {
                        AnswerChecker::invalid('Сначала обработайте шаг; последний шаг завершайте отдельным finish.');
                    } else {
                        $run->update(['cursor_position' => $run->cursor_position + 1, 'revision' => $run->revision + 1]);
                    }
                } else {
                    $seen = array_values(array_unique([...($run->introductions_seen ?? []), $current->id]));
                    $run->update(['introductions_seen' => $seen, 'revision' => $run->revision + 1]);
                }
            } else {
                AnswerChecker::invalid('Неизвестная операция прохождения.');
            }

            return ['state' => $this->view->make($actor, $run->fresh())];
        });
    }

    public function history(User $actor)
    {
        return LearningRun::query()->where('user_id', $actor->id)->where('status', 'completed')
            ->select(['id', 'kind', 'status', 'local_date', 'started_at', 'finished_at', 'result'])
            ->orderByDesc('started_at')->orderByDesc('id')->paginate(20);
    }
}
