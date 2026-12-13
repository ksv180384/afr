<?php

use App\Models\Learning\LearningContentReport;
use App\Models\Learning\LearningLevel;
use App\Models\Learning\LearningRun;
use App\Models\Learning\LearningSession;
use App\Models\Learning\LearningUnit;
use App\Models\User\Rang;
use App\Models\User\User;
use App\Services\Learning\ContentAccess;
use App\Services\Learning\MediaLibraryService;
use Database\Seeders\Learning\LearningLevelSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(LearningLevelSeeder::class);
    Storage::fake('learning_private');
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->admin = User::factory()->create(['rang_id' => $rank->id]);
});

it('uploads and replaces the topic background for both practice routes', function () {
    config(['daily_practice.enabled' => true]);
    Storage::fake('public');
    LearningLevel::where('code', 'PRE_A1')->update(['published_at' => now('UTC')]);
    $unit = LearningUnit::factory()->create(['published_at' => now('UTC')]);
    $url = route('admin.daily-practice.units.background', $unit->id);
    $headers = ['Accept' => 'application/json'];

    $this->post($url, [], $headers)->assertUnauthorized();
    $this->actingAs(User::factory()->create())->post($url, [], $headers)->assertForbidden();
    $this->actingAs($this->admin)->post($url, ['file' => UploadedFile::fake()->create('background.svg')], $headers)
        ->assertUnprocessable();

    $upload = fn () => $this->post($url, ['file' => UploadedFile::fake()->image('background.png', 1600, 2400)],
        [...$headers, 'Content-Length' => '1000000'])->assertOk()->json('background_url');
    $first = $upload();
    $oldPath = $unit->fresh()->background_path;
    Storage::disk('public')->assertExists($oldPath);

    $replacement = $upload();
    expect($replacement)->not->toBe($first);
    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($unit->fresh()->background_path);
    $this->get('/admin/daily-practice/catalog')->assertInertia(fn (Assert $page) => $page
        ->where('units.0.background_url', $replacement));
    $this->getJson('/daily/api/today')->assertOk()->assertJsonPath('route.topics.0.background_url', $replacement);
    $this->getJson('/daily/api/content')->assertOk()->assertJsonPath('access_outline.0.units.0.background_url', $replacement);
});

it('opens the separate import page only for administrators', function () {
    $this->get('/admin/daily-practice/imports')->assertRedirect('/login');
    $this->actingAs($this->admin)->get('/admin/daily-practice/imports')
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('DailySession/Imports', false));
});

it('filters the lesson table through a partial Inertia request', function () {
    $version = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $this->actingAs($this->admin)->get('/admin/daily-practice?search=Bonjour', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version,
        'X-Inertia-Partial-Component' => 'DailySession/Index',
        'X-Inertia-Partial-Data' => 'versions,paginate,filters',
    ])->assertOk()->assertJsonPath('component', 'DailySession/Index')
        ->assertJsonPath('props.filters.search', 'Bonjour')
        ->assertJsonMissingPath('props.levels')
        ->assertJsonMissingPath('props.authUser');
});

function adminPackage(): array
{
    return json_decode(file_get_contents(resource_path('practice/templates/pre-a1-u01-examples.json')), true);
}

function adminImport($test, ?array $package = null): array
{
    $preview = $test->actingAs($test->admin)->post('/admin/daily-practice/imports/preview',
        ['file' => UploadedFile::fake()->createWithContent('content.json', json_encode($package ?? adminPackage()))],
        ['Accept' => 'application/json'])->assertCreated()->json();
    $receipt = $test->postJson('/admin/daily-practice/imports/'.$preview['batch_id'].'/commit', [
        'token' => $preview['token'], 'file_hash' => $preview['file_hash'],
    ])->assertOk()->json();

    return [$preview, $receipt];
}

function adminWav(): string
{
    $pcm = str_repeat("\0", 16000);

    return 'RIFF'.pack('V', 36 + strlen($pcm)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($pcm)).$pcm;
}

function adminDialogueMp3(): string
{
    return str_repeat("\xff\xf3\x84\xc4".str_repeat("\0", 188), 42);
}

it('saves text without generation, filters text and audio separately and removes recordings while keeping the latest texts', function () {
    config(['daily_practice.enabled' => true]);
    adminImport($this);
    Http::fake();
    [$draft, $recorded] = LearningSession::orderBy('id')->get()->all();
    $base = '/admin/daily-practice';
    $draftUrl = $base.'/sessions/'.$draft->id.'/dialogue';
    $recordedUrl = $base.'/sessions/'.$recorded->id.'/dialogue';
    $this->postJson($draftUrl.'/text', ['text' => 'Salut !', 'expected_revision' => null])->assertOk();
    Http::assertNothingSent();
    $list = fn ($filter) => $this->get($base.'?dialogue='.$filter);
    foreach (['missing_text', 'missing_both'] as $filter) {
        $list($filter)->assertInertia(fn (Assert $p) => $p->has('versions', 1)->where('versions.0.id', $recorded->id)
            ->where('versions.0.has_dialogue_text', false)->where('versions.0.has_dialogue_audio', false));
    }
    $list('missing_audio')->assertInertia(fn (Assert $p) => $p->has('versions', 2));
    $upload = fn ($lesson) => $this->post($base.'/imports/dialogues/'.$lesson->id, [
        'code' => $lesson->external_id, 'text' => 'Bonjour', 'expected_revision' => null, 'word_starts_ms' => '[50]',
        'file' => UploadedFile::fake()->createWithContent('clip.mp3', adminDialogueMp3()),
    ], ['Accept' => 'application/json'])->assertCreated()->json('revision');
    $revision = $upload($recorded);
    $asset = $recorded->fresh()->dialogue->media;
    expect($asset->mime_type)->toBe('audio/mpeg')->and($asset->duration_ms)->toBe(1008);
    $file = route('admin.daily-practice.media.file', $asset);
    $this->get($file)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
    $download = $this->get($file.'?download=1')->assertOk()->streamedContent();
    expect($download)->toStartWith("ID3\x03")->toContain('afr.dialogue')->toEndWith(adminDialogueMp3());
    $recorded->levelDefinition()->update(['published_at' => now()]);
    $recorded->unit()->update(['published_at' => now()]);
    $recorded->update(['status' => 'published', 'published_at' => now()]);
    auth()->logout();
    $public = route('daily.content.dialogue', $recorded->external_id, false);
    $player = $this->getJson($public)->assertOk()->assertJsonPath('dialogue.word_starts_ms', [50])->json('dialogue.audio_url');
    $this->get($player, ['Range' => 'bytes=0-191'])->assertStatus(206)->assertHeader('Content-Type', 'audio/mpeg');
    $this->actingAs($this->admin);
    $list('missing_audio')->assertInertia(fn (Assert $p) => $p->has('versions', 1)->where('versions.0.id', $draft->id)
        ->where('versions.0.has_dialogue_text', true)->where('versions.0.has_dialogue_audio', false));
    $this->postJson($recordedUrl.'/text', ['text' => 'Bonsoir', 'expected_revision' => $revision])->assertOk();
    $this->postJson($recordedUrl.'/remove-audio', ['expected_revision' => $revision])
        ->assertOk()->assertJsonPath('removed', 1)->assertJsonPath('draft_text', 'Bonsoir');
    expect($asset->fresh()->archived_at)->not->toBeNull();
    Storage::disk('learning_private')->assertMissing($asset->path);
    $this->get($player)->assertNotFound();
    $upload($draft);
    $this->postJson($base.'/imports/dialogues/remove-audio', [])->assertUnprocessable();
    $this->postJson($base.'/imports/dialogues/remove-audio', ['confirmed' => true])->assertOk()->assertJsonPath('removed', 1);
    expect($draft->fresh()->dialogue_draft_text)->toBe('Bonjour')->and($recorded->fresh()->dialogue_draft_text)->toBe('Bonsoir');
    $list('missing_both')->assertInertia(fn (Assert $p) => $p->has('versions', 0));
});

