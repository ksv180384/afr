<?php

namespace App\Services\App\Post;

use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\User\User;
use App\Support\Learning\PracticeTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostPublicationService
{
    public function publishDue(bool $dryRun = false): int
    {
        $now = now();
        $publishedId = PostStatus::idFor(PostStatus::PUBLISHED_ALIAS);
        $due = Post::query()
            ->where('status_id', PostStatus::idFor(PostStatus::SCHEDULED_ALIAS))
            ->where('scheduled_at', '<=', $now);

        if ($dryRun) {
            return $due->count();
        }

        return $due->update([
            'status_id' => $publishedId,
            'scheduled_at' => null,
            'published_at' => $now,
        ]);
    }

    public function submit(Post $post, User $author, int $statusId, ?string $localTime): void
    {
        $status = PostStatus::findOrFail($statusId);
        if ($status->alias !== PostStatus::PUBLISHED_ALIAS) {
            $this->applyStatus($post, $status);

            return;
        }

        $post->scheduled_at = $localTime === null
            ? null
            : $this->publicationTime($author, $localTime, $post->scheduled_at);

        // Смена одних только тегов сохраняет одобрение и дату публикации.
        if (! $post->isDirty(['title', 'content', 'scheduled_at'])
            && in_array($post->status?->alias, [PostStatus::PUBLISHED_ALIAS, PostStatus::SCHEDULED_ALIAS], true)) {
            return;
        }

        if (! $author->is_admin) {
            $status = PostStatus::where('alias', PostStatus::MODERATION_ALIAS)->firstOrFail();
        }

        $this->applyStatus($post, $status);
    }

    public function moderate(int $postId, int $statusId): void
    {
        DB::transaction(function () use ($postId, $statusId) {
            $post = Post::lockForUpdate()->findOrFail($postId);
            $this->applyStatus($post, PostStatus::findOrFail($statusId));
            $post->save();
        });
    }

    private function applyStatus(Post $post, PostStatus $status): void
    {
        $now = now();
        if ($status->alias === PostStatus::PUBLISHED_ALIAS && $post->scheduled_at?->greaterThan($now)) {
            $status = PostStatus::where('alias', PostStatus::SCHEDULED_ALIAS)->firstOrFail();
        }

        $post->status()->associate($status);
        if (! in_array($status->alias, [PostStatus::MODERATION_ALIAS, PostStatus::SCHEDULED_ALIAS], true)) {
            $post->scheduled_at = null;
        }
        if ($status->alias !== PostStatus::PUBLISHED_ALIAS) {
            $post->published_at = null;
        } elseif ($post->isDirty('status_id')) {
            $post->published_at = $now;
        }
    }

    private function publicationTime(User $author, string $value, ?CarbonImmutable $previous): CarbonImmutable
    {
        $timezone = $author->timezone ?? PracticeTime::DEFAULT_TIMEZONE;
        $date = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, $timezone);
        if ($date->format('Y-m-d\TH:i') !== $value) {
            throw ValidationException::withMessages(['scheduled_at' => 'Такого времени нет в вашем часовом поясе.']);
        }

        // Сохраняем прежний срок, даже если изменился шаг расписания или пост ещё на модерации.
        if ($previous?->equalTo($date)) {
            return $previous;
        }

        if ($date->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['scheduled_at' => 'Выберите время публикации в будущем.']);
        }

        if ($date->utc()->minute % 30 !== 0) {
            throw ValidationException::withMessages(['scheduled_at' => 'Выберите время из календаря. Посты выходят каждые 30 минут.']);
        }

        return $date->setTimezone(config('app.timezone'));
    }
}
