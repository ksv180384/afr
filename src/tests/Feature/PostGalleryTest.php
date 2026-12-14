<?php

use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\User\User;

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
    $author = User::factory()->create();
    $post = Post::create([
        'title' => 'Paris',
        'user_id' => $author->id,
        'status_id' => PostStatus::idFor('draft'),
        'preview' => '<p>Paris</p>',
        'content' => '<img src="/draft.webp">',
    ]);

    $url = route('post.images', $post);
    $this->getJson($url)->assertNotFound();
    $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
    $this->actingAs($author)->getJson($url)->assertOk()->assertJsonPath('0.src', '/draft.webp');
    auth()->logout();
    $post->update(['user_id' => null]);
    $this->getJson($url)->assertNotFound();
});