it('keeps dialogue generation unavailable in production even with locally cached routes', function () {
    $lesson = LearningSession::factory()->create();
    app()->instance('env', 'local');
    Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    app()->instance('env', 'production');
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    Http::fake();
    $this->actingAs($this->admin)->postJson('/admin/daily-practice/sessions/'.$lesson->id.'/dialogue/generate',
        ['text' => 'Bonjour', 'expected_revision' => null, 'model' => 'drama-3'])->assertNotFound();
    $this->postJson('/admin/daily-practice/imports/dialogues/generate', ['mode' => 'all', 'model' => 'qwen3-tts'])->assertNotFound();
    expect($lesson->fresh()->dialogue_draft_text)->toBeNull();
    Http::assertNothingSent();
});

it('generates all catalogue transcripts or only missing recordings and rejects callbacks from a stopped batch', function () {
    adminImport($this);
    app()->instance('env', 'local');
    Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    Route::prefix('api/v1')->middleware('api')->group(base_path('routes/api_v1.php'));
    app('router')->getRoutes()->refreshNameLookups();
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    [$recorded, $draft] = LearningSession::orderBy('id')->get()->all();
    $url = '/admin/daily-practice/imports/dialogues';
    $this->post($url.'/'.$recorded->id, ['text' => 'Encore', 'code' => $recorded->external_id, 'word_starts_ms' => '[]',
        'expected_revision' => null, 'file' => UploadedFile::fake()->createWithContent('speech.wav', adminWav())],
        ['Accept' => 'application/json'])->assertCreated();
    $this->postJson('/admin/daily-practice/sessions/'.$draft->id.'/dialogue/text', ['text' => 'Bonjour', 'expected_revision' => null])->assertOk();
    $items = [];
    Http::fake(function ($request) use (&$items) {
        if ($request->method() === 'GET') return Http::response(['pending' => 0, 'failed' => 0]);
        if (str_ends_with($request->url(), '/stop')) return Http::response(['stopped' => count($items)]);
        $items = $request['items'];
        return Http::response(['added' => array_column($items, 'lesson'), 'errors' => []], 202);
    });
    $this->postJson($url.'/generate', ['mode' => 'all', 'model' => 'unknown'])->assertUnprocessable();
    Http::assertNothingSent();
    $this->postJson($url.'/generate', ['mode' => 'missing'])->assertAccepted()->assertJsonPath('queued', 1);
    Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['model'] === 'qwen3-tts');
    expect(array_column($items, 'lesson'))->toBe([$draft->id]);
    $stale = $items[0]['callback'];
    $this->postJson($url.'/stop')->assertOk()->assertJsonPath('stopped', 1);
    $this->postJson($url.'/generate', ['mode' => 'all', 'model' => 'drama-3'])->assertAccepted()->assertJsonPath('queued', 2);
    Http::assertSent(fn ($request) => ($request['model'] ?? null) === 'drama-3' && count($request['items']) === 2);
    expect(array_column($items, 'text'))->toBe(['Encore', 'Bonjour']);
    $deliver = fn ($callback) => $this->post($callback, ['text' => 'Bonjour', 'file' => UploadedFile::fake()->createWithContent('take.mp3', adminDialogueMp3())],
        ['Accept' => 'application/json']);
    $deliver($stale)->assertConflict();
    $deliver($items[1]['callback'])->assertOk();
    $this->postJson($url.'/stop')->assertOk();
    expect($draft->fresh()->dialogue->media->mime_type)->toBe('audio/mpeg')->and($recorded->fresh()->dialogue->media->mime_type)->toBe('audio/wav');
});

it('imports separate recordings into their matching lessons and protects existing dialogues', function () {
    adminImport($this);
    [$first, $second] = LearningSession::orderBy('id')->take(2)->get()->all();
    $send = fn ($lesson, $code, $text, $marks = [], $revision = null) => $this->post(
        route('admin.daily-practice.imports.dialogue', $lesson->id),
        ['code' => $code, 'file' => UploadedFile::fake()->createWithContent('dialogue.wav', adminWav()),
            'text' => $text, 'expected_revision' => $revision, 'word_starts_ms' => json_encode($marks)],
        ['Accept' => 'application/json', 'Content-Length' => '314500']);
    $send($first, $second->external_id, 'Salut')->assertNotFound();
    $send($first, $first->external_id, 'Salut', [1500])->assertUnprocessable();
    expect($first->dialogue()->exists())->toBeFalse();
    $revision = $send($first, $first->external_id, 'Bonjour Paul', [0, 100])->assertCreated()->json('revision');
    $send($second, $second->external_id, 'Salut')->assertCreated();
    $send($first, $first->external_id, 'Autre texte')->assertConflict();
    expect($first->fresh()->dialogue->word_starts_ms)->toBe([0, 100])
        ->and($second->fresh()->dialogue->text)->toBe('Salut');
    $this->get('/admin/daily-practice/imports')->assertInertia(fn (Assert $page) => $page
        ->has('dialogueLessons', 2)->where('dialogueLessons', fn ($lessons) =>
            collect($lessons)->firstWhere('id', $first->id)['dialogue_revision'] === $revision));
    $saved = $second->fresh()->dialogue->forEditor();
    $wav = $this->get($saved['audio_url'].'?download=1')->assertOk()->streamedContent();
    expect($wav)->toContain('"text":"Salut"');
    $send($first, $first->external_id, 'Bonsoir', [], $revision)->assertCreated();
    expect($first->fresh()->dialogue->text)->toBe('Bonsoir');
});

it('downloads a ZIP of ready recordings by stable lesson code with their text and timings', function () {
    app()->instance('env', 'local');
    Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    app()->instance('env', 'testing');
    $url = '/admin/daily-practice/imports/dialogues/archive';
    $this->get($url)->assertRedirect('/login');
    adminImport($this);
    $this->get($url)->assertNotFound();
    $lessons = LearningSession::orderBy('id')->get();
    foreach ($lessons as $i => $lesson) {
        $this->post('/admin/daily-practice/imports/dialogues/'.$lesson->id, [
            'code' => $lesson->external_id, 'text' => $i ? 'Salut' : 'Bonjour ami',
            'word_starts_ms' => $i ? '[]' : '[0,210]', 'expected_revision' => null,
            'file' => UploadedFile::fake()->createWithContent($i ? 'clip.mp3' : 'clip.wav', $i ? adminDialogueMp3() : adminWav()),
        ], ['Accept' => 'application/json'])->assertCreated();
    }
    $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/zip');
    $path = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive();
    try {
        expect($zip->open($path))->toBeTrue();
        expect($zip->numFiles)->toBe(4);
        foreach ($lessons as $i => $lesson) {
            $code = $lesson->external_id;
            expect($zip->getFromName($code.($i ? '.mp3' : '.wav')))->toBe($i ? adminDialogueMp3() : adminWav())
                ->and(json_decode($zip->getFromName($code.'.json'), true))->toBe([
                    'text' => $i ? 'Salut' : 'Bonjour ami', 'word_starts_ms' => $i ? [] : [0, 210],
                ]);
        }
    } finally {
        $zip->close();
        unlink($path);
    }
});

