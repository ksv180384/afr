<?php

namespace App\Services\Learning;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PracticeRetention
{
    public const PAGE_SIZE = 20;

    // Attempts, presentations, vocabulary effects and sync receipts cascade from these rows.
    // Assignments and operations can also exist without a run.
    private const OWNED_TABLES = [
        'learning_profiles' => 'user_id',
        'personal_vocabulary' => 'user_id',
        'learning_runs' => 'user_id',
        'daily_assignments' => 'user_id',
        'learning_run_operations' => 'user_id',
        'learning_vocabulary_legacy_studies' => 'user_id',
        'guest_sync_episodes' => 'owner_user_id',
        'learning_content_reports' => 'user_id',
    ];

    private function candidates(): Builder
    {
        return DB::table('users')
            ->where('practice_retention_since', '<', now('UTC')->subMonthsNoOverflow(6))
            ->where(function (Builder $query): void {
                $query->where('word_exercise_dictionary', '!=', 'personal');
                foreach (self::OWNED_TABLES as $table => $owner) {
                    $query->orWhereExists(DB::table($table)->selectRaw('1')->whereColumn("$table.$owner", 'users.id'));
                }
            });
    }

    public function search(): LengthAwarePaginator
    {
        return $this->candidates()->select('id', 'name', 'practice_retention_since')
            ->selectSub(DB::table('learning_runs')->selectRaw('count(*)')->whereColumn('user_id', 'users.id'), 'runs_count')
            ->selectSub(DB::table('personal_vocabulary')->selectRaw('count(*)')->whereColumn('user_id', 'users.id'), 'words_count')
            ->orderBy('practice_retention_since')->orderBy('id')->paginate(self::PAGE_SIZE)->withQueryString();
    }

    public function reset(array $selected): int
    {
        return DB::transaction(function () use ($selected): int {
            $ids = $this->candidates()->whereIn('id', $selected)->orderBy('id')->lockForUpdate()->pluck('id');
            if ($ids->isEmpty()) {
                return 0;
            }

            foreach (self::OWNED_TABLES as $table => $owner) {
                DB::table($table)->whereIn($owner, $ids)->delete();
            }
            DB::table('users')->whereIn('id', $ids)->increment('practice_reset_version', 1, ['word_exercise_dictionary' => 'personal']);

            return $ids->count();
        }, 3);
    }
}
