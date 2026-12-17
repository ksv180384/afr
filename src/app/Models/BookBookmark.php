<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BookBookmark extends Model
{
    protected $casts = [
        'chapter_number' => 'integer',
        'position_ms' => 'integer',
        'revision' => 'integer',
        'sequence' => 'integer',
    ];

    public function state(): array
    {
        return [
            'revision' => $this->revision,
            'position' => $this->chapter_number === null ? null : [
                'number' => $this->chapter_number,
                'ms' => $this->position_ms,
            ],
        ];
    }

    public static function forReader(int $userId): array
    {
        return self::where('user_id', $userId)->get()
            ->mapWithKeys(fn (self $bookmark) => [$bookmark->slug => $bookmark->state()])->all();
    }
}
