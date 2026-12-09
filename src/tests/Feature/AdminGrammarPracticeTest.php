<?php

use App\Models\Grammar;
use App\Models\User\Rang;
use App\Models\User\User;
use Database\Seeders\GrammarPracticeSeeder;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $rank = Rang::create(['alias' => 'administrator', 'title' => 'Администратор']);
    $this->actingAs(User::factory()->create(['rang_id' => $rank->id]));
});

it('counts the public practice rules and examples for each grammar topic', function () {
    $article = ['description' => 'Описание', 'content' => '<p>Текст</p>', 'source' => 'Учебник'];
    Grammar::forceCreate(['id' => 1, 'title' => 'Артикли'] + $article);
    Grammar::forceCreate(['id' => 90001, 'title' => 'Тема без упражнений'] + $article);
    $this->seed(GrammarPracticeSeeder::class);

    $rules = $this->get(route('grammar.show', 1))->assertOk()->viewData('page')['props']['exercises'];
    $examples = array_sum(array_map('count', array_column($rules, 'examples')));
    expect(count($rules))->toBeGreaterThan(0)->and($examples)->toBeGreaterThan(count($rules));

    $this->get(route('admin.grammars'))->assertInertia(fn (Assert $page) => $page
        ->component('Grammar/Grammars', false)
        ->where('grammars', fn ($rows) => $rows->pluck('practice', 'id')->all() == [
            1 => ['rules' => count($rules), 'examples' => $examples],
            90001 => ['rules' => 0, 'examples' => 0],
        ]));
});

it('imports every original exercise field and order and accepts each bank in the editor', function () {
    foreach (range(1, 15) as $id) {
        Grammar::forceCreate(['id' => $id, 'title' => "Тема $id", 'description' => 'Описание', 'content' => 'Текст', 'source' => 'Учебник']);
    }
    $this->seed(GrammarPracticeSeeder::class);
    foreach (range(1, 15) as $id) {
        $expected = File::json(resource_path("grammar/$id.json"), JSON_THROW_ON_ERROR);
        $rules = $this->get(route('grammar.show', $id))->assertOk()->viewData('page')['props']['exercises'];
        expect($rules)->toEqual($expected);
        $this->putJson(route('admin.grammars.exercises.update', $id), ['rules' => $rules, 'revision' => 0])
            ->assertOk()->assertJsonPath('revision', 1);
    }
});

it('publishes the saved exercises and rejects invalid or stale edits without erasing them', function () {
    $topic = Grammar::create(['title' => 'Артикли', 'description' => 'Описание', 'content' => 'Статья', 'source' => 'Учебник']);
    $url = route('admin.grammars.exercises.update', $topic);
    $rule = ['instruction' => 'Выберите артикль.', 'explanation' => 'Мужской род.', 'choices' => ['un', 'une'],
        'examples' => [['prompt' => '___ livre', 'answer' => 'Un']]];
    $this->putJson($url, ['revision' => 0, 'rules' => [$rule]])->assertOk()->assertJsonPath('revision', 1);
    $this->get(route('grammar.show', $topic))->assertInertia(fn (Assert $p) => $p
        ->where('exercises.0.examples.0.answer', 'Un')->where('grammarContent.content', 'Статья'));
    $this->get(route('admin.grammars.edit', $topic))->assertInertia(fn (Assert $p) => $p
        ->where('grammar.practice_rules.0.examples.0.answer', 'Un')->where('grammar.practice_revision', 1));
    $this->get(route('admin.grammars'))->assertInertia(fn (Assert $p) => $p->where('grammars.0.practice.examples', 1));

    $invalid = $rule;
    $invalid['examples'][0]['answer'] = 'la';
    $this->putJson($url, ['revision' => 1, 'rules' => [$invalid]])->assertUnprocessable()
        ->assertJsonValidationErrors(['rules.0.examples.0.answer']);
    $this->putJson($url, ['revision' => 0, 'rules' => []])->assertConflict();
    expect($topic->refresh()->practice_rules)->toEqual([$rule]);
    $this->putJson($url, ['revision' => 1, 'rules' => []])->assertOk();
    $this->seed(GrammarPracticeSeeder::class);
    $this->get(route('grammar.show', $topic))->assertInertia(fn (Assert $p) => $p->has('exercises', 0));
});

it('saves the article fields shown by the grammar editor', function () {
    $topic = Grammar::create(['title' => 'Артикли', 'description' => 'Описание', 'content' => '<p>Текст</p>', 'source' => 'Учебник']);
    $fields = ['title' => 'Французские артикли', 'description' => 'Новое описание', 'content' => '<p>Новый текст</p>', 'source' => 'Справочник'];
    $edit = route('admin.grammars.edit', $topic->id);

    $this->post(route('admin.grammars.update', $topic->id), $fields)->assertSessionHasNoErrors()->assertRedirect($edit);
    $this->get($edit)->assertInertia(fn (Assert $page) => $page->component('Grammar/GrammarEdit', false)
        ->where('grammar.title', $fields['title'])->where('grammar.description', $fields['description'])
        ->where('grammar.content', $fields['content'])->where('grammar.source', $fields['source']));
});
