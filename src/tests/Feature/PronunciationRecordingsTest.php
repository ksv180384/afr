<?php

use App\Models\Learning\LearningSession;
use App\Models\Learning\LearningUnit;
use App\Services\Learning\PronunciationCatalog;
use App\Services\Learning\PronunciationRecordings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

it('discovers copied files for normalized French and keeps distinct phrases separate', function () {
    config(['daily_practice.enabled' => true]);
    $public = sys_get_temp_dir().'/afr-recordings-'.Str::uuid();
    app()->usePublicPath($public);
    $texts = ["  L’été   à Paris ! ", "L'e\u{0301}te\u{0301} à Paris !", "L'été à Paris ?"];
    $key = PronunciationRecordings::key($texts[0]);
    $prefix = '/practice-audio/'.substr($key, 0, 2).'/'.$key;
    File::ensureDirectoryExists(dirname($public.$prefix));
    try {
        File::put($public.$prefix.'-paul.mp3', 'test fixture');
        touch($public.$prefix.'-lea.mp3');
        $result = $this->postJson('/daily/api/content/recordings', ['texts' => $texts])->assertOk()->json('files');
        expect($result[0])->toHaveKeys(['paul'])->not->toHaveKey('lea')
            ->and($result[0]['paul'])->toStartWith($prefix.'-paul.mp3?v=')
            ->and($result[1])->toBe($result[0])->and($result[2])->toBe([]);
    } finally {
        File::deleteDirectory($public);
    }
});

it('includes effective lesson variants and deduplicates spoken examples independently of lexeme ids', function () {
    $base = ['id' => 'hello', 'lexeme_key' => 'fr:hello', 'fr' => 'bonjour', 'ru' => ['здравствуйте'],
        'example' => ['fr' => 'Bonjour, Léa !', 'ru' => 'Здравствуй, Леа!']];
    LearningSession::factory()->withContent(['vocabulary' => [$base]])->create();
    LearningSession::factory()->withContent(['vocabulary' => [array_merge($base, ['fr' => 'salut'])]])->create();
    $rows = (new PronunciationCatalog)->rows();
    expect(array_column($rows, 'text'))->toEqualCanonicalizing(['bonjour', 'Bonjour, Léa !', 'salut']);
});

it('keeps recordings shared with higher levels out of catalogue mutations', function () {
    $word = ['id' => 'jour', 'lexeme_key' => 'fr:jour', 'fr' => 'jour', 'ru' => ['день']];
    $sharedTask = ['prompt' => ['audio' => ['text' => 'Quel jour sommes-nous ?', 'lang' => 'fr-FR']]];
    LearningSession::factory()->withContent(['vocabulary' => [
        $word + ['example' => ['fr' => 'Quel jour ?', 'ru' => 'Какой день?']],
    ], 'tasks' => [$sharedTask]])->create();
    LearningSession::factory()->withContent(['vocabulary' => [$word], 'tasks' => [$sharedTask]])->create([
        'level' => 'C1', 'unit_id' => LearningUnit::factory()->state(['level' => 'C1']),
    ]);
    expect(array_column((new PronunciationCatalog)->rows(), 'text'))->toBe(['Quel jour ?']);
});

it('indexes complete French prompts from lesson and review tasks using the playback key', function () {
    $dialogue = '— Votre prénom, s’il vous plaît. — Hugo. — Merci, Hugo.';
    $word = ['id' => 'prenom', 'lexeme_key' => 'fr:prenom', 'fr' => 'le prénom', 'ru' => ['личное имя'],
        'review_items' => [['prompt' => ['audio' => ['text' => 'Comment vous appelez-vous ?', 'lang' => 'fr-FR']]]]];
    LearningSession::factory()->withContent(['vocabulary' => [$word], 'tasks' => [
        ['prompt' => ['text' => 'Послушайте разговор.', 'audio' => ['text' => $dialogue, 'lang' => 'fr-FR', 'asset_id' => null]]],
        ['prompt' => ['audio' => ['text' => str_replace('’', "'", $dialogue)]]],
        ['prompt' => ['audio' => ['text' => 'Déjà enregistré.', 'asset_id' => 'attached-mp3']]],
        ['prompt' => ['audio' => ['text' => 'Your name?', 'lang' => 'en-US']]],
        ['prompt' => ['text' => 'Без аудио']],
    ]])->create();

    $rows = (new PronunciationCatalog)->rows();
    expect(array_column($rows, 'text'))->toEqualCanonicalizing(['le prénom', $dialogue, 'Comment vous appelez-vous ?'])
        ->and($rows[PronunciationRecordings::key($dialogue)]['text'])->toBe($dialogue);
});