it('attaches a timed dialogue to a lesson and serves only its published recording', function () {
    config(['daily_practice.enabled' => true]);
    adminImport($this);
    $lesson = LearningSession::firstOrFail();
    $url = route('admin.daily-practice.sessions.dialogue', $lesson->id);
    $public = route('daily.content.dialogue', $lesson->external_id, false);
    $upload = fn () => $this->post($url.'/media', ['file' => UploadedFile::fake()->createWithContent('clip.wav', adminWav())],
        ['Accept' => 'application/json'])->assertCreated()->json('id');
    $id = $upload();
    $body = ['expected_revision' => null, 'media_id' => $id, 'text' => "— Ça va ?\n— Très bien !", 'word_starts_ms' => [10, 160, 400, 710]];
    $this->postJson($url, [...$body, 'word_starts_ms' => [20]])->assertUnprocessable();
    $this->postJson($url, [...$body, 'word_starts_ms' => [10, 5, 600, 800]])->assertUnprocessable();
    $this->postJson($url, [...$body, 'word_starts_ms' => [10, 150, 600, 1000]])->assertUnprocessable();
    $revision = $this->postJson($url, $body)->assertOk()->assertJsonPath('dialogue.duration_ms', 1000)
        ->assertJsonPath('dialogue.filename', $lesson->external_id.'.wav')->json('dialogue.revision');
    $this->postJson($url, $body)->assertConflict();
    $this->getJson($public)->assertNotFound();
    $lesson->levelDefinition()->update(['published_at' => now()]);
    $lesson->unit()->update(['published_at' => now()]);
    $lesson->update(['status' => 'published', 'published_at' => now()]);
    $this->get('/admin/daily-practice/sessions/'.$lesson->id)->assertInertia(fn (Assert $p) => $p->where('dialogue.revision', $revision));
    $this->getJson('/daily/api/content')->assertOk()->assertJsonFragment(['has_dialogue' => true]);
    auth()->logout();
    $this->postJson($url, $body)->assertUnauthorized();
    $recording = $this->getJson($public)->assertOk()->assertJsonPath('dialogue.text', $body['text'])
        ->assertJsonPath('dialogue.word_starts_ms', $body['word_starts_ms'])->json('dialogue.audio_url');
    $this->get($recording)->assertOk()->assertHeader('Content-Type', 'audio/wav');
    $this->get($recording, ['Range' => 'bytes=100-199'])->assertStatus(206)->assertHeader('Content-Length', '100');
    $lesson->dialogue->media->update(['archived_at' => now()]);
    $this->getJson($public)->assertOk()->assertJsonPath('dialogue', null);
    $this->getJson('/daily/api/content')->assertOk()->assertJsonMissing(['has_dialogue' => true]);
    $this->get($recording)->assertNotFound();
    $this->actingAs($this->admin);
    $replacement = $this->postJson($url, [...$body, 'expected_revision' => $revision, 'media_id' => $upload(), 'word_starts_ms' => []])
        ->assertOk()->json('dialogue.revision');
    $this->get($recording)->assertNotFound();
    $this->postJson($url, ['expected_revision' => $replacement, 'remove' => true])->assertOk()->assertJsonPath('dialogue', null);
    $this->getJson($public)->assertOk()->assertJsonPath('dialogue', null);
});

it('recovers a stale session token and keeps the imported transcript visible before audio is ready', function () {
    adminImport($this);
    app()->instance('env', 'local');
    Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    Route::prefix('api/v1')->middleware('api')->group(base_path('routes/api_v1.php'));
    app('router')->getRoutes()->refreshNameLookups();
    $lesson = LearningSession::firstOrFail();
    $editor = '/admin/daily-practice/sessions/'.$lesson->id;
    $fields = ['text' => "Paul: Bonjour !\nLéa: Salut !", 'expected_revision' => null];
    Http::fakeSequence()->push(['queued' => true], 202)->push([], 503);
    $this->postJson($editor.'/dialogue/generate', $fields, ['X-XSRF-TOKEN' => 'expired'])->assertStatus(419);
    Http::assertNothingSent();
    expect($lesson->fresh()->dialogue_draft_text)->toBeNull();
    $token = $this->getJson('/admin/daily-practice/session-token')->assertOk()->json('token');
    $this->postJson($editor.'/dialogue/generate', $fields, ['X-CSRF-TOKEN' => $token])->assertAccepted();
    $this->get($editor)->assertInertia(fn (Assert $p) => $p->where('dialogueDraftText', $fields['text'])->where('dialogue', null));
    $this->postJson($editor.'/dialogue/generate', $fields, ['X-CSRF-TOKEN' => $token])
        ->assertStatus(503)->assertJsonPath('text_saved', true);
    expect($lesson->fresh()->dialogue_draft_text)->toBe($fields['text']);
});

it('returns the model failure to both dialogue forms and retains the transcript for retry', function () {
    adminImport($this);
    app()->instance('env', 'local');
    Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    Route::prefix('api/v1')->middleware('api')->group(base_path('routes/api_v1.php'));
    app('router')->getRoutes()->refreshNameLookups();
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    $lesson = LearningSession::firstOrFail();
    $reason = 'ComfyUI не видит узлы ComfyUI-Drama3.';
    Http::fake(fn ($request) => $request->method() === 'GET'
        ? Http::response(['pending' => 0, 'failed' => 0])
        : Http::response(['message' => $reason], 422));
    $this->postJson('/admin/daily-practice/sessions/'.$lesson->id.'/dialogue/generate', [
        'text' => 'Paul: Bonjour !', 'expected_revision' => null, 'model' => 'drama-3',
    ])->assertUnprocessable()->assertJsonPath('text_saved', true)->assertJsonPath('message', 'Текст сохранён в занятии. '.$reason);
    expect($lesson->fresh()->dialogue_draft_text)->toBe('Paul: Bonjour !');
    $this->postJson('/admin/daily-practice/imports/dialogues/generate', ['mode' => 'missing', 'model' => 'drama-3'])
        ->assertUnprocessable()->assertJsonPath('message', $reason);
});

