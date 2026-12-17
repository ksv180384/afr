<?php

use App\Http\Controllers\App\User\ProfileController;
use App\Http\Controllers\App\BookController;
use App\Http\Controllers\App\BookBookmarkController;
use App\Http\Controllers\Admin\BookEditorController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Route::get('/welcome', function () {
//    return Inertia::render('Welcome', [
//        'canLogin' => Route::has('login'),
//        'canRegister' => Route::has('register'),
//        'laravelVersion' => Application::VERSION,
//        'phpVersion' => PHP_VERSION,
//    ]);
// });

// Route::get('/create-storage-link', function() {
//    if (!file_exists(public_path('storage'))) {
//        Artisan::call('storage:link');
//        return response()->json([
//            'message' => 'Storage link created successfully'
//        ]);
//    }
//
//    return response()->json([
//        'message' => 'Уже есть'
//    ]);
// }); // Защитите роут если нужно

// Route::get('/clear-cache', function() {
//    Artisan::call('view:clear');
//    Artisan::call('config:clear');
//    Artisan::call('cache:clear');
//    Artisan::call('route:clear');
//    Artisan::call('package:discover');
//    return response()->json([
//        'message' => 'Clear cache successfully'
//    ]);
// });

// Pages menu
Route::controller(BookController::class)->prefix('books')->name('books.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::middleware(['auth', 'throttle:90,1,book-bookmarks'])->group(function () {
        Route::get('bookmarks', [BookBookmarkController::class, 'index'])->name('bookmarks');
        Route::match(['put', 'delete'], '{slug}/bookmark', [BookBookmarkController::class, 'update'])
            ->where('slug', '[a-z0-9][a-z0-9-]{0,99}')->name('bookmark');
    });
    Route::get('{slug}/{number}', 'read')->where(['slug' => '[a-z0-9-]+', 'number' => '[1-9][0-9]{0,3}'])->name('read');
    Route::get('{slug}/{number}/audio', 'audio')->where(['slug' => '[a-z0-9-]+', 'number' => '[1-9][0-9]{0,3}'])->name('audio');
});
Route::get('/', [\App\Http\Controllers\App\IndexController::class, 'index'])->name('index');
Route::get('/grammar', [\App\Http\Controllers\App\GrammarController::class, 'index'])->name('grammar');
Route::get('/grammar/item/{id}', [\App\Http\Controllers\App\GrammarController::class, 'show'])->name('grammar.show');
Route::post('/feedback', [\App\Http\Controllers\App\FeedbackController::class, 'store'])
    ->middleware(['auth', 'throttle:5,1,feedback'])->name('feedback.store');
Route::post('/karaoke-upload-log', [\App\Http\Controllers\App\KaraokeUploadLogController::class, 'store'])->middleware('auth')->name('karaoke-upload-log');
Route::post('/karaoke-upload-log/{log}/file', [\App\Http\Controllers\App\KaraokeUploadLogController::class, 'upload'])->middleware('auth')->name('karaoke-upload-log.file');
Route::get('/dictionary', [\App\Http\Controllers\App\DictionaryController::class, 'index'])->name('dictionary');
Route::get('/dictionary/word/{id}', [\App\Http\Controllers\App\DictionaryController::class, 'show'])->whereNumber('id')->name('dictionary.show');
Route::get('/games', [\App\Http\Controllers\App\GamesController::class, 'index'])->name('games');
Route::get('/games/falling-translations', [\App\Http\Controllers\App\GamesController::class, 'fallingTranslations'])->name('games.falling-translations');
Route::get('/info/terms-user', [\App\Http\Controllers\App\Info\InfoController::class, 'show'])->defaults('document', 'terms')->name('info.terms-user');
Route::post('/cookie-preferences', \App\Http\Controllers\App\Info\CookiePreferencesController::class)
    ->name('info.cookie-preferences');
Route::get('/privacy-policy', [\App\Http\Controllers\App\Info\InfoController::class, 'show'])->defaults('document', 'privacy')->name('info.privacy-policy');
Route::get('/personal-data-consent', [\App\Http\Controllers\App\Info\InfoController::class, 'show'])->defaults('document', 'consent')->name('info.personal-data-consent');

Route::get('/sitemap.xml', \App\Http\Controllers\App\SitemapController::class)->name('sitemap');

