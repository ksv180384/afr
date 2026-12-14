<?php

use App\Models\User\User;
use App\Models\Word\Word;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

it('serves the game page to guests', function () {
    $this->withoutVite()->get('/games/falling-translations')->assertOk();
});

it('provides a complete game without reading or writing player results', function (bool $signedIn, int $limit) {
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }
    foreach (range(1, 45) as $i) {
        Word::create(['word' => "mot $i", 'translation' => "слово $i, второе значение"]);
    }
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $response = $this->getJson("/api/v1/games/falling-translations/questions?word_limit=$limit")
        ->assertOk()->assertJsonCount($limit, 'questions');

    expect(array_keys($response->json()))->toBe(['questions']);
    expect(implode(' ', $queries))->not->toContain('game_sessions');
    $this->assertDatabaseCount('game_sessions', 0);

    $questions = collect($response->json('questions'));
    expect($questions->pluck('word.text')->unique())->toHaveCount($limit);
    $durations = [14000, 12800, 12800, 11600, 11600, 10400, 10400, 9200, 9200, 8000];
    foreach ($questions as $index => $question) {
        $level = intdiv($index, 4) + 1;
        $options = collect($question['options']);
        $count = 3 + intdiv($index, 8);
        expect($question['level'])->toBe($level)
            ->and($question['duration_ms'])->toBe($durations[$level - 1])
            ->and($options)->toHaveCount($count)
            ->and($options->pluck('text')->unique())->toHaveCount($count)
            ->and($options->firstWhere('id', $question['word']['id'])['text'])
            ->toBe(str_replace('mot ', 'слово ', $question['word']['text']));
    }
})->with([[false, 10], [false, 40], [true, 10], [true, 40]]);

it('defaults to a sprint and rejects unsupported lengths', function () {
    foreach (range(1, 10) as $i) {
        Word::create(['word' => "mot $i", 'translation' => "слово $i"]);
    }
    $path = '/api/v1/games/falling-translations/questions';
    $this->getJson($path)->assertOk()->assertJsonCount(10, 'questions');
    $this->getJson("$path?word_limit=11")->assertUnprocessable()->assertJsonValidationErrors('word_limit');
    $this->getJson("$path?word_limit=40")->assertUnprocessable();
});

it('no longer accepts game sessions or answers even when signed in', function () {
    $this->actingAs(User::factory()->create());
    $base = '/api/v1/games/falling-translations/sessions';
    foreach (['', '/1/next', '/1/answer', '/1/finish'] as $suffix) {
        $this->postJson($base.$suffix)->assertNotFound();
    }
    $this->assertDatabaseCount('game_sessions', 0);
});