it('publishes the generated take under its lesson code without a browser session', function () {
    app()->instance('env', 'local');
    Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    Route::prefix('api/v1')->middleware('api')->group(base_path('routes/api_v1.php'));
    app('router')->getRoutes()->refreshNameLookups();
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    $lesson = LearningSession::factory()->create(['external_id' => 'PRE_A1-U01-L02']);
    $editor = '/admin/daily-practice/sessions/'.$lesson->id.'/dialogue';
    $text = "— Bonjour, Paul !\n— Salut, Léa !";
    $callbacks = [];
    Http::fake(function ($request) use (&$callbacks) {
        if ($request->method() === 'GET') return Http::response(['job' => null, 'message' => '']);
        $callbacks[] = $request['callback'];
        return Http::response(['queued' => true], 202);
    });
    $fields = ['text' => $text, 'expected_revision' => null, 'model' => 'drama-3'];
    $this->postJson($editor.'/generate', $fields)->assertUnauthorized();
    $this->actingAs($this->admin)->postJson($editor.'/generate', [...$fields, 'model' => 'unknown'])->assertUnprocessable();
    $this->postJson($editor.'/generate', $fields)->assertAccepted();
    Http::assertSent(fn ($request) => $request['model'] === 'drama-3' && $request['lesson'] === $lesson->id);
    // A second take requested against the same revision cannot overwrite the first published file.
    $this->postJson($editor.'/generate', $fields)->assertAccepted();
    auth()->logout();
    $deliver = fn (string $url, string $transcript) => $this->post($url, ['text' => $transcript, 'word_starts_ms' => '[40,260,500,700]',
        'file' => UploadedFile::fake()->createWithContent('clip.wav', adminWav())], ['Accept' => 'application/json']);
    $deliver(strtok($callbacks[0], '?'), $text)->assertForbidden();
    $deliver($callbacks[0], 'Un autre dialogue.')->assertForbidden();
    $deliver($callbacks[0], $text)->assertOk()->assertJsonPath('saved', true);
    expect($lesson->fresh()->dialogue_draft_text)->toBeNull();
    $deliver($callbacks[0], $text)->assertOk();
    $deliver($callbacks[1], $text)->assertConflict();
    $asset = $lesson->fresh()->dialogue->media;
    expect($asset->review_status)->toBe('approved')->and(basename($asset->path))->toBe('PRE_A1-U01-L02.wav');
    Storage::disk('learning_private')->assertExists($asset->path);
    $saved = $this->actingAs($this->admin)->postJson($editor.'/status')->assertOk()
        ->assertJsonPath('dialogue.text', $text)->assertJsonPath('dialogue.word_starts_ms', [40, 260, 500, 700])
        ->assertJsonPath('dialogue.filename', 'PRE_A1-U01-L02.wav')->json('dialogue');
    $this->get($saved['audio_url'])->assertOk()->assertHeader('Content-Disposition', 'inline; filename=PRE_A1-U01-L02.wav');
    $download = $this->get($saved['audio_url'].'?download=1')->assertOk()->streamedContent();
    expect(unpack('V', substr($download, 4, 4))[1])->toBe(strlen($download) - 8);
    $chunk = substr($download, strlen(adminWav()));
    expect(substr($chunk, 0, 4))->toBe('afrt');
    $timing = json_decode(substr($chunk, 8, unpack('V', substr($chunk, 4, 4))[1]), true);
    expect($timing)->toBe(['text' => $text, 'word_starts_ms' => [40, 260, 500, 700]]);
    $this->postJson($editor.'/generate', $fields)->assertConflict();
    $marked = $this->postJson($editor, ['expected_revision' => $saved['revision'], 'media_id' => $asset->id,
        'text' => "Paul: Bonjour !\nLéa: Salut !", 'word_starts_ms' => [0, 500]])->assertOk()->json('dialogue.revision');
    $this->postJson($editor, ['remove' => true, 'expected_revision' => $marked])->assertOk();
    $deliver($callbacks[0], $text)->assertOk();
    expect($lesson->dialogue()->exists())->toBeFalse();
});

it('places every module endpoint behind the shared authentication and admin middleware', function () {
    foreach (app('router')->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'admin/daily-practice')) {
            continue;
        }
        expect($route->gatherMiddleware())->toContain('auth', 'verified', 'is-admin');
    }
});

it('denies guests ordinary users and unverified administrators before reading or writing', function (string $method, string $path) {
    $url = '/admin/daily-practice/'.$path;
    $this->json($method, $url)->assertUnauthorized();
    $this->actingAs(User::factory()->create())->json($method, $url)->assertForbidden();
    $this->admin->update(['email_verified_at' => null]);
    $this->actingAs($this->admin)->json($method, $url)->assertForbidden();
    $this->assertDatabaseCount('learning_media', 0);
    $this->assertDatabaseCount('learning_content_reports', 0);
})->with([
    ['GET', ''], ['GET', 'catalog'], ['GET', 'reports'], ['GET', 'media'],
    ['GET', 'sessions/1'], ['GET', 'sessions/1/preview'], ['POST', 'reports'], ['POST', 'reports/1'], ['POST', 'reports/1/delete'],
    ['POST', 'catalog/levels/1/visibility'], ['POST', 'catalog/units/1/visibility'],
    ['POST', 'media'], ['POST', 'media/00000000-0000-4000-8000-000000000001/approve'],
    ['GET', 'media/00000000-0000-4000-8000-000000000001/file'],
]);

it('replaces imported lessons by stable ID without creating another content record', function () {
    [$preview, $receipt] = adminImport($this);
    expect(array_column($preview['plan']['sessions'], 'action'))->toBe(['create', 'create']);
    expect($preview['plan']['catalog_revisions'])->toBe(2);
    [$duplicate, $again] = adminImport($this);
    expect(array_column($duplicate['plan']['sessions'], 'action'))->toBe(['replace', 'replace']);
    expect($again['created_version_ids'])->toBe([]);
    $changed = adminPackage();
    $changed['sessions'][0]['title'] = 'Другой текст';
    adminImport($this, $changed);
    expect(LearningSession::find($receipt['version_ids'][0])->payload['title'])->toBe('Другой текст');
    expect(LearningSession::count())->toBe(2);
});

it('lists filters and paginates versions and exposes authorized snapshot previews without progress writes', function () {
    [, $receipt] = adminImport($this);
    $id = $receipt['version_ids'][0];
    $this->get('/admin/daily-practice?search=Bonjour&level=PRE_A1&unit=PRE_A1-U01&status=draft&version=1&from=2000-01-01&to=2099-01-01')
        ->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page->component('DailySession/Index', false)->has('versions', 1)->where('paginate.total', 1));
    $this->get('/admin/daily-practice?search=not-present')->assertInertia(fn (Assert $p) => $p->has('versions', 0));
    $this->get('/admin/daily-practice/sessions/'.$id)->assertInertia(fn (Assert $p) => $p->component('DailySession/Show', false)
        ->missing('history')->missing('previous')->where('version.payload.id', 'PRE_A1-U01-L01')->has('publicMeta.breadcrumbs', 4)->where('publicMeta.missing', []));
    $this->get('/admin/daily-practice/sessions/'.$id.'/preview?frame=1')->assertInertia(fn (Assert $p) => $p->component('DailySession/Preview', false)->where('frame', true));
    $legacyId = $receipt['version_ids'][1];
    LearningSession::whereKey($id)->update(['legacy_content_id' => $legacyId]);
    $this->get('/admin/daily-practice/versions/'.$legacyId)->assertRedirect('/admin/daily-practice/sessions/'.$id);
    $this->get('/admin/daily-practice/versions/'.$legacyId.'/preview?frame=1')->assertRedirect('/admin/daily-practice/sessions/'.$id.'/preview?frame=1');
    $this->get('/admin/daily-practice/catalog')->assertInertia(fn (Assert $p) => $p->component('DailySession/Catalog', false)->has('revisions.data', 2));
    expect(LearningRun::count())->toBe(0);
    $this->assertDatabaseCount('personal_vocabulary', 0);
    $this->getJson('/admin/daily-practice?level=NOT_A_LEVEL')->assertUnprocessable();
});

