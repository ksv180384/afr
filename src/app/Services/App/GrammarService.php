<?php

namespace App\Services\App;

use App\Models\Grammar;

class GrammarService
{
    public function getTitles()
    {
        return Grammar::all(['id', 'title']);
    }

    public function getById(int $id): Grammar
    {
        return Grammar::findOrFail($id, ['id', 'title', 'description', 'content', 'practice_rules']);
    }
}
