<?php

namespace App\Filters;

use App\Helpers\Helper;
use Illuminate\Database\Eloquent\Builder;

class WordFilters extends Filter
{
    public function apply(Builder $builder): Builder
    {
        $text = $this->request->input('text');
        if (!is_string($text) || trim($text) === '') {
            return $builder;
        }

        $text = trim($text);
        $column = Helper::isLatin($text) ? 'word' : 'translation';
        $pattern = strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']);

        return $builder
            ->whereRaw("$column LIKE ? ESCAPE '!'", ['%'.$pattern.'%'])
            ->orderByRaw("CASE WHEN $column = ? THEN 0 WHEN $column LIKE ? ESCAPE '!' THEN 1 ELSE 2 END", [$text, $pattern.'%']);
    }
}