it('requires explicit checks then publishes catalog and versions through the HTTP workflow', function () {
    [, $receipt] = adminImport($this);
    $id = $receipt['version_ids'][0];
    $checks = array_fill_keys(ContentAccess::REVIEW_CHECKS, true);
    $this->postJson('/admin/daily-practice/sessions/'.$id.'/publish')->assertConflict();
    $this->postJson('/admin/daily-practice/sessions/'.$id.'/review', ['checks' => []])->assertUnprocessable();
    foreach ($receipt['catalog_revision_ids'] as $revision) {
        $this->get('/admin/daily-practice/catalog/'.$revision.'/export')->assertOk()->assertDownload('catalog-'.$revision.'.json');
        $this->getJson('/admin/daily-practice/catalog/'.$revision.'/diff')->assertOk()->assertJsonStructure(['before', 'after', 'base_revision']);
        $this->postJson('/admin/daily-practice/catalog/'.$revision.'/review', ['checks' => $checks])->assertOk();
        $this->postJson('/admin/daily-practice/catalog/'.$revision.'/publish')->assertOk();
    }
    foreach ($receipt['version_ids'] as $version) {
        $this->postJson('/admin/daily-practice/sessions/'.$version.'/review', ['checks' => $checks, 'notes' => 'Проверено'])->assertOk();
    }
    $this->postJson('/admin/daily-practice/sessions/publish', ['version_ids' => $receipt['version_ids']])->assertOk();
    $this->get('/admin/daily-practice/sessions/'.$id.'/export')->assertOk()->assertDownload('session-version-'.$id.'.json');
    $this->postJson('/admin/daily-practice/sessions/'.$id.'/archive')->assertConflict();
    $this->postJson('/admin/daily-practice/sessions/archive', ['session_ids' => LearningSession::query()->pluck('id')->all()])->assertOk();
    expect(LearningSession::find($id)->status->value)->toBe('archived');
});

it('stores incomplete public content as draft but blocks review and publication', function () {
    $package = adminPackage();
    unset($package['sessions'][0]['public_page']);
    [, $receipt] = adminImport($this, $package);
    $id = $receipt['version_ids'][0];
    $this->get('/admin/daily-practice/sessions/'.$id)->assertInertia(fn (Assert $p) => $p->has('publicMeta.missing', 5));
    $this->postJson('/admin/daily-practice/sessions/'.$id.'/review', ['checks' => array_fill_keys(ContentAccess::REVIEW_CHECKS, true)])->assertUnprocessable();
    expect(LearningSession::find($id)->status->value)->toBe('draft');
});

it('creates and processes task reports without altering content', function () {
    [, $receipt] = adminImport($this);
    $id = $receipt['version_ids'][0];
    $before = LearningSession::find($id)->payload;
    $this->postJson('/admin/daily-practice/reports', ['version_id' => $id, 'task_id' => 'MISSING', 'text' => 'Ошибка'])->assertUnprocessable();
    $report = $this->postJson('/admin/daily-practice/reports', ['version_id' => $id, 'task_id' => 'Q01', 'text' => 'Проверить звук'])->assertCreated()->json('id');
    $this->postJson('/admin/daily-practice/reports/'.$report, ['status' => 'invalid'])->assertUnprocessable();
    $this->postJson('/admin/daily-practice/reports/'.$report, ['status' => 'resolved', 'editor_notes' => 'Нужна новая версия'])->assertOk();
    expect(LearningContentReport::find($report)->processed_by)->toBe($this->admin->id);
    expect(LearningContentReport::find($report)->resolved_at)->not->toBeNull();
    $this->get('/admin/daily-practice/reports?status=resolved')->assertInertia(fn (Assert $p) => $p->has('reports.data', 1));
    expect(LearningSession::find($id)->payload)->toBe($before);
});

it('provides just the matching task for attached answers without rewriting old reports', function () {
    $task = ['id' => 'Q02', 'type' => 'single_choice', 'instruction' => 'Как представиться?',
        'prompt' => ['text' => 'Слушайте', 'audio' => ['text' => 'Comment tu t’appelles ?']],
        'choices' => [['id' => 'c1', 'text' => 'Bonjour.'], ['id' => 'c0', 'text' => 'Je m’appelle Paul.', 'text_lang' => 'fr']],
        'correct_choice_id' => 'c0', 'hint' => 'Скрытая подсказка'];
    $lesson = LearningSession::factory()->withContent(['tasks' => [['id' => 'Q01'], $task]])->create();
    $data = ['session_id' => $lesson->id, 'text' => 'Проверить ответ'];
    LearningContentReport::create($data + ['task_id' => 'Q02']);
    LearningContentReport::create($data + ['task_id' => 'Q03', 'answer_snapshot' => ['value' => 'Bonsoir']]);
    $legacy = LearningContentReport::create($data + ['task_id' => 'Q02', 'answer_snapshot' => ['choice_id' => 'c0']]);
    $this->travel(1)->minute();
    $lesson->touch();

    $this->actingAs($this->admin)->get(route('admin.daily-practice.reports'))->assertInertia(fn (Assert $page) => $page
        ->where('reports.data.0.answer_task.instruction', 'Как представиться?')
        ->where('reports.data.0.answer_task.audio_text', 'Comment tu t’appelles ?')
        ->where('reports.data.0.answer_task.choices.1.text', 'Je m’appelle Paul.')
        ->where('reports.data.0.answer_task.correct_choice_id', 'c0')
        ->where('reports.data.0.answer_task.lesson_updated', true)
        ->missing('reports.data.0.answer_task.hint')->missing('reports.data.0.session.payload')
        ->missing('reports.data.1.answer_task')->where('reports.data.1.answer_snapshot.value', 'Bonsoir')
        ->missing('reports.data.2.answer_task')->where('reports.data.2.answer_snapshot', null));
    expect($legacy->fresh()->answer_snapshot)->toBe(['choice_id' => 'c0']);
});

it('counts only new reports across admin pages independently of filters and refreshes after status changes and deletion', function () {
    $session = LearningSession::factory()->create();
    $data = ['session_id' => $session->id, 'text' => 'Проверить задание'];
    $first = LearningContentReport::create($data);
    $second = LearningContentReport::create($data);
    foreach (['in_review', 'resolved', 'dismissed'] as $status) {
        LearningContentReport::create($data + ['status' => $status]);
    }

    $this->actingAs($this->admin)->get(route('admin.posts'))->assertInertia(fn (Assert $page) => $page
        ->where('openReportsCount', 2));
    $this->get(route('admin.daily-practice.reports', ['status' => 'resolved']))->assertInertia(fn (Assert $page) => $page
        ->where('reports.total', 1)->where('openReportsCount', 2));

    $this->postJson(route('admin.daily-practice.reports.update', $first), ['status' => 'in_review'])->assertOk();
    $this->get(route('admin.daily-practice.reports', ['status' => 'open']))->assertInertia(fn (Assert $page) => $page
        ->where('openReportsCount', 1)->where('reports.total', 1)->where('reports.data.0.id', $second->id));
    $this->postJson(route('admin.daily-practice.reports.delete', $second), ['confirmed' => true])->assertOk();
    $this->get(route('admin.index'))->assertInertia(fn (Assert $page) => $page->where('openReportsCount', 0));
    $this->postJson(route('admin.daily-practice.reports.update', $first), ['status' => 'open'])->assertOk();
    $this->get(route('admin.index'))->assertInertia(fn (Assert $page) => $page->where('openReportsCount', 1));
    $this->get(route('grammar'))->assertInertia(fn (Assert $page) => $page->where('openReportsCount', null));
});