// Search
Route::post('/search', [\App\Http\Controllers\App\SearchController::class, 'searchAll']);

// Search song
Route::get('song/search-by-artist-and-title', [\App\Http\Controllers\App\Song\SongController::class, 'searchByArtistAndTitle']);
Route::get('song/search-hints', [\App\Http\Controllers\App\Song\SongController::class, 'searchHints']);
Route::get('song/show/{id}', [\App\Http\Controllers\App\Song\SongController::class, 'show'])->name('song.show');

// Search  word
Route::get('word/learning-write', [\App\Http\Controllers\App\Word\WordController::class, 'exercise'])->defaults('mode', 'writing');
Route::get('word/test-yourself', [\App\Http\Controllers\App\Word\WordController::class, 'exercise'])->defaults('mode', 'listening');
Route::put('word/exercise-dictionary', [\App\Http\Controllers\App\Word\WordController::class, 'updateExerciseDictionary'])->middleware('auth');
Route::get('word/search', [\App\Http\Controllers\App\Word\WordController::class, 'redirectToDictionary']);

// Post
Route::get('/post/show/{id}', [\App\Http\Controllers\App\PostController::class, 'show'])->whereNumber('id')->name('post.show');
Route::post('/post/{id}/view', [\App\Http\Controllers\App\PostController::class, 'anonymousView'])->whereNumber('id')->name('post.view');
Route::get('/post/{id}/content', [\App\Http\Controllers\App\PostController::class, 'content'])->whereNumber('id')->name('post.content');
Route::get('/post/{id}/images', [\App\Http\Controllers\App\PostController::class, 'images'])->whereNumber('id')->name('post.images');

// widgets (используется в мобильной версии)
Route::get('/widget/learning-write', [\App\Http\Controllers\App\Widget\WidgetController::class, 'learningWrite'])->name('widget.learning-write');
Route::get('/widget/check-yourself', [\App\Http\Controllers\App\Widget\WidgetController::class, 'checkYourself'])->name('widget.check-yourself');

// Route::get('/dashboard', function () {
//    return Inertia::render('Dashboard');
// })->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    // User
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('profile/avatar-upload', [ProfileController::class, 'uploadAvatar']);
    Route::post('profile/avatar-remove', [ProfileController::class, 'removeAvatar']);
    Route::get('/user/posts', [\App\Http\Controllers\App\User\UserPostController::class, 'index'])->name('user.posts');
    Route::get('/user/post/edit/{id}', [\App\Http\Controllers\App\User\UserPostController::class, 'edit'])->whereNumber('id')->name('user.post.edit');
    Route::post('/user/post/update/{id}', [\App\Http\Controllers\App\User\UserPostController::class, 'update'])->middleware('throttle:post-write')->whereNumber('id')->name('user.post.update');

    // Post
    Route::get('/post/create', [\App\Http\Controllers\App\PostController::class, 'create'])->name('post.create');
    Route::post('/post/preview', [\App\Http\Controllers\App\PostController::class, 'preview'])->middleware('throttle:30,1,post-preview')->name('post.preview');
    Route::post('/post/store', [\App\Http\Controllers\App\PostController::class, 'store'])->middleware('throttle:post-write')->name('post.store');
    Route::get('/post/edit/{id}', [\App\Http\Controllers\App\PostController::class, 'edit'])->whereNumber('id')->name('post.edit');
    Route::post('/post/update/{id}', [\App\Http\Controllers\App\PostController::class, 'update'])->middleware('throttle:post-write')->whereNumber('id')->name('post.update');
    Route::post('/post-comment/store', [\App\Http\Controllers\App\PostCommentController::class, 'store'])->name('post-comment.store');

});

