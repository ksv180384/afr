<?php

use App\Models\Proverb;
use App\Models\User\Rang;
use App\Models\User\User;
use App\Support\SiteThemes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    config(['cache.stores.file.lock_path' => Storage::disk('local')->path('locks')]);
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->admin = User::factory()->create(['rang_id' => $rank->id]);
    $this->colors = [
        'name' => 'Весна', 'header' => '#224433', 'button' => '#ffcc66', 'background' => '#ddffea',
    ];
});

it('only lets administrators manage the site theme', function () {
    $this->get('/admin/themes')->assertRedirect(route('login'));
    $this->post('/admin/themes', $this->colors)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create());
    $this->get('/admin/themes')->assertRedirect(route('index'));
    $this->put('/admin/themes/active', ['id' => 'default'])->assertRedirect(route('index'));
    $this->post('/admin/themes', $this->colors)->assertRedirect(route('index'));
    Storage::disk('local')->assertMissing('site-themes.json');
});

it('renders winter on first use and switches it off and on globally, outside the admin layout', function () {
    Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    $winter = $this->get('/grammar')->assertOk()->assertSee('data-afr-theme="nouvel-an"', false);
    $version = $winter->viewData('page')['version'];
    $this->actingAs($this->admin)->get('/admin/themes')->assertOk()
        ->assertDontSee('data-afr-theme=', false)
        ->assertInertia(fn (Assert $page) => $page->component('System/Themes')
            ->where('active', 'nouvel-an')->has('themes', 3)
            ->where('themes.1.id', 'avant-nouvel-an')->where('themes.1.newYearWishes', true)
            ->where('themes.2.id', 'nouvel-an')->where('themes.2.newYearWishes', true));
    $this->put('/admin/themes/active', ['id' => 'avant-nouvel-an'])->assertRedirect('/admin/themes');
    $this->get('/grammar', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', url('/grammar'));
    $winter = $this->get('/grammar')->assertOk()->assertSee('data-afr-theme="avant-nouvel-an"', false);
    $version = $winter->viewData('page')['version'];
    $this->put('/admin/themes/active', ['id' => 'default'])->assertRedirect('/admin/themes');
    $this->get('/grammar', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', url('/grammar'));
    $this->app['auth']->guard()->logout();
    $plain = $this->get('/grammar')->assertOk()->assertDontSee('data-afr-theme=', false);
    $this->get('/grammar', ['X-Inertia' => 'true', 'X-Inertia-Version' => $plain->viewData('page')['version']])
        ->assertOk()->assertJsonMissingPath('props.themes');
    $this->actingAs($this->admin)->put('/admin/themes/active', ['id' => 'nouvel-an'])
        ->assertRedirect('/admin/themes');
    $this->get('/')->assertOk()->assertSee('data-afr-theme="nouvel-an"', false);
});

it('sends a translated wish without querying proverbs in either festive theme', function (string $style) {
    $themes = app(SiteThemes::class);
    $themes->activate($style);
    DB::enableQueryLog();
    foreach (['/', '/privacy-policy'] as $path) {
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('proverb', 3)
            ->where('proverb.type', 'new-year-wish')
            ->where('proverb.text', fn ($value) => is_string($value) && str_contains($value, '!'))
            ->where('proverb.translation', fn ($value) => is_string($value) && preg_match('/[а-яё]/iu', $value) === 1));
    }
    expect(implode(' ', array_column(DB::getQueryLog(), 'query')))->not->toContain('proverbs');
    DB::disableQueryLog();

    $proverb = Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    $themes->save($this->colors);
    $custom = collect($themes->catalog()['themes'])->firstWhere('custom', true);
    foreach (['default', $custom['id']] as $id) {
        $themes->activate($id);
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('proverb.id', $proverb->id)->where('proverb.text', $proverb->text)
            ->where('proverb.translation', $proverb->translation)->missing('proverb.type'));
    }
})->with(['avant-nouvel-an', 'nouvel-an']);

it('creates an inactive palette, edits it, and protects the active choice from deletion', function () {
    $this->actingAs($this->admin)->post('/admin/themes', $this->colors)
        ->assertRedirect('/admin/themes')->assertSessionHasNoErrors();
    $catalog = app(SiteThemes::class)->catalog();
    $id = collect($catalog['themes'])->firstWhere('custom', true)['id'];
    expect($catalog['active'])->toBe('nouvel-an');
    $this->post('/admin/themes', $this->colors)->assertSessionHasErrors('name');
    $this->put('/admin/themes/active', ['id' => $id])->assertRedirect('/admin/themes');
    $this->get('/grammar')->assertSee('data-afr-theme="palette"', false)
        ->assertSee('--theme-header: #224433;', false)->assertSee('--theme-header-text: #fff;', false)
        ->assertSee('--theme-button-text: #000;', false)->assertDontSee('data-afr-theme="nouvel-an"', false);
    $this->put('/admin/themes/'.$id, ['header' => '#ffffff'] + $this->colors)
        ->assertRedirect('/admin/themes')->assertSessionHasNoErrors();
    $this->get('/grammar')->assertSee('--theme-header: #ffffff;', false)->assertSee('--theme-header-text: #000;', false);
    $this->delete('/admin/themes/'.$id)->assertSessionHasErrors('theme');
    $this->put('/admin/themes/active', ['id' => 'default']);
    $this->delete('/admin/themes/'.$id)->assertRedirect('/admin/themes');
    expect(app(SiteThemes::class)->catalog()['themes'])->toHaveCount(3);
});

it('accepts only known themes and validated colors', function () {
    $this->actingAs($this->admin);
    $this->put('/admin/themes/active', ['id' => '../unregistered'])->assertSessionHasErrors('theme');
    $this->post('/admin/themes', ['header' => 'url(https://example.com)'] + $this->colors)->assertSessionHasErrors('header');
    $this->post('/admin/themes', ['name' => '  '] + $this->colors)->assertSessionHasErrors('name');
    $this->delete('/admin/themes/nouvel-an')->assertNotFound();
    $this->delete('/admin/themes/avant-nouvel-an')->assertNotFound();
    Storage::disk('local')->assertMissing('site-themes.json');
});

it('falls back to the plain site on broken settings without overwriting them', function () {
    Storage::disk('local')->put('site-themes.json', '{');
    $this->get('/grammar')->assertOk()->assertDontSee('data-afr-theme=', false);
    $this->actingAs($this->admin)->post('/admin/themes', $this->colors)->assertSessionHasErrors('theme');
    expect(Storage::disk('local')->get('site-themes.json'))->toBe('{');
});