it('deletes only the confirmed student report and preserves the lesson and progress', function () {
    $run = LearningRun::factory()->create();
    $owner = ['user_id' => $run->user_id, 'session_id' => $run->session_id];
    $report = LearningContentReport::create($owner + ['text' => 'Проверить ответ', 'answer_snapshot' => ['value' => 'Bonjour']]);
    $other = LearningContentReport::create($owner + ['text' => 'Проверить звук']);
    $url = '/admin/daily-practice/reports/'.$report->id.'/delete';

    $this->actingAs($this->admin)->postJson($url)->assertUnprocessable();
    $this->postJson($url, ['confirmed' => false])->assertUnprocessable();
    $this->assertModelExists($report);

    $this->postJson($url, ['confirmed' => true])->assertOk()->assertJsonPath('deleted', $report->id);
    $this->assertModelMissing($report);
    $this->assertModelExists($other);
    $this->assertModelExists($run);
    $this->assertDatabaseHas('learning_sessions', ['id' => $run->session_id]);
    $this->postJson($url, ['confirmed' => true])->assertNotFound();
    $this->get('/admin/daily-practice/reports')->assertInertia(fn (Assert $page) => $page
        ->where('reports.total', 1)->where('reports.data.0.id', $other->id));
});

it('keeps the status filter when deletion empties the last page of reports', function () {
    $session = LearningSession::factory()->create();
    $data = ['session_id' => $session->id, 'text' => 'Проверить звук', 'status' => 'resolved'];
    $oldest = LearningContentReport::create($data);
    LearningContentReport::insert(array_fill(0, 20, $data));
    LearningContentReport::create(['session_id' => $session->id, 'text' => 'Новое обращение']);

    $url = '/admin/daily-practice/reports?status=resolved&page=';
    $this->actingAs($this->admin)->get($url.'2')->assertInertia(fn (Assert $page) => $page
        ->has('reports.data', 1)->where('reports.data.0.id', $oldest->id));
    $this->postJson('/admin/daily-practice/reports/'.$oldest->id.'/delete', ['confirmed' => true])->assertOk();
    $this->get($url.'2')->assertRedirect($url.'1');
    $this->get($url.'1')->assertInertia(fn (Assert $page) => $page->where('reports.total', 20));
});

it('validates real WAV bytes duration and protected playback before explicit media approval', function () {
    $this->actingAs($this->admin);
    $this->post('/admin/daily-practice/media', ['file' => UploadedFile::fake()->createWithContent('bad.wav', '<script>alert(1)</script>')], ['Accept' => 'application/json'])->assertUnprocessable();
    $asset = $this->post('/admin/daily-practice/media', ['file' => UploadedFile::fake()->createWithContent('clip.wav', adminWav())], ['Accept' => 'application/json'])->assertCreated()->json();
    expect($asset['duration_ms'])->toBe(1000);
    expect($asset['review_status'])->toBe('pending');
    expect(Storage::disk('learning_private')->exists($asset['path']))->toBeTrue();
    $this->postJson('/admin/daily-practice/media/'.$asset['id'].'/approve', ['confirmed' => false])->assertUnprocessable();
    $this->get('/admin/daily-practice/media/'.$asset['id'].'/file')->assertOk()->assertHeader('Content-Type', 'audio/wav');
    $this->postJson('/admin/daily-practice/media/'.$asset['id'].'/approve', ['confirmed' => true])->assertOk()->assertJsonPath('review_status', 'approved');
    $this->get('/admin/daily-practice/media')->assertRedirect('/admin/daily-practice');
    Storage::disk('learning_private')->put($asset['path'], 'tampered');
    $this->get('/admin/daily-practice/media/'.$asset['id'].'/file')->assertNotFound();
});

