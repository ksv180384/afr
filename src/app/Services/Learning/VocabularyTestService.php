<?php

namespace App\Services\Learning;

use App\Enums\Learning\PracticeErrorCode;
use App\Enums\Learning\RunStatus;
use App\Models\Learning\LearningRun;
use App\Models\Learning\PersonalVocabulary;
use App\Models\Learning\PersonalVocabularySource;
use App\Models\User\User;
use App\Support\Learning\PracticeTime;

class VocabularyTestService
{
    private function query(User $actor, array $filter = []): \Illuminate\Database\Eloquent\Builder
    {
        $query = PersonalVocabulary::query()->where('user_id', $actor->id)->with([
            'lexeme', 'sources.entry',
            'sources.session' => fn ($session) => $session->select('id', 'external_id', 'content_title as source_title'),
        ]);
        if (($filter['filter'] ?? '') === 'errors') {
            $query->where('needs_review', true);
        }
        if (($filter['filter'] ?? '') === 'difficult') {
            $query->where('is_difficult', true);
        }
        if (($filter['filter'] ?? '') === 'due') {
            $query->where('next_review_at', '<=', PracticeTime::now());
        }
        if (! empty($filter['source_session'])) {
            $query->whereHas('sources.session', fn ($source) => $source->where('external_id', $filter['source_session']));
        }
        if (! empty($filter['added_in_run'])) {
            $query->whereIn('id', $this->addedWordIds($actor, $filter['added_in_run']));
        }
        if (! empty($filter['q'])) {
            $text = mb_strtolower($filter['q']);
            $ids = [];
            $metadata = (clone $query)->withoutEagerLoads()->select('id', 'lexeme_key')->with([
                'lexeme:lexeme_key,content',
                'sources:id,personal_word_id,session_lexeme_id',
                'sources.entry' => fn ($entry) => $entry->select('id', 'context->fr as fr', 'context->ru as ru'),
            ]);
            foreach ($metadata->lazyById(250) as $word) {
                $base = $word->lexeme->content;
                $matches = fn ($fr, $ru) => str_contains(mb_strtolower($fr.' '.implode(' ', $ru)), $text);
                if ($matches($base['fr'] ?? '', $base['ru'] ?? []) || $word->sources->contains(fn ($source) =>
                    $matches($source->entry->fr ?? $base['fr'] ?? '', json_decode($source->entry->ru ?? 'null', true) ?? $base['ru'] ?? []))) {
                    $ids[] = $word->id;
                }
            }
            $query->whereIn('id', $ids);
        }

        return $query;
    }

    private function addedWordIds(User $actor, string $runId): array
    {
        $run = LearningRun::query()->where('user_id', $actor->id)
            ->where('status', RunStatus::Completed->value)->whereIn('kind', ['daily', 'extra'])->find($runId);
        if (! $run || ! ($run->result['words_added'] ?? 0)) {
            return [];
        }
        if (isset($run->result['added_word_ids'])) {
            return $run->result['added_word_ids'];
        }
        if (! $run->finished_at) {
            return [];
        }

        // Older results only stored a count. Match the first addition and verify the whole set.
        $ids = PersonalVocabulary::query()->where('user_id', $actor->id)->where('first_added_at', $run->finished_at)
            ->whereHas('sources', fn ($source) => $source->where('session_id', $run->session_id))
            ->pluck('id')->all();

        return count($ids) === (int) $run->result['words_added'] ? $ids : [];
    }