// Admin
Route::middleware(['auth', 'verified', 'is-admin'])->group(function () {
    Route::controller(BookEditorController::class)->prefix('admin/books')->group(function () {
        Route::get('/', 'index')->name('admin.books');
        Route::get('chapter', 'chapter');
        Route::post('save', 'save');
        Route::get('audio/{take}', 'audio')->where('take', '[a-f0-9]{64}');
        Route::get('export', 'export');
        Route::post('import', 'import');
        if (app()->environment('local')) {
            Route::post('generate', 'generate');
        }
    });
    Route::get('/admin', [\App\Http\Controllers\Admin\IndexController::class, 'index'])->name('admin.index');
    Route::get('/admin/feedback', [\App\Http\Controllers\Admin\FeedbackController::class, 'index'])->name('admin.feedback');
    Route::post('/admin/feedback/{feedback}/read', [\App\Http\Controllers\Admin\FeedbackController::class, 'updateReadStatus'])
        ->whereNumber('feedback')->name('admin.feedback.read');

    Route::controller(\App\Http\Controllers\Admin\DailyPostcardController::class)
        ->prefix('admin/daily-postcards')->name('admin.daily-postcards.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/import', 'import')->name('import');
            Route::get('/export', 'export')->name('export');
        });

    Route::controller(\App\Http\Controllers\Admin\NewYearWishController::class)
        ->prefix('admin/new-year-wishes')->name('admin.new-year-wishes.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
        });

    Route::controller(\App\Http\Controllers\Admin\System\ThemeController::class)
        ->prefix('admin/themes')->name('admin.themes.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/active', 'activate')->name('activate');
            Route::put('/{id}', 'update')->whereUuid('id')->name('update');
            Route::delete('/{id}', 'destroy')->whereUuid('id')->name('destroy');
        });

    Route::get('/admin/migrations', [\App\Http\Controllers\Admin\System\MigrationController::class, 'index'])->name('admin.migrations');
    Route::post('/admin/migrations/run', [\App\Http\Controllers\Admin\System\MigrationController::class, 'run'])->name('admin.migrations.run');
    Route::get('/admin/phpinfo', \App\Http\Controllers\Admin\System\PhpInfoController::class)->name('admin.phpinfo');

    // Post
    Route::get('/admin/posts', [\App\Http\Controllers\Admin\Post\PostController::class, 'index'])->name('admin.posts');
    Route::post('/admin/post/update-status/{id}', [\App\Http\Controllers\Admin\Post\PostController::class, 'updateStatus'])->name('admin.post.update-status');

    Route::controller(\App\Http\Controllers\Admin\Post\PostTagController::class)
        ->prefix('admin/post-tags')->name('admin.post-tags.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{tag}', 'update')->whereNumber('tag')->name('update');
            Route::delete('/{tag}', 'destroy')->whereNumber('tag')->name('destroy');
        });

    // Post status
    Route::get('/admin/post-statuses', [\App\Http\Controllers\Admin\Post\PostStatusController::class, 'index'])->name('admin.posts-statuses');
    Route::get('/admin/post-status/create', [\App\Http\Controllers\Admin\Post\PostStatusController::class, 'create'])->name('admin.post-status.create');
    Route::post('/admin/post-status/store', [\App\Http\Controllers\Admin\Post\PostStatusController::class, 'store'])->name('admin.post-status.store');
    Route::get('/admin/post-status/edit/{id}', [\App\Http\Controllers\Admin\Post\PostStatusController::class, 'edit'])->name('admin.post-status.edit');
    Route::post('/admin/post-status/update/{id}', [\App\Http\Controllers\Admin\Post\PostStatusController::class, 'update'])->name('admin.post-status.update');
    Route::post('/admin/post-status/delete/{id}', [\App\Http\Controllers\Admin\Post\PostStatusController::class, 'delete'])->name('admin.post-status.delete');

    // Post comment
    Route::get('/admin/posts-comments', [\App\Http\Controllers\Admin\PostComment\PostCommentController::class, 'index'])->name('admin.posts-comments');
    Route::post('/admin/post-comment/toggle-show/{id}', [\App\Http\Controllers\Admin\PostComment\PostCommentController::class, 'toggleShow'])->name('admin.posts-comment.toggle-show');

    // Transcription
    Route::get('/admin/transcription', [\App\Http\Controllers\Admin\Transcription\TranscriptionController::class, 'index'])->name('admin.transcription');
    Route::post('/admin/transcription/train', [\App\Http\Controllers\Admin\Transcription\TranscriptionController::class, 'train'])->name('admin.transcription.train');
    Route::post('admin/transcription/transcribe', [\App\Http\Controllers\Admin\Transcription\TranscriptionController::class, 'transcribe'])->name('admin.transcription.transcribe');

    // Proverbs
    Route::get('/admin/proverbs', [\App\Http\Controllers\Admin\Proverb\ProverbController::class, 'index'])->name('admin.proverbs');
    Route::get('/admin/proverb/create', [\App\Http\Controllers\Admin\Proverb\ProverbController::class, 'create'])->name('admin.proverb.create');
    Route::post('/admin/proverb/store', [\App\Http\Controllers\Admin\Proverb\ProverbController::class, 'store'])->name('admin.proverb.store');
    Route::get('/admin/proverb/edit/{id}', [\App\Http\Controllers\Admin\Proverb\ProverbController::class, 'edit'])->name('admin.proverb.edit');
    Route::post('/admin/proverb/update/{id}', [\App\Http\Controllers\Admin\Proverb\ProverbController::class, 'update'])->name('admin.proverb.update');
    //    Route::post('/admin/proverb/delete/{id}', [\App\Http\Controllers\Admin\Proverb\ProverbController::class, 'delete'])->name('admin.proverb.delete');

    Route::get('/admin/songs', [\App\Http\Controllers\Admin\Song\SongController::class, 'index'])->name('admin.songs');
    Route::get('/admin/song/create', [\App\Http\Controllers\Admin\Song\SongController::class, 'create'])->name('admin.song.create');
    Route::post('/admin/song/store', [\App\Http\Controllers\Admin\Song\SongController::class, 'store'])->name('admin.song.store');
    Route::get('/admin/song/edit/{id}', [\App\Http\Controllers\Admin\Song\SongController::class, 'edit'])->name('admin.song.edit');
    Route::post('/admin/song/update/{id}', [\App\Http\Controllers\Admin\Song\SongController::class, 'update'])->name('admin.song.update');
    //    Route::post('/admin/song/delete/{id}', [\App\Http\Controllers\Admin\Song\SongController::class, 'delete'])->name('admin.song.delete');

    // Artists
    Route::get('/admin/artists', [\App\Http\Controllers\Admin\Artist\ArtistController::class, 'index'])->name('admin.artists');
    Route::get('/admin/artists/edit/{id}', [\App\Http\Controllers\Admin\Artist\ArtistController::class, 'edit'])->name('admin.artists.edit');
    Route::post('/admin/artists/update/{id}', [\App\Http\Controllers\Admin\Artist\ArtistController::class, 'update'])->name('admin.artists.update');
    Route::post('/admin/artist-lineups/update/{id}', [\App\Http\Controllers\Admin\Artist\ArtistController::class, 'updateLineup'])->name('admin.artist-lineups.update');

    // Ненайденные песни
    Route::get('/admin/songs-undiscovered', [\App\Http\Controllers\Admin\Song\SongUndiscoveredController::class, 'index'])->name('admin.songs-undiscovered');

    // dictionary (словарь, слова)
    Route::prefix('admin/dictionary/pronunciation')->name('admin.dictionary.pronunciation.')
        ->controller(\App\Http\Controllers\Admin\DailySession\PronunciationController::class)
        ->middleware('throttle:120,1')->group(function () {
            Route::get('/', 'index')->name('index');
            if (app()->environment('local')) {
                Route::post('generate/{word?}', 'generate')->whereNumber('word')->name('generate');
                Route::get('status/{word?}', 'status')->whereNumber('word')->name('status');
            }
        });
    Route::get('/admin/dictionary/search', [\App\Http\Controllers\Admin\Dictionary\DictionaryController::class, 'search'])->name('admin.dictionary.search');
    Route::get('/admin/dictionary', [\App\Http\Controllers\Admin\Dictionary\DictionaryController::class, 'index'])->name('admin.dictionary');
    Route::get('/admin/dictionary/create', [\App\Http\Controllers\Admin\Dictionary\DictionaryController::class, 'create'])->name('admin.dictionary.create');
    Route::post('/admin/dictionary/store', [\App\Http\Controllers\Admin\Dictionary\DictionaryController::class, 'store'])->name('admin.dictionary.store');
    Route::get('/admin/dictionary/edit/{id}', [\App\Http\Controllers\Admin\Dictionary\DictionaryController::class, 'edit'])->name('admin.dictionary.edit');
    Route::post('/admin/dictionary/update/{id}', [\App\Http\Controllers\Admin\Dictionary\DictionaryController::class, 'update'])->name('admin.dictionary.update');
    Route::post('/admin/dictionary/delete/{id}', [\App\Http\Controllers\Admin\Dictionary\DictionaryController::class, 'delete'])->name('admin.dictionary.delete');

    // lessons
    Route::get('/admin/lessons', [\App\Http\Controllers\Admin\Lesson\LessonController::class, 'index'])->name('admin.lessons');
    Route::get('/admin/lessons/create', [\App\Http\Controllers\Admin\Lesson\LessonController::class, 'create'])->name('admin.lessons.create');
    Route::post('/admin/lessons/store', [\App\Http\Controllers\Admin\Lesson\LessonController::class, 'store'])->name('admin.lessons.store');
    Route::get('/admin/lessons/edit/{id}', [\App\Http\Controllers\Admin\Lesson\LessonController::class, 'edit'])->name('admin.lessons.edit');
    Route::post('/admin/lessons/update/{id}', [\App\Http\Controllers\Admin\Lesson\LessonController::class, 'update'])->name('admin.lessons.update');
    Route::post('/admin/lessons/delete/{id}', [\App\Http\Controllers\Admin\Lesson\LessonController::class, 'delete'])->name('admin.lessons.delete');

    // grammars
    Route::get('/admin/grammars', [\App\Http\Controllers\Admin\Grammar\GrammarController::class, 'index'])->name('admin.grammars');
    Route::get('/admin/grammars/create', [\App\Http\Controllers\Admin\Grammar\GrammarController::class, 'create'])->name('admin.grammars.create');
    Route::post('/admin/grammars/store', [\App\Http\Controllers\Admin\Grammar\GrammarController::class, 'store'])->name('admin.grammars.store');
    Route::get('/admin/grammars/edit/{id}', [\App\Http\Controllers\Admin\Grammar\GrammarController::class, 'edit'])->name('admin.grammars.edit');
    Route::post('/admin/grammars/update/{id}', [\App\Http\Controllers\Admin\Grammar\GrammarController::class, 'update'])->name('admin.grammars.update');
    Route::put('/admin/grammars/{grammar}/exercises', [\App\Http\Controllers\Admin\Grammar\GrammarController::class, 'updateExercises'])->name('admin.grammars.exercises.update');
    Route::post('/admin/grammars/delete/{id}', [\App\Http\Controllers\Admin\Grammar\GrammarController::class, 'delete'])->name('admin.grammars.delete');

    // users
    Route::get('/admin/users', [\App\Http\Controllers\Admin\User\UserController::class, 'index'])->name('admin.users');
    Route::get('/admin/user/show/{id}', [\App\Http\Controllers\Admin\User\UserController::class, 'show'])->name('admin.user.show');
    Route::post('/admin/user/ban', [\App\Http\Controllers\Admin\User\UserController::class, 'ban'])->name('admin.users.ban');
    Route::post('/admin/user/toggle-email-verification', [\App\Http\Controllers\Admin\User\UserController::class, 'toggleEmailVerification'])->name('admin.users.toggle-email-verification');

    // referers
    Route::get('/admin/referers', [\App\Http\Controllers\Admin\UserReferer\UserRefererController::class, 'index'])->name('admin.referers');

    // songs comments
    Route::get('/admin/songs-comments', [\App\Http\Controllers\Admin\SongComment\SongCommentController::class, 'index'])->name('admin.songs-comments');
    Route::post('/admin/songs-comment/toggle-show/{id}', [\App\Http\Controllers\Admin\SongComment\SongCommentController::class, 'toggleShow'])->name('admin.songs-comment.toggle-show');

    // karaoke upload logs
    Route::get('/admin/karaoke-upload-logs', [\App\Http\Controllers\Admin\KaraokeUploadLog\KaraokeUploadLogController::class, 'index'])->name('admin.karaoke-upload-logs');
    Route::get('/admin/karaoke-upload-logs/{log}/file', [\App\Http\Controllers\Admin\KaraokeUploadLog\KaraokeUploadLogController::class, 'showFile'])->name('admin.karaoke-upload-logs.file');
    Route::delete('/admin/karaoke-upload-logs/{log}/file', [\App\Http\Controllers\Admin\KaraokeUploadLog\KaraokeUploadLogController::class, 'deleteFile'])->name('admin.karaoke-upload-logs.file.delete');

});

require __DIR__.'/auth.php';

require __DIR__.'/daily_practice_admin.php';

Route::get('/practice/preview', \App\Http\Controllers\App\PracticePreviewController::class)->name('practice.preview');

require __DIR__.'/daily_practice_account.php';

require __DIR__.'/practice.php';
