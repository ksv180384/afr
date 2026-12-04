<?php

use App\Models\Learning\PersonalVocabulary;
use App\Models\User\User;
use App\Models\Word\Word;

beforeEach(function () {
    Word::create(['word' => 'pomme', 'translation' => 'яблоко']);
    $this->owner = User::factory()->create();
    $this->personalWord = PersonalVocabulary::factory()->studied([
        'fr' => 'maison', 'ru' => ['дом', 'жилище'], 'transcription_ru' => 'мэзон',
    ])->create(['user_id' => $this->owner->id]);
});

it('serves the site dictionary to guests and accounts without words', function () {
    $this->putJson('/word/exercise-dictionary', ['source' => 'personal'])->assertUnauthorized();
    $emptyAccount = User::factory()->create();
    foreach ([null, $emptyAccount] as $user) {
        if ($user) {
            $this->actingAs($user);
        }
        foreach (['learning-write' => 'words.0.word', 'test-yourself' => 'words.0.answer.word'] as $mode => $path) {
            $this->getJson("/word/{$mode}?source=personal&user_id={$this->owner->id}")
                ->assertOk()->assertJsonPath('dictionary.source', 'site')
                ->assertJsonPath('dictionary.has_personal', false)->assertJsonPath($path, 'pomme');
        }
    }
});

it('uses only the current account’s words for writing, listening and answer options', function () {
    PersonalVocabulary::factory()->studied(['fr' => 'autre', 'ru' => ['другой']])->create();
    PersonalVocabulary::factory()->studied(['fr' => 'ville', 'ru' => ['город']])
        ->create(['user_id' => $this->owner->id]);
    $this->actingAs($this->owner);
    $writing = $this->getJson('/word/learning-write')->assertOk()
        ->assertJsonPath('dictionary.source', 'personal')->assertJsonPath('dictionary.has_personal', true)
        ->assertJsonFragment(['id' => $this->personalWord->id, 'word' => 'maison',
            'translation' => 'дом / жилище', 'transcription' => 'мэзон'])->json('words');
    expect(array_column($writing, 'word'))->toEqualCanonicalizing(['maison', 'ville']);
    $question = $this->getJson('/word/test-yourself')->assertOk()->assertJsonPath('dictionary.source', 'personal')
        ->assertJsonCount(1, 'words')->json('words.0');
    expect($question['answer_options'])->toEqualCanonicalizing($writing)
        ->and($question['answer_options'])->toContain($question['answer']);
});

it('remembers one dictionary for both exercises and falls back when the last word is removed', function () {
    $this->actingAs($this->owner);
    $this->putJson('/word/exercise-dictionary', ['source' => 'site'])->assertNoContent();
    $this->putJson('/word/exercise-dictionary', ['source' => 'unknown'])->assertUnprocessable();
    $this->actingAs($this->owner->fresh());
    $this->getJson('/word/learning-write')->assertJsonPath('words.0.word', 'pomme')
        ->assertJsonPath('dictionary.source', 'site')->assertJsonPath('dictionary.has_personal', true);
    $this->getJson('/word/test-yourself')->assertJsonPath('words.0.answer_options.0.word', 'pomme');

    $this->putJson('/word/exercise-dictionary', ['source' => 'personal'])->assertNoContent();
    $this->actingAs($this->owner->fresh());
    $this->getJson('/word/learning-write')->assertJsonPath('words.0.word', 'maison');
    $this->getJson('/word/test-yourself')->assertJsonPath('words.0.answer.word', 'maison');
    $this->personalWord->delete();
    $this->getJson('/word/learning-write')->assertJsonPath('dictionary.source', 'site')
        ->assertJsonPath('dictionary.has_personal', false)->assertJsonPath('words.0.word', 'pomme');
});
