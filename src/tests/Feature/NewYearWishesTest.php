<?php

use App\Models\Proverb;
use App\Models\User\Rang;
use App\Models\User\User;
use App\Support\NewYearWishes;
use App\Support\SiteThemes;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    config(['cache.stores.file.lock_path' => Storage::disk('local')->path('locks')]);
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->admin = User::factory()->create(['rang_id' => $rank->id]);
    $this->url = '/admin/new-year-wishes';
    $this->wish = ['text' => 'Bonne année à toute la famille !', 'translation' => 'С Новым годом всю семью!'];
});

it('keeps one cycle of 64 translated wishes across both festive themes without repeating at the boundary', function () {
    $catalog = app(NewYearWishes::class)->catalog();
    $translations = array_column($catalog, 'translation', 'text');
    expect($catalog)->toHaveCount(64)
        ->and($translations)->toHaveCount(64)
        ->and(array_unique($translations))->toHaveCount(64);

    $last = null;
    for ($cycle = 0; $cycle < 2; $cycle++) {
        $unseen = $translations;
        foreach (array_keys($catalog) as $index) {
            if ($index === 32) {
                app(SiteThemes::class)->activate($cycle === 0 ? 'avant-nouvel-an' : 'nouvel-an');
            }
            $path = $index % 2 === 0 ? '/' : '/privacy-policy';
            $wish = $this->get($path)->assertOk()->viewData('page')['props']['proverb'];
            expect($wish['text'])->not->toBe($last)
                ->and($unseen[$wish['text']] ?? null)->toBe($wish['translation']);
            $last = $wish['text'];
            unset($unseen[$last]);
        }
        expect($unseen)->toBeEmpty();
    }

    Storage::disk('local')->assertMissing('new-year-wishes.json');
});

it('adds only new wishes to a legacy list and keeps admin edits, translations and deletions', function () {
    $service = app(NewYearWishes::class);
    $defaults = $service->catalog();
    $legacy = [
        'initial-0' => $this->wish,
        'custom' => ['text' => $defaults[16]['text'], 'translation' => 'Свой перевод'],
    ];
    Storage::disk('local')->put('new-year-wishes.json', json_encode($legacy));
    $rows = $service->catalog();
    expect($rows)->toHaveCount(49)
        ->and($rows[0])->toBe(['id' => 'initial-0'] + $this->wish)
        ->and($rows[1])->toBe(['id' => 'custom'] + $legacy['custom'])
        ->and(array_slice($rows, 2))->toBe(array_slice($defaults, 17));

    $service->delete($rows[2]['id']);
    $service->delete('custom');
    expect($service->catalog())->toBe([$rows[0], ...array_slice($rows, 3)]);
    Storage::disk('local')->put('new-year-wishes.json', '[]');
    expect($service->catalog())->toBeEmpty()->and($service->random())->toBeNull();
});

it('uses the current admin list even when the previous selection was removed', function () {
    $service = app(NewYearWishes::class);
    $service->random();
    Storage::disk('local')->put('new-year-wishes.json', '[]');
    $service->save($this->wish);
    $only = ['type' => 'new-year-wish'] + $this->wish;
    expect($service->random())->toBe($only)->and($service->random())->toBe($only);

    $other = ['text' => 'Bonne année aux amis !', 'translation' => 'С Новым годом, друзья!'];
    $service->save($other);
    expect($service->random())->toBe(['type' => 'new-year-wish'] + $other)
        ->and($service->random())->toBe($only);
});

it('restricts the catalog and all changes to administrators', function () {
    $id = app(NewYearWishes::class)->catalog()[0]['id'];
    foreach (['login', 'index'] as $redirect) {
        if ($redirect === 'index') {
            $this->actingAs(User::factory()->create());
        }
        $this->get($this->url)->assertRedirect(route($redirect));
        $this->post($this->url, $this->wish)->assertRedirect(route($redirect));
        $this->put($this->url.'/'.$id, $this->wish)->assertRedirect(route($redirect));
        $this->delete($this->url.'/'.$id)->assertRedirect(route($redirect));
    }
    Storage::disk('local')->assertMissing('new-year-wishes.json');
});

