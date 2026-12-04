<?php
use Illuminate\Support\Facades\Route;

Route::get('daily-postcards/{day}', \App\Http\Controllers\Api\V1\DailyPostcardController::class)
    ->where('day', '[0-9]{2}-[0-9]{2}')->name('postcards.show');

if (app()->environment('local')) {
    Route::post('local/lesson-dialogues/{session}/{take}', [\App\Http\Controllers\Admin\DailySession\DialogueRecordingController::class, 'receive'])
        ->whereNumber('session')->whereUuid('take')->middleware('signed:relative')->name('local.dialogues.receive');
}


use App\Http\Controllers\Api\V1\FallingTranslationsController;

Route::prefix('games/falling-translations')->middleware(['web', 'auth'])->group(function () {
    Route::post('sessions', [FallingTranslationsController::class, 'start'])->middleware('throttle:20,1');
    Route::post('sessions/{session}/next', [FallingTranslationsController::class, 'next'])->middleware('throttle:120,1');
    Route::post('sessions/{session}/answer', [FallingTranslationsController::class, 'answer'])->middleware('throttle:120,1');
    Route::post('sessions/{session}/finish', [FallingTranslationsController::class, 'finish'])->middleware('throttle:20,1');
});
