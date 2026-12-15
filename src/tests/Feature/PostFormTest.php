<?php

use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\User\Rang;
use App\Models\User\User;

beforeEach(function () {
    $this->withoutVite();
    $this->author = User::factory()->create();
    $this->draft = PostStatus::firstOrCreate(['alias' => 'draft'], ['title' => 'Черновик']);
    $this->locked = PostStatus::create(['alias' => PostStatus::LOCKED_ALIAS, 'title' => 'Скрыт', 'for_create' => false]);
    $this->fields = ['title' => 'Bonjour', 'content' => '<p>Bonjour <strong>à tous</strong> !</p>', 'status_id' => $this->draft->id];
});

test('preview returns the full filtered article without saving changes or counting views', function () {
    $html = '<p onclick="test()">Bonjour <strong>à tous</strong> !</p>'
        .'<img src="/images/paris.jpg" alt="Paris" onerror="test()">'
        .'<p>'.str_repeat('Paris ', 100).'</p>'
        .'<details open><summary>Réponse</summary><p>La Seine</p></details>';
    $this->actingAs($this->author);
    $response = $this->postJson(route('post.preview'), ['content' => $html])->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $preview = $response->json('content');
    expect($preview)->toContain('<strong>à tous</strong>', 'alt="Paris"', '<details><summary>Réponse</summary>', 'La Seine')
        ->not->toContain('onclick', 'onerror', ' open');
    $this->assertDatabaseCount('posts', 0);

    $this->post(route('post.store'), [...$this->fields, 'content' => $html])->assertRedirect();
    $post = Post::sole();
    expect($post->content)->toBe($preview);
    $this->postJson(route('post.preview'), ['id' => $post->id, 'content' => '<p>A</p>'])
        ->assertOk()->assertExactJson(['content' => '<p>A</p>']);
    expect($post->refresh()->content)->toBe($preview);
    $this->assertDatabaseCount('post_views', 0);
});

test('preview requires an author and limits HTML size without requiring publication fields', function () {
    $this->postJson(route('post.preview'), ['content' => 'Bonjour'])->assertUnauthorized();
    $this->actingAs($this->author);
    $this->postJson(route('post.preview'), ['content' => ''])->assertOk()->assertExactJson(['content' => '']);
    foreach ([['Bonjour'], str_repeat('a', 60001)] as $content) {
        $this->postJson(route('post.preview'), ['content' => $content])
            ->assertUnprocessable()->assertJsonValidationErrors('content');
    }
});

test('the author can save and revise a formatted draft and return to their list page', function () {
    $this->actingAs($this->author)->post(route('post.store'), [
        ...$this->fields,
        'content' => '<p class="unused" data-note="private">Bonjour <strong>à tous</strong> !</p>',
        'user_id' => 0,
    ])->assertRedirect(route('user.posts'));

    $post = Post::sole();
    expect($post->user_id)->toEqual($this->author->id);
    foreach (['content', 'preview'] as $key) {
        expect($post->getRawOriginal($key))->toContain('<strong>à tous</strong>')->not->toContain('data-note', 'unused');
    }

    $this->post(route('user.post.update', ['id' => $post->id, 'page' => 2, 'status' => 'draft']), [
        ...$this->fields, 'title' => 'Bonsoir', 'redirect' => 'https://example.org',
    ])->assertRedirect(route('user.posts', ['page' => 2, 'status' => 'draft']));
    expect($post->refresh()->title)->toBe('Bonsoir');
});

test('disclosures stay closed after saving and editing and are omitted from previews and metadata', function () {
    $html = '<p>Qui suis-je ?</p>'
        .'<details open class="extra"><summary onclick="test()">Показать разгадку</summary>'
        .'<p>Un <strong>chat</strong></p><p>Кот</p></details>'
        .'<details><summary>Indice</summary><p>'.str_repeat('Secret', 80).'</p></details>'
        .'<p>À demain !</p>';
    $this->actingAs($this->author)->post(route('post.store'), [...$this->fields, 'content' => $html])
        ->assertRedirect(route('user.posts'));

    $post = Post::sole();
    expect($post->content)->toContain('<details><summary>Показать разгадку</summary>', '<strong>chat</strong>', '<summary>Indice</summary>')
        ->not->toContain(' open', 'onclick', 'extra')
        ->and($post->preview)->toContain('Qui suis-je ?', 'À demain !')
        ->not->toContain('details', 'разгадку', 'chat', 'Кот', 'Indice', 'Secret');

    $meta = \App\Support\InertiaSeoMeta::make(['component' => 'Post/PostShow', 'props' => ['post' => $post]]);
    expect($meta['description'])->toBe('Qui suis-je ? À demain !')
        ->and($meta['jsonLd'][0]['description'])->toBe($meta['description']);

    $updated = str_replace(['Показать разгадку', 'chat'], ['Показать ответ', 'chien'], $post->content);
    $this->post(route('user.post.update', $post), [...$this->fields, 'content' => $updated])->assertRedirect();
    expect($post->refresh()->content)->toContain('<summary>Показать ответ</summary>', '<strong>chien</strong>')
        ->and($post->preview)->not->toContain('chien', 'Secret');
});

