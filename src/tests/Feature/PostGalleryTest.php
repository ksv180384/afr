<?php

use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\Proverb;
use App\Models\User\User;
use App\Services\App\HtmlTruncatorService;
use App\Services\App\Post\PostService;
use Inertia\Testing\AssertableInertia as Assert;

test('the home feed and My Posts show one cover with the full gallery count', function () {
    $this->withoutVite();
    Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    $author = User::factory()->create();
    $content = '<p>Paris</p><img src="/first.webp" alt="Paris" style="width:349px;margin-left:auto">'
        .'<p>La Seine</p><p><img src="/second.webp"></p><p>Le Louvre</p>'
        .'<details><summary>Indice</summary><img src="/answer.webp"></details>'
        .'<p>'.str_repeat('Bonjour ', 70).'</p><img src="/last.webp">';
    $post = Post::create([
        'title' => 'Paris',
        'user_id' => $author->id,
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'content' => $content,
        'preview' => (new HtmlTruncatorService)->truncateTextInHtml($content, PostService::POST_PREVIEW_LENGTH),
    ]);

    $assertCard = fn (Assert $page) => $page
        ->where('posts.0.images_count', 3)
        ->where('posts.0.preview', function ($preview) {
            expect(substr_count($preview, '<img'))->toBe(1)
                ->and($preview)->toContain('/first.webp', 'width:349px', 'margin-left:auto', 'La Seine', 'Le Louvre')
                ->not->toContain('/second.webp', '/answer.webp', '/last.webp', '<p></p>');
            return true;
        })
        ->missing('posts.0.content');
    $this->get(route('index'))->assertInertia($assertCard);
    $this->actingAs($author)->get(route('user.posts'))->assertInertia($assertCard);
    expect($post->fresh()->preview)->toContain('/second.webp')
        ->and($post->fresh()->content)->toContain('/second.webp', '/answer.webp', '/last.webp');
});

test('the first image can follow the text cutoff and a later edit clears the gallery', function () {
    $content = '<p>'.str_repeat('Bonjour ', 70).'</p><img src="/first.webp"><img src="/last.webp">';
    $post = Post::create([
        'title' => 'Paris',
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'content' => $content,
        'preview' => '<p>Bonjour…</p>',
    ]);
    $card = fn () => app(PostService::class)->getPostPaginate(10)->first();
    expect($card()->preview)->toContain('Bonjour…', '/first.webp')->not->toContain('/last.webp')
        ->and($card()->images_count)->toBe(2);
    $single = '<p>Un seul</p><img src="/only.webp">';
    $post->update(['content' => $single, 'preview' => $single]);
    expect($card()->preview)->toBe($post->preview)->and($card()->images_count)->toBe(1);
    $post->update(['content' => 'Sans image', 'preview' => 'Sans image']);
    expect($card()->preview)->toBe('Sans image')->and($card()->images_count)->toBe(0);
});

test('a gallery includes pictures past the preview in post order without revealing spoilers or linked images', function () {
    $post = Post::create([
        'title' => 'Paris',
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'preview' => '<img src="/first.webp" alt="Paris">',
        'content' => '<img src="/first.webp" alt="Paris"><p>'.str_repeat('Bonjour ', 70).'</p>'
            .'<details><summary>Réponse</summary><img src="/answer.webp"></details>'
            .'<a href="/lessons"><img src="/link.webp"></a>'
            .'<img src="/second.webp" alt="Été &amp; hiver"><img src="/first.webp" alt="Encore">',
    ]);

    $this->getJson(route('post.images', $post))->assertOk()->assertExactJson([
        ['src' => '/first.webp', 'alt' => 'Paris'],
        ['src' => '/second.webp', 'alt' => 'Été & hiver'],
        ['src' => '/first.webp', 'alt' => 'Encore'],
    ]);
    expect($post->views()->count())->toBe(0);
});

test('only the author can open an unpublished post gallery', function () {
    $this->withoutVite();
    $author = User::factory()->create();
    $post = Post::create([
        'title' => 'Paris',
        'user_id' => $author->id,
        'status_id' => PostStatus::idFor('draft'),
        'preview' => '<p>Paris</p>',
        'content' => '<img src="/draft.webp"><img src="/second.webp">',
    ]);

    $url = route('post.images', $post);
    $this->getJson($url)->assertNotFound();
    $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
    $this->actingAs($author)->get(route('user.posts', ['status' => 'draft']))->assertInertia(fn (Assert $page) => $page
        ->where('posts.0.images_count', 2)
        ->where('posts.0.preview', fn ($html) => str_contains($html, '/draft.webp') && ! str_contains($html, '/second.webp'))
        ->where('posts.0.status.alias', 'draft'));
    $this->getJson($url)->assertOk()->assertJsonCount(2)->assertJsonPath('0.src', '/draft.webp')
        ->assertJsonPath('1.src', '/second.webp');
    auth()->logout();
    $post->update(['user_id' => null]);
    $this->getJson($url)->assertNotFound();
});
