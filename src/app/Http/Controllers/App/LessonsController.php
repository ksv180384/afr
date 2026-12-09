<?php

namespace App\Http\Controllers\App;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Services\App\LessonService;
use App\Support\InertiaSeoMeta;

class LessonsController extends Controller
{
    public function index(LessonService $lessonService)
    {
        $authUser = Helper::getUserData();
        $lessons = $lessonService->getTitlesList();

        return InertiaSeoMeta::render('Lessons/Lessons', [
            'authUser' => $authUser,
            'menu' => $lessons,
        ]);
    }

    public function show(int $id, LessonService $lessonService)
    {
        $authUser = Helper::getUserData();
        $lessons = $lessonService->getTitlesList();
        $lesson = $lessonService->getById($id);

        return InertiaSeoMeta::render('Lessons/LessonShow', [
            'authUser' => $authUser,
            'menu' => $lessons,
            'lessonContent' => $lesson,
        ]);
    }
}