test('a disclosure label alone does not count as post text', function () {
    $this->actingAs($this->author)->postJson(route('post.store'), [
        ...$this->fields, 'content' => '<details><summary>Разгадка</summary><p>&nbsp;</p></details>',
    ])->assertUnprocessable()->assertJsonValidationErrors('content');
});

test('both edit routes are restricted to the author and respect moderation', function (string $prefix) {
    $post = Post::create([...$this->fields, 'user_id' => $this->author->id, 'preview' => 'Bonjour']);
    $this->actingAs(User::factory()->create());
    $this->get(route($prefix.'edit', $post->id))->assertNotFound();
    $this->post(route($prefix.'update', $post->id), $this->fields)->assertNotFound();

    $post->update(['status_id' => $this->locked->id]);
    $this->actingAs($this->author)->post(route($prefix.'update', $post->id), $this->fields)->assertForbidden();
    expect($post->refresh()->user_id)->toEqual($this->author->id)
        ->and($post->status_id)->toEqual($this->locked->id);
})->with(['post.', 'user.post.']);

test('the form validates field types, visible text, size and author-selectable statuses', function () {
    $this->actingAs($this->author);
    foreach ([
        ['title', ['Bonjour']], ['title', str_repeat('a', 256)],
        ['content', ['Bonjour']], ['content', '<p>&nbsp; &#8203; </p>'], ['content', str_repeat('a', 60001)],
        ['status_id', $this->locked->id],
        ['status_id', PostStatus::create(['alias' => 'review', 'title' => 'Проверка', 'for_create' => false])->id],
    ] as [$key, $value]) {
        $this->postJson(route('post.store'), [...$this->fields, $key => $value])->assertUnprocessable()->assertJsonValidationErrors($key);
    }
    expect(Post::count())->toBe(0);
});

test('a banned author cannot save through either request format', function () {
    $rank = Rang::firstOrCreate(['alias' => 'zabanen'], ['title' => 'Заблокирован']);
    $this->author->rang()->associate($rank)->save();
    $this->actingAs($this->author)->postJson(route('post.store'), $this->fields)->assertForbidden();
    $this->assertGuest();
    $this->actingAs($this->author)->withHeader('X-Inertia', 'true')->post(route('post.store'), $this->fields)
        ->assertStatus(409)->assertHeader('X-Inertia-Location', route('login'));
    $this->assertGuest();
    expect(Post::count())->toBe(0);
});

test('the save limit is shared by create and edit and the form can display the retry message', function () {
    $this->actingAs($this->author);
    $id = Post::create([...$this->fields, 'user_id' => $this->author->id, 'preview' => 'Bonjour'])->id;
    for ($i = 0; $i < 12; $i++) {
        $this->postJson(route('post.update', $id), [])->assertUnprocessable();
    }
    $this->postJson(route('post.store'), $this->fields)->assertTooManyRequests();
    $this->withHeader('X-Inertia', 'true')->post(route('user.post.update', $id), $this->fields)
        ->assertSessionHasErrors('rate');
});

test('existing posts are filtered on read and their metadata preserves literal punctuation', function () {
    $title = 'Le « bon » choix & le signe <3';
    $post = Post::create([
        ...$this->fields, 'title' => $title, 'user_id' => $this->author->id,
        'status_id' => PostStatus::where('alias', 'published')->firstOrFail()->id,
        'content' => '<p data-note="private">Bonjour <mark>à tous</mark></p>', 'preview' => '<p data-note="private">Bonjour</p>',
    ]);
    expect($post->content)->toContain('<mark>à tous</mark>')->not->toContain('data-note')
        ->and($post->preview)->not->toContain('data-note');
    \App\Models\Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);

    $response = $this->get(route('post.show', $post))->assertOk();
    $document = new DOMDocument();
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $jsonLd = (new DOMXPath($document))->query('//script[@type="application/ld+json"]')->item(0)->textContent;
    expect(json_decode($jsonLd, true, flags: JSON_THROW_ON_ERROR)[0]['headline'])->toBe($title);
});

test('post previews retain image width and both legacy and current alignment styles', function (string $margin) {
    $html = '<p>Bonjour</p><img src="/images/paris.jpg" alt="Paris" style="width:349px;'.$margin.';cursor:pointer">';
    $existing = new Post(['preview' => $html]);

    $this->actingAs($this->author)->post(route('post.store'), [...$this->fields, 'content' => $html])
        ->assertRedirect(route('user.posts'));
    $saved = Post::sole();

    foreach ([$existing->preview, $saved->content, $saved->preview] as $html) {
        expect($html)->toContain('width:349px', $margin)->not->toContain('cursor:');
    }
})->with(['margin:0px auto', 'margin:0px 0px 0px auto', 'margin-left:auto;margin-right:auto']);
