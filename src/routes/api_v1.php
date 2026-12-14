<?php
use App\Http\Controllers\Api\V1\FallingTranslationsController;
use Illuminate\Support\Facades\Route;

Route::get('daily-postcards/{day}', \App\Http\Controllers\Api\V1\DailyPostcardController::class)
    ->where('day', '[0-9]{2}-[0-9]{2}')->name('postcards.show');

if (app()->environment('local')) {
    Route::post('local/lesson-dialogues/{session}/{take}', [\App\Http\Controllers\Admin\DailySession\DialogueRecordingController::class, 'receive'])
        ->whereNumber('session')->whereUuid('take')->middleware('signed:relative')->name('local.dialogues.receive');
}

Route::get('games/falling-translations/questions', FallingTranslationsController::class)
    ->middleware('throttle:20,1,falling-questions');