it('rejects malformed or overlong WAV without trusting client duration', function () {
    $library = app(MediaLibraryService::class);
    expect(fn () => $library->inspect(substr(adminWav(), 0, -2)))->toThrow(\Illuminate\Validation\ValidationException::class);
    $data = str_repeat("\0", 16000 * 301);
    $long = 'RIFF'.pack('V', 36 + strlen($data)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($data)).$data;
    expect(fn () => $library->inspect($long))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('shows curriculum coverage and controls and runs their review publish archive workflow', function () {
    $package = adminPackage();
    foreach ($package['sessions'] as &$session) {
        $session['kind'] = 'checkpoint';
        $session['skills'] = array_values(array_unique(array_map(fn ($skill) => $skill === 'listening' ? 'vocabulary' : $skill, $session['skills'])));
        foreach ($session['tasks'] as &$task) {
            if ($task['skill'] === 'listening') {
                $task['skill'] = 'vocabulary';
            }
        }
        unset($task);
    }
    unset($session);
    $package['curricula'] = [['id' => 'PRE_A1-PROGRAM', 'version' => 1, 'level' => 'PRE_A1',
        'required_objective_ids' => array_column($package['sessions'][0]['objectives'], 'id'),
        'checkpoint_session_ids' => array_column($package['sessions'], 'id')]];
    [, $receipt] = adminImport($this, $package);
    $id = $receipt['curriculum_ids'][0];
    $this->get('/admin/daily-practice/curricula/'.$id.'/export')->assertOk()->assertDownload('curriculum-'.$id.'.json');
    $checks = array_fill_keys(ContentAccess::REVIEW_CHECKS, true);
    $this->postJson('/admin/daily-practice/curricula/'.$id.'/review', ['checks' => $checks])->assertUnprocessable();
    foreach ($receipt['catalog_revision_ids'] as $revision) {
        $this->postJson('/admin/daily-practice/catalog/'.$revision.'/review', ['checks' => $checks])->assertOk();
        $this->postJson('/admin/daily-practice/catalog/'.$revision.'/publish')->assertOk();
    }
    foreach ($receipt['version_ids'] as $version) {
        $this->postJson('/admin/daily-practice/sessions/'.$version.'/review', ['checks' => $checks])->assertOk();
    }
    $this->postJson('/admin/daily-practice/sessions/publish', ['version_ids' => $receipt['version_ids']])->assertOk();
    $this->get('/admin/daily-practice/catalog')->assertInertia(fn (Assert $p) => $p->has('curricula.data.0.coverage', 3)
        ->where('curricula.data.0.checkpoints.0.ready', true)->where('coverage.published_sessions', 2));
    $this->postJson('/admin/daily-practice/curricula/'.$id.'/review', ['checks' => $checks])->assertOk();
    $this->postJson('/admin/daily-practice/curricula/'.$id.'/publish')->assertOk()->assertJsonPath('status', 'published');
    $this->postJson('/admin/daily-practice/curricula/'.$id.'/archive')->assertOk()->assertJsonPath('status', 'archived');
});

it('rechecks revoked admin access and validates preview scenarios and filters', function () {
    [, $receipt] = adminImport($this);
    $this->getJson('/admin/daily-practice/sessions/'.$receipt['version_ids'][0].'/preview?scenario=unknown')->assertUnprocessable();
    foreach (['load_error', 'empty', 'exhausted', 'save'] as $scenario) {
        $this->get('/admin/daily-practice/sessions/'.$receipt['version_ids'][0].'/preview?frame=1&scenario='.$scenario)
            ->assertInertia(fn (Assert $p) => $p->where('scenario', $scenario));
    }
    $this->getJson('/admin/daily-practice?page=0')->assertUnprocessable();
    $rank = Rang::where('alias', 'polzovatel')->firstOrFail();
    User::whereKey($this->admin->id)->update(['rang_id' => $rank->id]);
    $this->getJson('/admin/daily-practice')->assertForbidden();
});

it('stores media and report timestamps in UTC with a Moscow application timezone', function () {
    config(['app.timezone' => 'Europe/Moscow']);
    $this->travelTo(\Carbon\Carbon::parse('2026-10-25 12:30:00', 'UTC'));
    [, $receipt] = adminImport($this);
    $report = $this->postJson('/admin/daily-practice/reports', ['version_id' => $receipt['version_ids'][0], 'text' => 'Проверка времени'])->assertCreated()->json('id');
    $this->postJson('/admin/daily-practice/reports/'.$report, ['status' => 'resolved'])->assertOk();
    expect(LearningContentReport::find($report)->getRawOriginal('resolved_at'))->toBe('2026-10-25 12:30:00');
    $asset = app(MediaLibraryService::class)->upload($this->admin, UploadedFile::fake()->createWithContent('utc.wav', adminWav()));
    app(MediaLibraryService::class)->approve($this->admin, $asset->id);
    expect($asset->fresh()->getRawOriginal('reviewed_at'))->toBe('2026-10-25 12:30:00');
    expect($asset->fresh()->getRawOriginal('created_at'))->toBe('2026-10-25 12:30:00');
    $this->travelBack();
});

it('redirects the retired media page and cleans expired import files without a scheduler', function () {
    [$preview] = adminImport($this);
    $batch = App\Models\Learning\SessionImportBatch::findOrFail($preview['batch_id']);
    $batch->update(['expires_at' => now('UTC')->subMinute()]);
    adminImport($this);
    Storage::disk('learning_private')->assertMissing($batch->private_path);
    $this->get('/admin/daily-practice/media')->assertRedirect('/admin/daily-practice');
});


it('edits lesson content and rejects stale edits', function () {
    [, $receipt] = adminImport($this);
    $row = LearningSession::findOrFail($receipt['version_ids'][0]);
    $content = $row->payload;
    $content['title'] = 'Изменено в редакторе';
    $this->postJson('/admin/daily-practice/sessions/'.$row->id.'/save', ['content' => $content, 'checksum' => $row->checksum])->assertOk();
    expect($row->fresh()->payload['title'])->toBe($content['title']);
    $this->postJson('/admin/daily-practice/sessions/'.$row->id.'/save', ['content' => $content, 'checksum' => $row->checksum])->assertUnprocessable();
});

it('requires confirmation and completely deletes a lesson and removes dangling prerequisites', function () {
    [, $receipt] = adminImport($this);
    $row = LearningSession::findOrFail($receipt['version_ids'][0]);
    $url = '/admin/daily-practice/manage/sessions/'.$row->id.'/delete';
    $this->postJson($url)->assertUnprocessable();
    $this->postJson($url, ['confirmed' => true])->assertOk();
    $this->assertDatabaseMissing('learning_sessions', ['id' => $row->id]);
    expect(LearningSession::findOrFail($receipt['version_ids'][1])->payload['prerequisite_ids'])->not->toContain($row->external_id);
});

it('deletes a topic with all its lessons', function () {
    [, $receipt] = adminImport($this);
    $unit = LearningSession::findOrFail($receipt['version_ids'][0])->unit;
    $this->postJson('/admin/daily-practice/manage/units/'.$unit->id.'/delete', ['confirmed' => true])->assertOk();
    $this->assertDatabaseMissing('learning_units', ['id' => $unit->id]);
    expect(LearningSession::count())->toBe(0);
});

it('deletes a level and moves its profiles to the nearest remaining level', function () {
    adminImport($this);
    $profile = \App\Models\Learning\LearningProfile::factory()->create(['user_id' => $this->admin->id, 'current_level' => 'PRE_A1']);
    $this->postJson('/admin/daily-practice/manage/levels/PRE_A1/delete', ['confirmed' => true])->assertOk();
    $this->assertDatabaseMissing('learning_levels', ['code' => 'PRE_A1']);
    expect($profile->fresh()->getRawOriginal('current_level'))->toBe('A1');
    $this->get('/daily')->assertOk();
    $program = \App\Models\Learning\LearningCurriculum::factory()->create(['level' => 'A1']);
    $this->postJson('/admin/daily-practice/manage/curricula/'.$program->id.'/delete', ['confirmed' => true])->assertOk();
});


it('replaces published content and drops unfinished attempts', function () {
    [, $receipt] = adminImport($this);
    $row = LearningSession::findOrFail($receipt['version_ids'][0]);
    $row->update(['status' => 'published', 'published_at' => now()]);
    $run = LearningRun::factory()->create(['user_id' => $this->admin->id, 'session_id' => $row->id]);
    $p = adminPackage(); $p['sessions'][0]['title'] = 'Новое содержимое'; $p['sessions'][0]['version'] = 99;
    [, $updated] = adminImport($this, $p);
    expect($updated['version_ids'][0])->toBe($row->id);
    expect($row->fresh()->payload['title'])->toBe('Новое содержимое');
    expect($row->fresh()->status->value)->toBe('published');
    expect($run->fresh())->toBeNull();
    expect(LearningSession::count())->toBe(2);
});

it('removes unfinished lesson runs and personal words that lost their only source', function () {
    [, $receipt] = adminImport($this);
    $row = LearningSession::findOrFail($receipt['version_ids'][0]);
    $row->update(['status' => 'published', 'published_at' => now()]);
    $run = LearningRun::factory()->create(['user_id' => $this->admin->id, 'session_id' => $row->id]);
    $word = \App\Models\Learning\PersonalVocabulary::factory()->create(['user_id' => $this->admin->id]);
    \Database\Factories\Learning\PersonalVocabularyFactory::addSource($word, $row);
    $this->postJson('/admin/daily-practice/manage/sessions/'.$row->id.'/delete', ['confirmed' => true])->assertOk();
    $this->assertDatabaseMissing('learning_runs', ['id' => $run->id]);
    $this->assertDatabaseMissing('personal_vocabulary', ['id' => $word->id]);
});

it('removes only lost studied sources and keeps historical lesson results', function () {
    [, $receipt] = adminImport($this);
    [$a, $b] = LearningSession::whereIn('id', $receipt['version_ids'])->orderBy('id')->get();
    $a->update(['status' => 'published', 'published_at' => now()]);
    $expression = $a->payload['vocabulary'][0];
    $key = $expression['lexeme_key'];
    $content = $b->payload;
    $variant = $expression;
    $variant['example'] = ['fr' => 'Bonjour, Léa !', 'ru' => 'Здравствуй, Леа!'];
    $content['vocabulary'] = [$variant];
    $b->update(['payload' => $content, 'checksum' => \App\Services\Learning\Validation\CanonicalJson::hash($content)]);
    $onlyA = \App\Models\Learning\PersonalVocabulary::factory()->studied($expression, $a)->create();
    $both = \App\Models\Learning\PersonalVocabulary::factory()->studied($expression, $a)->create(['is_difficult' => true, 'streak' => 2]);
    \Database\Factories\Learning\PersonalVocabularyFactory::addSource($both, $b);
    $completed = LearningRun::factory()->create(['user_id' => $both->user_id, 'session_id' => $a->id, 'status' => 'completed',
        'result' => ['total_steps' => 3, 'independent_correct_steps' => 2]]);
    $content = $a->payload;
    $content['vocabulary'][0]['ru'] = ['Приветствую'];
    $a->update(['payload' => $content, 'checksum' => \App\Services\Learning\Validation\CanonicalJson::hash($content)]);
    expect($b->fresh()->payload['vocabulary'][0]['ru'])->toBe(['Приветствую'])
        ->and($b->fresh()->checksum)->toBe(\App\Services\Learning\Validation\CanonicalJson::hash($b->fresh()->payload));

    $this->postJson('/admin/daily-practice/manage/sessions/'.$a->id.'/delete', ['confirmed' => true])->assertOk();
    expect($onlyA->fresh())->toBeNull()->and($both->fresh()->streak)->toBe(2)->and($both->fresh()->is_difficult)->toBeTrue();
    $this->actingAs(User::findOrFail($both->user_id))->getJson('/daily/api/vocabulary')->assertOk()
        ->assertJsonPath('words.0.snapshot.example.fr', 'Bonjour, Léa !')->assertJsonCount(1, 'words.0.sources');
    $this->getJson('/daily/api/runs/'.$completed->id)->assertOk()->assertJsonPath('status', 'completed')
        ->assertJsonPath('session.title', $a->content_title)->assertJsonPath('summary.independent_correct_steps', 2);

    $this->actingAs($this->admin)->postJson('/admin/daily-practice/manage/sessions/'.$b->id.'/delete', ['confirmed' => true])->assertOk();
    expect($both->fresh())->toBeNull();
    $this->assertDatabaseMissing('learning_lexemes', ['lexeme_key' => $key]);
});

it('deletes programs with their enrollments', function () {
    $program = \App\Models\Learning\LearningCurriculum::factory()->create();
    $this->actingAs($this->admin)->postJson('/admin/daily-practice/manage/curricula/'.$program->id.'/delete', ['confirmed' => true])->assertOk();
    $this->assertDatabaseMissing('learning_curricula', ['id' => $program->id]);
});


it('imports multiple packages through successive ordinary requests and replaces existing lessons', function () {
    $this->actingAs($this->admin);
    $package = adminPackage();
    $first = $package; $first['sessions'] = [$package['sessions'][0]];
    $first['sessions'][0]['public_page']['related_session_ids'] = [];
    $second = $package; $second['sessions'] = [$package['sessions'][1]];
    $upload = fn ($p) => $this->post('/admin/daily-practice/imports/bulk', ['file' => UploadedFile::fake()->createWithContent('package.json', json_encode($p))], ['Accept' => 'application/json']);
    $one = $upload($first)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
    $upload($second)->assertOk();
    expect(LearningSession::count())->toBe(2);
    $first['sessions'][0]['title'] = 'Массовое обновление';
    $again = $upload($first)->assertOk()->json();
    expect($again['updated_version_ids'])->toBe($one['version_ids'])->and($again['created_version_ids'])->toBe([]);
    expect(LearningSession::count())->toBe(2);
    expect(LearningSession::find($one['version_ids'][0])->payload['title'])->toBe('Массовое обновление');
    expect(\App\Models\Learning\LearningCatalogRevision::count())->toBe(2);
});

it('rejects companion documents on the server and does not partially import invalid packages', function () {
    $this->actingAs($this->admin)->post('/admin/daily-practice/imports/bulk', ['file' => UploadedFile::fake()->createWithContent('notes.json', '{"checks":{}}')], ['Accept' => 'application/json'])->assertUnprocessable();
    $p = adminPackage(); $p['sessions'][1]['tasks'][0]['type'] = 'invalid_type';
    $this->post('/admin/daily-practice/imports/bulk', ['file' => UploadedFile::fake()->createWithContent('bad.json', json_encode($p))], ['Accept' => 'application/json'])->assertUnprocessable();
    expect(LearningSession::count())->toBe(0);
});

it('forbids bulk imports by a non administrator', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/admin/daily-practice/imports/bulk', ['file' => UploadedFile::fake()->createWithContent('package.json', json_encode(adminPackage()))], ['Accept' => 'application/json'])->assertForbidden();
    expect(LearningSession::count())->toBe(0);
});


it('accepts bulk file bodies above the ordinary operation limit but still enforces the import limit', function () {
    $this->actingAs($this->admin);
    $json = str_repeat(' ', config('daily_practice.operations.request_bytes') + 1).json_encode(adminPackage());
    $size = strlen($json) + 1024; // Multipart envelope as reported by a real browser.
    expect($size)->toBeGreaterThan(config('daily_practice.operations.request_bytes'))->toBeLessThan(config('daily_practice.import.max_bytes'));
    $this->post('/admin/daily-practice/imports/bulk', [
        'file' => UploadedFile::fake()->createWithContent('large-package.json', $json),
    ], ['Accept' => 'application/json', 'Content-Length' => (string) $size])->assertOk();
    expect(LearningSession::count())->toBe(2);

    $this->postJson('/admin/daily-practice/sessions/status', [], ['Content-Length' => (string) $size])->assertStatus(413);
    $this->post('/admin/daily-practice/imports/bulk', [
        'file' => UploadedFile::fake()->createWithContent('package.json', json_encode(adminPackage())),
    ], ['Accept' => 'application/json', 'Content-Length' => (string) (config('daily_practice.import.max_bytes') + 65537)])->assertStatus(413);
});


it('keeps application imports available without the ignored authoring bank', function () {
    config(['daily_practice.content_path' => storage_path('testing/absent-authoring-bank')]);
    adminImport($this);
    expect(LearningSession::count())->toBe(2);
    $this->get('/admin/daily-practice/templates/pre-a1-u01')->assertOk();
    $this->get('/admin/daily-practice/templates/pre-a1-u01-v2')->assertNotFound();
    $this->artisan('daily-practice:content-status')->assertExitCode(1);
});


it('imports edits previews and exports twelve tasks and drops the old unfinished attempt', function () {
    [, $receipt] = adminImport($this);
    $row = LearningSession::findOrFail($receipt['version_ids'][0]);
    $run = LearningRun::factory()->create(['user_id' => $this->admin->id, 'session_id' => $row->id]);
    $expanded = json_decode(file_get_contents(base_path('tests/Fixtures/Learning/twelve-task-package.json')), true);
    $training = $expanded['sessions'][0]['tasks'][0];
    $training['instruction'] = 'Выберите реплику для новой ситуации.';
    $expanded['sessions'][0]['training_tasks'] = ['dialogue' => [$training], 'recall' => []];
    [, $updated] = adminImport($this, $expanded);
    expect($updated['version_ids'][0])->toBe($row->id)
        ->and($run->fresh())->toBeNull()
        ->and($row->fresh()->payload['tasks'])->toHaveCount(12);
    $content = $row->fresh()->payload;
    $content['tasks'][11]['instruction'] = 'Обновлённый двенадцатый вопрос';
    $saved = $this->postJson('/admin/daily-practice/sessions/'.$row->id.'/save', ['content' => $content, 'checksum' => $row->fresh()->checksum]);
    $saved->assertOk();
    $this->get('/admin/daily-practice/sessions/'.$row->id)->assertInertia(fn (Assert $p) => $p
        ->has('version.payload.tasks', 12)->where('version.payload.tasks.11.instruction', $content['tasks'][11]['instruction']));
    $this->get('/admin/daily-practice/sessions/'.$row->id.'/preview')->assertOk();
    $export = $this->getJson('/admin/daily-practice/sessions/'.$row->id.'/export')->assertOk()
        ->assertJsonPath('schema_version', 1)->assertJsonPath('sessions.0.version', 1)
        ->assertJsonCount(12, 'sessions.0.tasks')->json();
    expect($export['sessions'][0])->toBe($content)
        ->and($run->fresh())->toBeNull()
        ->and(LearningSession::count())->toBe(2);
    $this->getJson('/admin/daily-practice/imports/'.$updated['batch_id'].'/export')->assertOk()->assertJsonCount(12, 'sessions.0.tasks');
});