    public function listing(User $actor, array $filter): array
    {
        $query = $this->query($actor, $filter);
        $page = $query->orderByDesc('needs_review')->orderBy('next_review_at')->orderBy('id')
            ->paginate(config('daily_practice.operations.vocabulary_page_size'));
        $sources = \App\Models\Learning\LearningSession::whereHas('vocabularySources', fn ($source) => $source->where('user_id', $actor->id))
            ->orderBy('external_id')->get(['id', 'external_id', 'content_title']);
        $options = $sources->map(fn ($session) => [
            'id' => $session->external_id,
            'title' => $session->content_title ?? 'Изученное занятие',
        ])->sortBy('title')->values();

        return ['words' => $page->getCollection()->map(fn ($word) => $this->data($word))->all(),
            'source_sessions' => $sources->pluck('external_id'), 'source_session_options' => $options,
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]];
    }

    public function words(User $actor)
    {
        return $this->query($actor)->get();
    }

    public function randomExerciseWords(User $actor, int $count, bool $difficultOnly = false): array
    {
        return $this->query($actor, $difficultOnly ? ['filter' => 'difficult'] : [])->inRandomOrder()->limit($count)->get()
            ->map(function (PersonalVocabulary $word) {
                $entry = $this->source($word);

                return [
                    'id' => $word->id,
                    'word' => $entry['fr'],
                    'translation' => implode(' / ', $entry['ru']),
                    'transcription' => $entry['transcription_ru'] ?? null,
                ];
            })->all();
    }

    public function source(PersonalVocabulary $word): array
    {
        $sources = $word->sources->sort(function ($a, $b) {
            return ($b->first_added_at <=> $a->first_added_at)
                ?: strcmp($a->session?->external_id ?? '', $b->session?->external_id ?? '')
               ;
        });
        $fallback = $word->lexeme->content + ['lexeme_key' => $word->lexeme_key];
        foreach ($sources as $source) {
            $content = $this->sourceContent($source, $word);
            if ($source === $sources->first()) {
                $fallback = $content;
            }
            if ($this->items($content)) {
                return $content;
            }
        }

        return $fallback;
    }

    public function sourceContent(PersonalVocabularySource $source, PersonalVocabulary $word): array
    {
        $source->entry->setRelation('lexeme', $word->lexeme);

        return $source->entry->content();
    }

    public function items(array $source): array
    {
        return ShortReviewSelection::items($source);
    }

    private function reviewedItems(array $snapshot): array
    {
        if (isset($snapshot['reviewed_items'])) {
            return $snapshot['reviewed_items'];
        }

        $sources = array_column($snapshot['vocabulary'] ?? [], null, 'lexeme_key');
        $items = [];
        foreach ($snapshot['items'] ?? [] as $item) {
            $key = $item['review_lexeme_key'];
            $items[$key] ??= ['id' => $item['task']['id'],
                'category' => ShortReviewSelection::category($item['task'], $sources[$key] ?? [])];
        }

        return $items;
    }

    public function completionSnapshot(array $snapshot): array
    {
        return array_intersect_key($snapshot, array_flip(['id', 'title', 'level', 'description', 'duration_minutes',
            'remaining_word_ids', 'self_check_words', 'review_mode'])) + ['reviewed_items' => $this->reviewedItems($snapshot)];
    }

    public function data(PersonalVocabulary $word): array
    {
        $snapshot = $this->source($word);
        unset($snapshot['review_items']);

        return ['id' => $word->id, 'lexeme_key' => $word->lexeme_key, 'snapshot' => $snapshot,
            'is_difficult' => (bool) $word->is_difficult,
            'needs_review' => $word->needs_review, 'streak' => $word->streak, 'errors' => $word->errors, 'review_step' => $word->review_step,
            'next_review_at' => $word->next_review_at->toIso8601String(), 'self_check' => ! $this->items($this->source($word)),
            'sources' => $word->sources->map(function ($source) use ($word) {
                $snapshot = $this->sourceContent($source, $word);
                unset($snapshot['review_items']);

                return ['session_id' => $source->session->external_id, 'version' => 1,
                    'session_title' => $source->session->source_title ?? $source->session->payload['title'] ?? null,
                    'lesson_id' => $source->session_id, 'session_version_id' => $source->session_id,
                    'first_added_at' => $source->first_added_at->toIso8601String(), 'snapshot' => $snapshot];
            })->values()->all()];
    }

    public function filtered(User $actor, array $filter)
    {
        $words = $this->query($actor, $filter)->orderByDesc('needs_review')->orderBy('next_review_at')->orderBy('id')->limit(5001)->get();
        if ($words->count() > 5000) {
            AnswerChecker::invalid('Для одного набора допустимо не более 5000 выражений. Уточните фильтр или выберите занятие-источник.');
        }

        return $words;
    }

    public function selection($words, int $limit = 10, bool $errorsOnly = false)
    {
        $sorted = $words->sortBy([['needs_review', 'desc'], ['next_review_at', 'asc'], ['id', 'asc']])->values();
        $errors = $sorted->where('needs_review', true)->values();
        $other = $sorted->where('needs_review', false)->values();
        if (! $errorsOnly && $sorted->count() > 2 && $sorted->count() >= $limit) {
            $errorLimit = max(intdiv($limit, 2), $limit - $other->count());

            return $errors->take($errorLimit)->concat($other->take($limit - min($errors->count(), $errorLimit)))->values();
        }

        return $sorted->take($limit);
    }

    private function shortContext(User $actor): array
    {
        $profile = app(AccountRunService::class)->profile($actor);
        $runs = \App\Models\Learning\LearningRun::where('user_id', $actor->id)->where('kind', 'review')->where('status', '!=', 'cancelled')->orderByDesc('started_at')->orderByDesc('id')->get();
        $previousKeys = []; $previousKinds = []; $done = false; $finished = false;
        foreach ($runs as $index => $run) {
            $items = $this->reviewedItems($run->snapshot);
            foreach ($items as $key => $item) {
                if ($index === 0) { $previousKeys[] = $key; }
                $previousKinds[$key] ??= $item['category'];
            }
            $result = $run->result ?? [];
            if ($run->status->value === 'completed' && count($items) >= 1 && count($items) <= 3 && $run->finished_at
                && PracticeTime::localDate($run->finished_at, $profile['timezone']) === PracticeTime::localDate(PracticeTime::now(), $profile['timezone'])
                && ($result['all_steps_processed'] ?? false)) {
                $finished = true;
                $done = $done || ($result['independent_correct_steps'] ?? 0) === ($result['total_steps'] ?? count($items));
            }
        }

        return [$profile, $previousKeys, $previousKinds, $done, $finished];
    }

    public function shortPlan(User $actor, string $mode = 'manual', array $filter = []): array
    {
        [$profile, $previousKeys, $previousKinds, $done, $finished] = $this->shortContext($actor);
        $activeRunId = LearningRun::where('user_id', $actor->id)->where('status', 'in_progress')
            ->orderByDesc('started_at')->orderByDesc('id')->value('id');
        $rows = []; $sources = []; $selfCheck = 0;
        $query = $this->query($actor, $filter);
        if (isset($filter['word_ids'])) { $query->whereIn('id', $filter['word_ids']); }
        $words = $query->get();
        if (isset($filter['word_ids']) && $words->count() !== count(array_unique($filter['word_ids']))) {
            throw new AnswerCheckingException(PracticeErrorCode::NotFound, 'Выбранные выражения недоступны.');
        }
        foreach ($words as $word) {
            $source = $this->source($word);
            if (! $this->items($source)) { $selfCheck++; continue; }
            $due = $word->next_review_at->lessThanOrEqualTo(PracticeTime::now());
            if ($mode === 'suggested' && ! $word->needs_review && ! $due) { continue; }
            $session = $word->sources->sortByDesc('first_added_at')->first()?->session?->external_id ?? $word->lexeme_key;
            $sources[$word->id] = $source;
            $rows[] = ['key' => $word->lexeme_key, 'id' => $word->id, 'tier' => $word->needs_review ? 0 : ($due ? 1 : 2),
                'due' => $word->next_review_at->getTimestamp(), 'topic' => preg_replace('/-L[0-9]+$/', '', $session),
                'previous_kind' => $previousKinds[$word->lexeme_key] ?? null];
        }
        $blocked = $mode === 'suggested' && ($activeRunId !== null || ! $profile['review_suggestions']['can_suggest'] || $finished);
        $selected = $blocked ? [] : ShortReviewSelection::select($rows, $mode === 'manual' ? $previousKeys : []);

        $estimate = 0; $questionCount = 0;
        foreach ($selected as $row) {
            $estimate += ShortReviewSelection::estimateSeconds($sources[$row['id']]);
            $questionCount += min(3, count(ShortReviewSelection::distinctItems($sources[$row['id']])));
        }

        return ['mode' => $mode, 'total' => count($selected), 'question_count' => $questionCount, 'estimated_seconds' => $estimate, 'word_ids' => array_column($selected, 'id'), 'selection' => $selected,
            'self_check_count' => $selfCheck, 'active_run_id' => $activeRunId, 'completed_today' => $done, 'finished_today' => $finished,
            'includes_not_due' => count(array_filter($selected, fn ($row) => $row['tier'] === 2)) > 0];
    }

    private function previousTestItems(User $actor, array $keys): array
    {
        $previous = [];
        $runs = \App\Models\Learning\LearningRun::where('user_id', $actor->id)
            ->whereIn('kind', ['review', 'vocabulary_test'])->where('status', '!=', 'cancelled')->orderByDesc('started_at')->orderByDesc('id')->lazy(100);
        foreach ($runs as $run) {
            foreach ($this->reviewedItems($run->snapshot) as $key => $item) {
                if (in_array($key, $keys, true) && ! isset($previous[$key])) {
                    $previous[$key] = $item;
                }
            }
            if (count($previous) === count($keys)) { break; }
        }

        return $previous;
    }

    public function snapshot(User $actor, array $input, string $level): array
    {

        $short = null;
        if ($input['kind'] === 'review') {
            if (isset($input['continue_run_id']) || (($input['review_mode'] ?? 'manual') === 'suggested' && (isset($input['word_ids']) || isset($input['source_session']) || isset($input['filter'])))) {
                AnswerChecker::invalid('Для предложения короткого повторения набор выбирается из изученного словаря.');
            }
            $short = $this->shortPlan($actor, $input['review_mode'] ?? 'manual', $input);
            if ($short['mode'] === 'suggested' && $short['active_run_id']) { throw new AnswerCheckingException(PracticeErrorCode::ValidationFailed, 'Сначала завершите или явно отложите активное занятие.'); }
            if (! $short['total']) { throw new AnswerCheckingException(PracticeErrorCode::Unavailable, $short['self_check_count'] ? 'Доступны примеры и самопроверка в словаре; проверяемых вопросов сейчас нет.' : 'Сейчас нет подходящего короткого повторения.'); }
            $input['word_ids'] = $short['word_ids'];
        }
        if (isset($input['continue_run_id'])) {
            $old = app(AccountRunService::class)->owned($actor, $input['continue_run_id']);
            if ($old->status->value !== 'completed') {
                AnswerChecker::invalid('Сначала завершите предыдущий блок.');
            }
            $input['word_ids'] = $old->snapshot['remaining_word_ids'] ?? [];
            if (! $input['word_ids']) {
                AnswerChecker::invalid('В этом наборе больше нет блоков.');
            }
        }
        if (isset($input['word_ids'])) {
            $ids = array_unique($input['word_ids']);
            $words = $this->query($actor)->whereIn('id', $ids)->get()->sortBy(fn ($word) => array_search($word->id, $ids))->values();
            if ($words->count() !== count($ids)) {
                throw new AnswerCheckingException(PracticeErrorCode::NotFound, 'Выбранные выражения недоступны.');
            }
        } else {
            $query = $this->query($actor, $input);
            if (($input['filter'] ?? '') !== 'errors' && $input['kind'] === 'review') {
                $query->where(fn ($due) => $due->where('needs_review', true)->orWhere('next_review_at', '<=', PracticeTime::now()));
            }
            $query->orderBy('next_review_at')->orderBy('id');
            $words = (clone $query)->where('needs_review', true)->limit(10)->get()
                ->concat((clone $query)->where('needs_review', false)->limit(10)->get());
            $words = $this->selection($words, $input['kind'] === 'review' ? 3 : 10, ($input['filter'] ?? '') === 'errors');
        }
        if ($words->isEmpty()) {
            throw new AnswerCheckingException(PracticeErrorCode::NotFound, 'Сначала изучите выражения в занятии.');
        }
        $selfCheck = $words->filter(fn ($word) => ! $this->items($this->source($word)))->map(fn ($word) => $this->data($word))->values()->all();
        $gradable = $words->filter(fn ($word) => $this->items($this->source($word)))->values();
        if ($gradable->isEmpty()) {
            throw new AnswerCheckingException(PracticeErrorCode::Unavailable, 'Для этих слов доступна самопроверка в словаре без автоматического зачёта.');
        }
        $seed = (string) \Illuminate\Support\Str::uuid();
        $rounds = [];
        $vocabulary = [];
        $previous = $short ? [] : $this->previousTestItems($actor, $gradable->take(10)->pluck('lexeme_key')->all());
        foreach ($gradable->take(10) as $index => $word) {
            $source = $this->source($word);
            $previousItem = $previous[$word->lexeme_key] ?? null;
            $previousKind = collect($short['selection'] ?? [])->firstWhere('key', $word->lexeme_key)['previous_kind'] ?? null;
            if ($previousItem) { $previousKind = $previousItem['category']; }
            $questions = $short
                ? ShortReviewSelection::options($source, $seed, $word->lexeme_key, $index, $previousKind)
                : [ShortReviewSelection::option($source, $seed, $word->lexeme_key, $index, $previousKind, $previousItem['id'] ?? null)];
            $source['id'] = 'word-'.$word->id;
            $source['lexeme_key'] = $word->lexeme_key;
            foreach ($questions as $round => $item) {
                $rounds[$round][] = PresentationSnapshot::forReview($item, $word->lexeme_key);
            }
            unset($source['review_items']);
            $vocabulary[] = $source;
        }
        ksort($rounds);
        $items = array_merge(...array_values($rounds));

        return [['id' => (string) \Illuminate\Support\Str::uuid(), 'title' => $input['kind'] === 'review' ? 'Повторение выражений' : 'Тест личного словаря',
            'description' => $short && $short['includes_not_due'] ? 'Повторение изученного: срок части слов ещё не наступил.' : 'Набор выражений закреплён при старте.', 'review_mode' => $short['mode'] ?? null, 'level' => $level, 'duration_minutes' => $short ? (int) ceil($short['estimated_seconds'] / 60) : 3, 'seed' => $seed,
            'items' => $items, 'vocabulary' => $vocabulary, 'introductions' => [],
            'word_ids' => $gradable->take(10)->pluck('id')->all(), 'remaining_word_ids' => $gradable->skip(10)->pluck('id')->all(), 'self_check_words' => $selfCheck], $items];
    }
}
