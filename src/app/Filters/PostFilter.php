<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;

class PostFilter extends Filter
{
    /**
     * Фильтрация по статусу
     *
     * @param string $value
     * @return Builder
     */
    protected function status(string $value): Builder
    {
        return $this->builder->whereHas('status', fn (Builder $query) => $query->where('alias', $value));
    }
}
