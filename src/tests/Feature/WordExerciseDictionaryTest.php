<?php

use App\Models\Learning\PersonalVocabulary;
use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\Proverb;
use App\Models\User\User;
use App\Models\Word\Word;
use Inertia\Testing\AssertableInertia as Assert;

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

it('shares the homepage exercise dictionary with individual posts and the profile', function () {
    $this->withoutVite();
    $post = Post::create([
        'title' => 'Paris', 'user_id' => $this->owner->id,
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'preview' => 'Paris', 'content' => '<p>Paris !</p>',
    ]);
    $url = route('post.show', $post);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->missing('words')
        ->where('wordTraining.dictionary.source', 'site')->where('wordTraining.words.0.word', 'pomme'));

    $this->actingAs($this->owner);
    foreach ([$url, '/profile'] as $path) {
        $this->get($path)->assertInertia(fn (Assert $page) => $page->missing('words')
            ->where('wordTraining.dictionary.source', 'personal')
            ->where('wordTraining.words.0.word', 'maison')->has('wordTraining.words.0.recordings'));
    }
    $this->from($url)->put('/word/exercise-dictionary', ['source' => 'site'], ['X-Inertia' => 'true'])
        ->assertStatus(303)->assertRedirect($url);
    $this->actingAs($this->owner->fresh())->get('/profile')->assertInertia(fn (Assert $page) => $page
        ->where('wordTraining.dictionary.source', 'site')->where('wordTraining.words.0.word', 'pomme'));
});

it('shows up to seven words on the homepage and remembers changes made there', function () {
    $this->withoutVite();
    Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    foreach (range(1, 13) as $i) {
        Word::create(['word' => "mot {$i}", 'translation' => "слово {$i}"]);
    }
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('wordTraining.dictionary.source', 'site')->where('wordTraining.dictionary.has_personal', false)
        ->has('wordTraining.words', 7)->has('wordTraining.words.0.recordings'));
    foreach (['learning-write', 'test-yourself'] as $exercise) {
        $this->getJson("/word/{$exercise}")->assertOk()->assertJsonCount(10, 'words');
    }

    PersonalVocabulary::factory()->studied(['fr' => 'autre', 'ru' => ['другой']])->create();
    $this->actingAs($this->owner)->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('wordTraining.dictionary.source', 'personal')->has('wordTraining.words', 1)
        ->where('wordTraining.words.0.word', 'maison'));
    $this->from('/')->put('/word/exercise-dictionary', ['source' => 'site'], ['X-Inertia' => 'true'])
        ->assertStatus(303)->assertRedirect('/');
    $this->actingAs($this->owner->fresh())->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('wordTraining.dictionary.source', 'site')->where('wordTraining.dictionary.has_personal', true)
        ->has('wordTraining.words', 7)->where('wordTraining.words', fn ($words) => !$words->contains('word', 'maison')));
    $this->getJson('/word/learning-write')->assertJsonPath('dictionary.source', 'site');
    $this->get('/', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Index/Index',
        'X-Inertia-Partial-Data' => 'wordTraining',
    ])->assertOk()->assertJsonPath('props.wordTraining.dictionary.source', 'site')
        ->assertJsonCount(7, 'props.wordTraining.words')->assertJsonMissingPath('props.posts');

    $this->putJson('/word/exercise-dictionary', ['source' => 'personal'])->assertNoContent();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('wordTraining.words.0.word', 'maison'));
    $this->personalWord->delete();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('wordTraining.dictionary.source', 'site')
        ->where('wordTraining.dictionary.has_personal', false)->has('wordTraining.words', 7));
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
        ->assertJsonCount(2, 'words')->json('words.0');
    expect(array_column($question['answer_options'], 'id'))->toEqualCanonicalizing(array_column($writing, 'id'))
        ->and($question['answer_options'])->toContain($question['answer']);
});

it('uses only marked personal words for the homepage and both trainers including an empty selection', function () {
    $this->withoutVite();
    Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    $this->actingAs($this->owner);
    PersonalVocabulary::factory()->studied(['fr' => 'autre', 'ru' => ['другой']])->create(['is_difficult' => true]);
    $this->putJson('/word/exercise-dictionary', ['source' => 'difficult'])->assertNoContent();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('wordTraining.dictionary.source', 'difficult')
        ->where('wordTraining.dictionary.has_personal', true)->has('wordTraining.words', 0));
    $this->getJson('/word/test-yourself')->assertJsonCount(0, 'words');
    $this->personalWord->update(['is_difficult' => true]);
    PersonalVocabulary::factory()->studied(['fr' => 'ville', 'ru' => ['город']])->create(['user_id' => $this->owner->id]);
    $this->get('/')->assertInertia(fn (Assert $page) => $page->has('wordTraining.words', 1)->where('wordTraining.words.0.word', 'maison'));
    $this->getJson('/word/learning-write')->assertJsonCount(1, 'words')->assertJsonPath('words.0.word', 'maison');
    $this->getJson('/word/test-yourself')->assertJsonCount(1, 'words')->assertJsonPath('words.0.answer.word', 'maison');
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