it('edits the initial wishes and manages new translations without activating the theme', function () {
    app(SiteThemes::class)->activate('default');
    $this->actingAs($this->admin)->get($this->url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('NewYearWishes')->has('wishes', 64)
            ->where('wishes.0.text', 'Bonne année et bonne santé !')
            ->where('wishes.0.translation', 'С Новым годом! Крепкого вам здоровья!'));
    Storage::disk('local')->assertMissing('new-year-wishes.json');
    $initial = app(NewYearWishes::class)->catalog();
    $first = $this->url.'/'.$initial[0]['id'];
    $this->put($first, $this->wish)->assertRedirect($this->url)->assertSessionHasNoErrors();
    $new = ['text' => 'À une belle année !', 'translation' => 'За прекрасный год!'];
    $this->post($this->url, $new + ['id' => $initial[0]['id']])->assertRedirect($this->url)->assertSessionHasNoErrors();
    $rows = app(NewYearWishes::class)->catalog();
    expect($rows)->toHaveCount(count($initial) + 1)
        ->and($rows[0])->toMatchArray($new)
        ->and($rows[1])->toBe(['id' => $initial[0]['id']] + $this->wish);

    $added = $this->url.'/'.$rows[0]['id'];
    $this->delete($first)->assertRedirect($this->url)->assertSessionHasNoErrors();
    $this->put($first, $new)->assertSessionHasErrors('wish');
    $this->put($added, $this->wish)->assertRedirect($this->url)->assertSessionHasNoErrors();
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->has('wishes', count($initial))
        ->where('wishes.0.text', $this->wish['text'])->where('wishes.0.translation', $this->wish['translation']));
    $this->delete($added)->assertRedirect($this->url)->assertSessionHasNoErrors();
    expect(app(NewYearWishes::class)->catalog())->toBe(array_slice($initial, 1))
        ->and(app(SiteThemes::class)->catalog()['active'])->toBe('default');
});

it('requires both strings on create and update and leaves the saved list intact on validation errors', function () {
    $this->actingAs($this->admin);
    $this->post($this->url, ['text' => '  '])->assertSessionHasErrors(['text', 'translation']);
    $this->post($this->url, ['text' => ['Salut'], 'translation' => '  '])->assertSessionHasErrors(['text', 'translation']);
    $this->post($this->url, $this->wish)->assertSessionHasNoErrors();
    $rows = app(NewYearWishes::class)->catalog();
    $this->put($this->url.'/'.$rows[0]['id'], ['text' => str_repeat('é', 301), 'translation' => null])
        ->assertSessionHasErrors(['text', 'translation']);
    expect(app(NewYearWishes::class)->catalog())->toBe($rows);
});

it('keeps an empty list empty, then shows only the saved pair to visitors in the New Year theme', function () {
    $proverb = Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    $this->actingAs($this->admin);
    foreach (app(NewYearWishes::class)->catalog() as $row) {
        $this->delete($this->url.'/'.$row['id'])->assertRedirect($this->url)->assertSessionHasNoErrors();
    }
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->has('wishes', 0));
    $this->app['auth']->guard()->logout();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('proverb', null));

    $this->actingAs($this->admin)->post($this->url, $this->wish)->assertSessionHasNoErrors();
    $this->app['auth']->guard()->logout();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->missing('wishes')->where('proverb', ['type' => 'new-year-wish'] + $this->wish));
    app(SiteThemes::class)->activate('default');
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('proverb.id', $proverb->id));
});

it('hides the public card and protects unreadable wishes against overwrites', function () {
    Storage::disk('local')->put('new-year-wishes.json', '{');
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('proverb', null));
    $this->actingAs($this->admin)->get($this->url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('wishes', null));
    $this->post($this->url, $this->wish)->assertSessionHasErrors('wish');
    expect(Storage::disk('local')->get('new-year-wishes.json'))->toBe('{');
});
