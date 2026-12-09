<?php

use App\Models\Learning\LearningSession;
use App\Models\Learning\LearningUnit;
use App\Models\User\Rang;
use App\Models\User\User;
use App\Models\Word\Word;
use App\Services\Learning\PronunciationRecordings;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    $this->audioRoot = sys_get_temp_dir().'/afr-dictionary-'.Str::uuid();
    app()->usePublicPath($this->audioRoot);
    $this->word = Word::create(['word' => 'à bientôt', 'translation' => 'до встречи']);
    $this->key = PronunciationRecordings::key($this->word->word);
    $this->path = '/practice-audio/'.substr($this->key, 0, 2).'/'.$this->key.'-paul.mp3';
    File::ensureDirectoryExists(dirname($this->audioRoot.$this->path));
    File::put($this->audioRoot.$this->path, 'existing recording');
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->admin = User::factory()->create(['rang_id' => $rank->id]);
});

afterEach(function () {
    File::deleteDirectory($this->audioRoot);
});

it('serves the same existing French recording in both dictionaries and the word card without a worker', function () {
    Http::fake();
    foreach (['fr', 'ru'] as $lang) {
        $this->get('/dictionary?lang='.$lang)->assertOk()->assertInertia(fn ($page) => $page
            ->where('dictionaryWords.0.word', $lang === 'ru' ? 'до встречи' : 'à bientôt')
            ->where('dictionaryWords.0.recordings.paul', fn ($url) => str_starts_with($url, $this->path.'?v='))
            ->missing('dictionaryWords.0.recordings.lea'));
    }
    $this->get('/dictionary/word/'.$this->word->id)->assertOk()->assertInertia(fn ($page) => $page
        ->where('word.recordings.paul', fn ($url) => str_starts_with($url, $this->path.'?v=')));
    $this->actingAs($this->admin);
    $this->get('/admin/dictionary?text='.urlencode('à bientôt'))->assertInertia(fn ($page) => $page
        ->has('words', 1)->where('words.0.voice_count', 1));
    $this->get('/admin/dictionary?text=introuvable')->assertInertia(fn ($page) => $page->has('words', 0));
    $this->get('/admin/dictionary/edit/'.$this->word->id)->assertInertia(fn ($page) => $page
        ->where('rows.0.text', 'à bientôt')->where('local_pronunciation', false));
    $this->postJson('/admin/dictionary/pronunciation/generate', ['mode' => 'missing'])->assertNotFound();
    $this->word->update(['word' => 'salut']);
    $this->get('/dictionary/word/'.$this->word->id)->assertInertia(fn ($page) => $page->has('word.recordings', 0));
    Http::assertNothingSent();
});

it('queues dictionary words locally with the chosen model and respects the selected word and shared recordings', function () {
    app()->instance('env', 'local');
    Route::middleware('web')->group(base_path('routes/web.php'));
    $this->withoutMiddleware(ValidateCsrfToken::class);
    $base = '/admin/dictionary/pronunciation';
    $this->postJson($base.'/generate', ['mode' => 'missing'])->assertUnauthorized();
    $this->actingAs($this->admin);

    Word::create(['word' => 'à  bientôt', 'translation' => 'до скорого']);
    $other = Word::create(['word' => 'merci', 'translation' => 'спасибо']);
    $protected = Word::create(['word' => 'ouvrage', 'translation' => 'произведение']);
    LearningSession::factory()->withContent(['vocabulary' => [
        ['id' => 'book', 'lexeme_key' => 'fr:book', 'fr' => 'ouvrage', 'ru' => ['произведение']],
    ]])->create(['level' => 'C1', 'unit_id' => LearningUnit::factory()->state(['level' => 'C1'])]);

    Http::fake(fn ($request) => $request->method() === 'GET'
        ? Http::response(['pending' => 6, 'failed' => 2, 'jobs' => [['key' => $this->key, 'voice' => 'lea', 'error' => null]]])
        : Http::response(['added' => 1], 202));
    $this->get($base)->assertInertia(fn ($page) => $page->where('dictionary', true)->has('rows', 2));
    $this->get('/admin/dictionary/edit/'.$protected->id)->assertInertia(fn ($page) => $page->where('rows.0.read_only', true));
    $this->postJson($base.'/generate', ['mode' => 'missing', 'model' => 'qwen3-tts'])->assertAccepted();
    Http::assertSent(fn ($request) => $request['model'] === 'qwen3-tts' && collect($request['items'])->pluck('voices', 'text')->all() == [
        'à bientôt' => ['lea'], 'merci' => ['lea', 'paul'],
    ]);
    $this->postJson($base.'/generate/'.$this->word->id, ['key' => $this->key, 'voice' => 'paul', 'mode' => 'replace', 'model' => 'drama-3'])->assertAccepted();
    Http::assertSent(fn ($request) => $request['model'] === 'drama-3' && $request['replace']
        && $request['items'] === [['text' => 'à bientôt', 'voices' => ['paul']]]);
    $this->postJson($base.'/generate/'.$other->id, ['key' => $this->key, 'mode' => 'missing'])->assertNotFound();
    $this->postJson($base.'/generate', ['key' => PronunciationRecordings::key('ouvrage'), 'mode' => 'replace'])->assertNotFound();
    $this->getJson($base.'/status/'.$this->word->id.'?'.http_build_query(['keys' => [$this->key]]))
        ->assertOk()->assertJsonPath('pending', 1)->assertJsonPath('failed', 0)
        ->assertJsonPath('coverage', ['ready' => 0, 'total' => 1]);
});