it('queues only missing voices in bulk and can regenerate a single selected take locally', function () {
    app()->instance('env', 'local');
    \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    $route = '/admin/daily-practice/pronunciation';
    Http::fake(['http://pronunciation:8080/jobs/remove-recordings' => Http::response(['removed' => 1]),
        'http://pronunciation:8080/jobs/stop' => Http::response(['stopped' => 3]),
        'http://pronunciation:8080/jobs' => Http::response(['added' => 1], 202)]);
    $this->postJson($route.'/generate', ['mode' => 'missing'])->assertUnauthorized();
    $this->postJson($route.'/stop')->assertUnauthorized();
    $rank = \App\Models\User\Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->actingAs(\App\Models\User\User::factory()->create(['rang_id' => $rank->id]));
    $dialogue = '— Votre prénom, s’il vous plaît. — Hugo. — Merci, Hugo.';
    LearningSession::factory()->withContent(['tasks' => [
        ['prompt' => ['audio' => ['text' => $dialogue, 'lang' => 'fr-FR']]],
    ]])->create();
    $this->withoutVite();
    $this->get($route)->assertOk()->assertInertia(fn ($page) => $page->component('DailySession/Pronunciation')
        ->where('rows.0.text', $dialogue)->where('local_pronunciation', true));
    $key = PronunciationRecordings::key($dialogue);
    $spoken = PronunciationRecordings::text($dialogue);
    $root = sys_get_temp_dir().'/afr-generation-'.Str::uuid();
    app()->usePublicPath($root);
    $folder = $root.'/practice-audio/'.substr($key, 0, 2);
    File::ensureDirectoryExists($folder);
    try {
        File::put($folder.'/'.$key.'-lea.mp3', 'existing');
        $this->postJson($route.'/generate', ['mode' => 'missing'])->assertAccepted();
        Http::assertSent(fn ($r) => $r['items'] === [['text' => $spoken, 'voices' => ['paul']]] && ! $r['replace'] && $r['model'] === 'drama-3');
        $this->postJson('/daily/api/content/recordings', ['texts' => [$dialogue]])->assertOk()
            ->assertJsonPath('files.0.lea', fn ($url) => str_contains($url, $key.'-lea.mp3'))
            ->assertJsonMissingPath('files.0.paul');
        $this->postJson($route.'/stop')->assertOk()->assertJsonPath('stopped', 3);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/jobs/stop'));
        expect(File::get($folder.'/'.$key.'-lea.mp3'))->toBe('existing');
        $this->postJson($route.'/generate', ['key' => $key, 'mode' => 'replace', 'voice' => 'lea', 'model' => 'qwen3-tts'])->assertAccepted();
        Http::assertSent(fn ($r) => ($r['items'] ?? null) === [['text' => $spoken, 'voices' => ['lea']]] && $r['replace'] && $r['model'] === 'qwen3-tts');
        $this->postJson($route.'/generate', ['mode' => 'replace'])->assertUnprocessable();
        $this->postJson($route.'/generate', ['mode' => 'replace', 'confirmed' => true, 'model' => 'unknown'])->assertUnprocessable();
        $this->postJson($route.'/generate', ['mode' => 'replace', 'confirmed' => true, 'model' => 'drama-3'])->assertAccepted();
        Http::assertSent(fn ($r) => ($r['items'] ?? null) === [['text' => $spoken, 'voices' => ['lea', 'paul']]] && $r['replace'] && $r['model'] === 'drama-3');
        $this->postJson($route.'/remove-recordings')->assertUnprocessable();
        $this->postJson($route.'/remove-recordings', ['confirmed' => true])->assertOk()->assertJsonPath('removed', 1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/remove-recordings') && $r['keys'] === [$key]);
    } finally {
        File::deleteDirectory($root);
    }
});

it('can poll the queue and renew an expired CSRF token before retrying generation', function () {
    app()->instance('env', 'local');
    \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    $route = '/admin/daily-practice/pronunciation';
    Http::fake(fn ($request) => $request->method() === 'GET'
        ? Http::response(['pending' => 0, 'failed' => 0, 'jobs' => []])
        : Http::response(['added' => 0], 202));
    $this->getJson($route.'/status')->assertUnauthorized();
    $rank = \App\Models\User\Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->actingAs(\App\Models\User\User::factory()->create(['rang_id' => $rank->id]));

    $this->postJson($route.'/generate', ['mode' => 'missing'], ['X-XSRF-TOKEN' => 'expired'])
        ->assertStatus(419)->assertJsonPath('code', 'session_expired');
    Http::assertNothingSent();
    $status = $this->getJson($route.'/status')->assertOk()->assertJsonPath('jobs', [])->assertCookie('XSRF-TOKEN');
    $token = $status->getCookie('XSRF-TOKEN', decrypt: false)->getValue();
    $this->postJson($route.'/generate', ['mode' => 'missing'], ['X-XSRF-TOKEN' => $token])
        ->assertAccepted()->assertJsonPath('added', 0);
    Http::assertSentCount(2);
});

it('counts recordings outside the requested page while the bulk queue is still running', function () {
    app()->instance('env', 'local');
    \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/daily_practice_admin.php'));
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    $rank = \App\Models\User\Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->actingAs(\App\Models\User\User::factory()->create(['rang_id' => $rank->id]));
    LearningSession::factory()->withContent(['vocabulary' => [
        ['id' => 'bonjour', 'lexeme_key' => 'fr:bonjour', 'fr' => 'bonjour', 'ru' => ['здравствуйте']],
        ['id' => 'salut', 'lexeme_key' => 'fr:salut', 'fr' => 'salut', 'ru' => ['привет']],
    ]])->create();
    Http::fake(['http://pronunciation:8080/jobs*' => Http::response(['pending' => 2, 'failed' => 0, 'jobs' => []])]);

    $root = sys_get_temp_dir().'/afr-coverage-'.Str::uuid();
    app()->usePublicPath($root);
    $visible = PronunciationRecordings::key('bonjour');
    $offPage = PronunciationRecordings::key('salut');
    $prefix = $root.'/practice-audio/'.substr($offPage, 0, 2).'/'.$offPage;
    File::ensureDirectoryExists(dirname($prefix));
    $url = '/admin/daily-practice/pronunciation/status';
    try {
        File::put($prefix.'-lea.mp3', 'test fixture');
        $this->getJson($url.'?'.http_build_query(['keys' => [$visible]]))->assertOk()
            ->assertJsonPath('pending', 2)
            ->assertJsonPath('coverage', ['ready' => 0, 'total' => 2]);

        File::put($prefix.'-paul.mp3', 'test fixture');
        $this->postJson($url, ['keys' => [$visible]])->assertOk()
            ->assertJsonPath('pending', 2)
            ->assertJsonPath('coverage', ['ready' => 1, 'total' => 2])
            ->assertJsonPath('files', [$visible => []]);
        $this->postJson($url, ['keys' => []])->assertOk()
            ->assertJsonPath('coverage', ['ready' => 1, 'total' => 2])
            ->assertJsonPath('files', []);
    } finally {
        File::deleteDirectory($root);
    }
});

it('shows administrators the files on the host and keeps generation local', function () {
    Http::fake();
    $route = '/admin/daily-practice/pronunciation';
    $this->getJson($route)->assertUnauthorized();
    $rank = \App\Models\User\Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->actingAs(\App\Models\User\User::factory()->create(['rang_id' => $rank->id]));
    $this->withoutVite();
    $word = ['id' => 'merci', 'lexeme_key' => 'fr:merci', 'fr' => 'merci', 'ru' => ['спасибо']];
    LearningSession::factory()->withContent(['vocabulary' => [$word]])->create();

    $public = sys_get_temp_dir().'/afr-hosted-recordings-'.Str::uuid();
    app()->usePublicPath($public);
    $key = PronunciationRecordings::key('merci');
    $path = '/practice-audio/'.substr($key, 0, 2).'/'.$key.'-lea.mp3';
    File::ensureDirectoryExists(dirname($public.$path));
    try {
        File::put($public.$path, 'existing');
        $this->get($route)->assertOk()->assertInertia(fn ($page) => $page->component('DailySession/Pronunciation')
            ->where('local_pronunciation', false)->where('rows.0.text', 'merci')
            ->where('rows.0.files.lea', fn ($url) => str_starts_with($url, $path.'?v='))
            ->missing('rows.0.files.paul'));
        $this->postJson($route.'/generate', ['mode' => 'missing'])->assertNotFound();
        $this->postJson($route.'/stop')->assertNotFound();
        $this->postJson($route.'/remove-recordings', ['confirmed' => true])->assertNotFound();
        $this->postJson($route.'/status')->assertNotFound();
        $this->getJson($route.'/status')->assertNotFound();
        Http::assertNothingSent();
    } finally {
        File::deleteDirectory($public);
    }
});
