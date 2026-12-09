<?php

namespace App\Http\Controllers\App;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Services\App\GrammarService;
use App\Support\InertiaSeoMeta;

class GrammarController extends Controller
{
    public function index(GrammarService $grammarService)
    {
        $authUser = Helper::getUserData();
        $grammars = $grammarService->getTitles();

        return InertiaSeoMeta::render('Grammar/Grammar', [
            'authUser' => $authUser,
            'menu' => $grammars,
        ]);
    }

    public function show(int $id, GrammarService $grammarService)
    {
        $authUser = Helper::getUserData();
        $grammars = $grammarService->getTitles();
        $grammarContent = $grammarService->getById($id);

        return InertiaSeoMeta::render('Grammar/GrammarShow', [
            'authUser' => $authUser,
            'menu' => $grammars,
            'grammarContent' => $grammarContent->only(['id', 'title', 'description', 'content']),
            'exercises' => $grammarContent->practice_rules ?? [],
        ]);
    }
}
