<?php

use App\Http\Controllers\Admin\DailySession\ContentController;
use App\Http\Controllers\Admin\DailySession\DialogueRecordingController;
use App\Http\Controllers\Admin\DailySession\EditorController;
use App\Http\Controllers\Admin\DailySession\PracticeRetentionController;
use App\Http\Controllers\Admin\DailySession\PronunciationController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/daily-practice')->name('admin.daily-practice.')->middleware(['auth', 'verified', 'is-admin', 'throttle:120,1'])->group(function (): void {
    Route::post('sessions/{version}/save', [\App\Http\Controllers\Admin\DailySession\MaintenanceController::class, 'save'])->whereNumber('version');
    Route::post('manage/{kind}/{id}/delete', [\App\Http\Controllers\Admin\DailySession\MaintenanceController::class, 'delete'])->whereIn('kind', ['sessions','units','levels','curricula']);
    Route::get('/', [EditorController::class, 'index'])->name('index');
    Route::get('session-token', [EditorController::class, 'sessionToken'])->name('session-token');
    Route::post('sessions/{session}/rename', [EditorController::class, 'renameSession'])->whereNumber('session')->name('sessions.rename');
    Route::post('sessions/{session}/dialogue', [EditorController::class, 'saveDialogue'])->whereNumber('session')->name('sessions.dialogue');
    Route::post('sessions/{session}/dialogue/media', [EditorController::class, 'storeMedia'])->whereNumber('session')->name('sessions.dialogue.media');
    Route::post('sessions/{session}/dialogue/text', [EditorController::class, 'saveDialogueText'])->whereNumber('session');
    Route::post('sessions/{session}/dialogue/remove-audio', [EditorController::class, 'removeAudio'])->whereNumber('session');
    Route::post('imports/dialogues/remove-audio', [EditorController::class, 'removeAllAudio']);
    Route::post('units/{unit}/rename', [EditorController::class, 'renameUnit'])->whereNumber('unit')->name('units.rename');
    Route::post('units/{unit}/background', [EditorController::class, 'uploadUnitBackground'])
        ->whereNumber('unit')->name('units.background');
    Route::get('pronunciation', [PronunciationController::class, 'index'])->name('pronunciation.index');
    if (app()->environment('local')) {
        Route::post('imports/dialogues/generate', [DialogueRecordingController::class, 'startBulk']);
        Route::post('imports/dialogues/status', [DialogueRecordingController::class, 'bulkStatus']);
        Route::post('imports/dialogues/stop', [DialogueRecordingController::class, 'stopBulk']);
        Route::get('imports/dialogues/archive', [EditorController::class, 'exportDialogueArchive'])->name('imports.dialogues.archive');
        Route::controller(\App\Http\Controllers\Admin\DailySession\DialogueRecordingController::class)
            ->prefix('sessions/{session}/dialogue')->whereNumber('session')->group(function (): void {
                Route::post('generate', 'generate');
                Route::post('status', 'status');
            });
        Route::controller(PronunciationController::class)
            ->prefix('pronunciation')->name('pronunciation.')->group(function (): void {
                Route::post('generate', 'generate')->name('generate');
                Route::post('stop', 'stop')->name('stop');
                Route::post('remove-recordings', 'removeRecordings')->name('remove-recordings');
                Route::match(['get', 'post'], 'status', 'status')->name('status');
            });
    }
    Route::get('catalog', [EditorController::class, 'catalog'])->name('catalog');
    Route::get('reports', [EditorController::class, 'reports'])->name('reports');
    Route::get('retention', [PracticeRetentionController::class, 'index'])->name('retention');
    Route::post('retention/reset', [PracticeRetentionController::class, 'reset'])->name('retention.reset');
    Route::post('reports', [EditorController::class, 'storeReport'])->name('reports.store');
    Route::post('reports/{report}', [EditorController::class, 'updateReport'])->whereNumber('report')->name('reports.update');
    Route::post('reports/{report}/delete', [EditorController::class, 'deleteReport'])->whereNumber('report')->name('reports.delete');
    Route::get('media', [EditorController::class, 'media'])->name('media');
    Route::post('media', [EditorController::class, 'storeMedia'])->name('media.store');
    Route::post('media/{media}/approve', [EditorController::class, 'approveMedia'])->whereUuid('media')->name('media.approve');
    Route::get('media/{media}/file', [EditorController::class, 'mediaFile'])->whereUuid('media')->name('media.file');
    Route::get('sessions/{version}', [EditorController::class, 'show'])->whereNumber('version')->name('versions.show');
    Route::get('sessions/{version}/preview', [EditorController::class, 'preview'])->whereNumber('version')->name('versions.preview');
    Route::get('versions/{version}/{action?}', [EditorController::class, 'legacyLesson'])
        ->whereNumber('version')->whereIn('action', ['preview', 'export']);
    Route::get('imports', [EditorController::class, 'imports'])->name('imports');
    Route::post('imports/dialogues/{session}', [EditorController::class, 'importDialogue'])->whereNumber('session')->name('imports.dialogue');
    Route::post('imports/bulk', [ContentController::class, 'bulk'])->middleware('throttle:60,1,practice-bulk-import')->name('imports.bulk');
    Route::post('imports/preview', [ContentController::class, 'preview'])->middleware('throttle:6,1,practice-import')->name('imports.preview');
    Route::post('imports/{batch}/commit', [ContentController::class, 'commit'])->whereUuid('batch')->name('imports.commit');
    Route::get('imports/{batch}/export', [ContentController::class, 'exportBatch'])->whereUuid('batch')->name('imports.export');
    Route::get('sessions/{version}/export', [ContentController::class, 'exportVersion'])->whereNumber('version')->name('versions.export');
    Route::post('sessions/{version}/review', [ContentController::class, 'reviewVersion'])->whereNumber('version')->name('versions.review');
    Route::post('sessions/{version}/publish', [ContentController::class, 'publishVersion'])->whereNumber('version')->name('versions.publish');
    Route::post('sessions/{version}/archive', [ContentController::class, 'archiveVersion'])->whereNumber('version')->name('versions.archive');
    Route::post('sessions/publish', [ContentController::class, 'publishMany'])->name('versions.publish-many');
    Route::post('sessions/archive', [ContentController::class, 'archiveSessions'])->name('sessions.archive');
    Route::get('catalog/{revision}/export', [ContentController::class, 'exportCatalog'])->whereNumber('revision')->name('catalog.export');
    Route::get('curricula/{curriculum}/export', [ContentController::class, 'exportCurriculum'])->whereNumber('curriculum')->name('curricula.export');
    Route::get('catalog/{revision}/diff', [ContentController::class, 'diff'])->whereNumber('revision')->name('catalog.diff');
    Route::post('catalog/{revision}/review', [ContentController::class, 'reviewCatalog'])->whereNumber('revision')->name('catalog.review');
    Route::post('catalog/{revision}/publish', [ContentController::class, 'publishCatalog'])->whereNumber('revision')->name('catalog.publish');
    Route::post('curricula/{curriculum}/review', [ContentController::class, 'reviewCurriculum'])->whereNumber('curriculum')->name('curricula.review');
    Route::post('curricula/{curriculum}/publish', [ContentController::class, 'publishCurriculum'])->whereNumber('curriculum')->name('curricula.publish');
    Route::post('curricula/{curriculum}/archive', [ContentController::class, 'archiveCurriculum'])->whereNumber('curriculum')->name('curricula.archive');
    Route::post('sessions/status', [ContentController::class, 'changeStatus'])->name('versions.status');
    Route::post('catalog/{kind}/{id}/visibility', [ContentController::class, 'setCatalogVisibility'])
        ->whereIn('kind', ['levels', 'units'])->whereNumber('id')->name('catalog.visibility');
    Route::post('catalog/{revision}/publish-direct', [ContentController::class, 'publishCatalogDirect'])->whereNumber('revision')->name('catalog.publish-direct');
    Route::post('curricula/{curriculum}/publish-direct', [ContentController::class, 'publishCurriculumDirect'])->whereNumber('curriculum')->name('curricula.publish-direct');
    Route::get('schema', [ContentController::class, 'schema'])->name('schema');
    Route::get('templates/{template}', [ContentController::class, 'template'])->whereIn('template', ['pre-a1-u01', 'pre-a1-u01-v2', 'task-types'])->name('templates');
});
