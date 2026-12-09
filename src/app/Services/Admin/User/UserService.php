<?php

namespace App\Services\Admin\User;

use App\Models\User\Rang;
use App\Models\User\User;
use Illuminate\Support\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserService
{
    const USER_PAGINATE = 40;

    /**
     * @param $paginate
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getUsersPagination($paginate, array $filters = []): LengthAwarePaginator
    {
        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';
        $search = $filters['search'] ?? null;

        $allowedSorts = [
            'avatar',
            'name',
            'email',
            'rang',
            'email_verified_at',
            'created_at',
        ];

        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'created_at';
        }

        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'desc';
        }

        $users = User::query()
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.email_verified_at',
                'users.created_at',
                'users.rang_id',
                'users.banned_at',
                'users.avatar',
            ])
            ->with(['rang'])
            ->leftJoin('rangs', 'rangs.id', '=', 'users.rang_id')
            ->when($search !== null && $search !== '', function ($query) use ($search) {
                $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->whereRaw("(users.name LIKE ? ESCAPE '!' OR users.email LIKE ? ESCAPE '!')", [$pattern, $pattern]);
            })
            ->when(($filters['status'] ?? '') === 'blocked', fn ($query) => $query->where(fn ($q) =>
                $q->whereNotNull('users.banned_at')->orWhere('rangs.alias', User::LEGACY_BANNED_RANK)))
            ->when(($filters['status'] ?? '') === 'active', fn ($query) => $query->whereNull('users.banned_at')
                ->where(fn ($q) => $q->whereNull('rangs.alias')->orWhere('rangs.alias', '!=', User::LEGACY_BANNED_RANK)))
            ->when($sort === 'rang', function ($query) use ($direction) {
                $query->orderBy('rangs.title', $direction);
            }, function ($query) use ($sort, $direction) {
                $query->orderBy("users.{$sort}", $direction);
            })
            ->orderBy('users.id', $direction)
            ->paginate($paginate);

        return $users;
    }

    public function getUser(int $userId): User
    {
        return User::query()
            ->with([
                'gender',
                'rang',
                'infos',
                'config.email',
                'config.facebook',
                'config.twitter',
                'config.vk',
                'config.odnoklassniki',
                'config.telegram',
                'config.viber',
                'config.instagram',
                'config.youtube',
                'config.info',
                'config.sex',
            ])
            ->findOrFail($userId);
    }

    public function ban(int $userId, bool $ban): User
    {
        return DB::transaction(function () use ($userId, $ban) {
            $user = User::with('rang')->lockForUpdate()->findOrFail($userId);
            if ($user->is_ban !== $ban) {
                if (! $ban && $user->rang?->alias === User::LEGACY_BANNED_RANK) {
                    // Older bans overwrote the original rank.
                    $user->rang()->associate(Rang::where('alias', 'polzovatel')->firstOrFail());
                }
                $user->banned_at = $ban ? now() : null;
                $user->session_version++;
                $user->setRememberToken(Str::random(60));
                $user->save();
            }

            return $this->getUser($userId);
        });
    }

    public function toggleEmailVerification(int $userId, bool $verified): User
    {
        $user = User::query()->findOrFail($userId);
        $user->email_verified_at = $verified ? Carbon::now() : null;
        $user->save();

        return $this->getUser($user->id);
    }
}
