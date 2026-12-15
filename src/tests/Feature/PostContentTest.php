<?php

use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\User\Rang;
use App\Models\User\User;
use App\Support\CookiePreferences;
use Inertia\Testing\AssertableInertia as Assert;

it('keeps full posts out of the feed and loads the sanitized body and view count on demand', function () {
    $this->withoutVite();
    $post = Post::create([
        'title' => 'Paris',
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'preview' => '<p>Bonjour…</p>',
        'content' => '<p>Bonjour Paris !</p><details><summary>Перевод</summary><p>Привет, Париж!</p></details>'
            .'<img src="/paris.webp" alt="Paris"><script>alert(1)</script>',
    ]);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('posts.0.preview', '<p>Bonjour…</p>')->where('posts.0.views_count', 0)->missing('posts.0.content'));

    $response = $this->getJson(route('post.content', $post))->assertOk()
        ->assertCookieMissing('user_key')
        ->assertExactJson(['content' => $post->content, 'views_count' => 1]);
    expect($response->json('content'))->toContain('Bonjour Paris !', '<details>', 'Привет, Париж!', '/paris.webp')
        ->not->toContain('<script>');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect($post->views()->count())->toBe(0);
    expect($post->fresh()->anonymous_views_count)->toBe(1);
});

it('counts openings without identifying readers who refused analytics, even when signed in', function () {
    $this->withoutVite();
    $author = User::factory()->create();
    $post = Post::create([
        'title' => 'Paris',
        'user_id' => $author->id,
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'preview' => 'Paris',
        'content' => '<p>Paris</p>',
    ]);
    $this->travel(1)->hour();
    $this->withCookie(CookiePreferences::NAME, CookiePreferences::value(false))
        ->withCookie('user_key', 'old-reader-cookie')
        ->withHeader('Referer', 'https://example.org/search')
        ->withCredentials()->getJson(route('post.content', $post))
        ->assertOk()->assertCookieMissing('user_key')->assertJsonPath('views_count', 1);
    $this->get(route('post.show', $post), ['X-Post-Continuation' => '1'])->assertOk()
        ->assertDontSee("getEntriesByType('navigation')", false);
    expect($post->fresh()->anonymous_views_count)->toBe(1);

    $this->actingAs($author)->get(route('post.show', $post))->assertOk()->assertCookieMissing('user_key')
        ->assertViewHas('anonymousPostViewUrl', route('post.view', $post, false));
    $this->postJson(route('post.view', $post))->assertNoContent()->assertCookieMissing('user_key');
    expect($post->fresh()->anonymous_views_count)->toBe(2)
        ->and($post->fresh()->updated_at->equalTo($post->updated_at))->toBeTrue();
    $this->assertDatabaseCount('post_views', 0);
    $this->assertDatabaseCount('user_referers', 0);

    $this->withCookie(CookiePreferences::NAME, CookiePreferences::value(true))
        ->getJson(route('post.content', $post))->assertOk()->assertJsonPath('views_count', 3);
    expect($post->views()->count())->toBe(1);
    $check = fn (Assert $page) => $page->where('posts.0.views_count', 3);
    $this->get('/')->assertInertia($check);
    $this->get(route('user.posts'))->assertInertia($check);
    $admin = User::factory()->create([
        'rang_id' => Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор'])->id,
    ]);
    $this->actingAs($admin)->get(route('admin.posts'))->assertInertia($check);
});

it('waits for a fresh document navigation and never counts a reload by itself', function () {
    $this->withoutVite();
    $post = Post::create([
        'title' => 'Paris',
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'preview' => 'Paris',
        'content' => '<p>Paris</p>',
    ]);
    $url = route('post.show', $post);
    $view = route('post.view', $post, false);
    $this->withCookie(CookiePreferences::NAME, CookiePreferences::value(false))->withCredentials();
    $initial = $this->get($url)->assertOk()->assertViewHas('anonymousPostViewUrl', $view)
        ->assertSee("getEntriesByType('navigation')", false)->assertCookieMissing('user_key');
    expect($post->fresh()->anonymous_views_count)->toBe(0);
    $this->postJson($view)->assertNoContent()->assertCookieMissing('user_key');
    $this->get($url)->assertOk();
    $this->get($url, ['Cache-Control' => 'no-cache'])->assertOk();
    expect($post->fresh()->anonymous_views_count)->toBe(1);

    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version']];
    $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => 'outdated'])->assertStatus(409);
    $this->get($url, $headers + ['X-Post-Continuation' => '1'])->assertOk();
    expect($post->fresh()->anonymous_views_count)->toBe(1);
    $this->get($url, $headers)->assertOk();
    expect($post->fresh()->anonymous_views_count)->toBe(2);
    $this->assertDatabaseCount('post_views', 0);

    $post->update(['status_id' => PostStatus::idFor('draft')]);
    $this->postJson($view)->assertNotFound();
    $this->postJson('/post/999999/view')->assertNotFound();
    expect($post->fresh()->anonymous_views_count)->toBe(2);
});

it('ignores background requests and draft previews in the public view count', function () {
    $this->withoutVite();
    $author = User::factory()->create();
    $post = Post::create([
        'title' => 'Paris',
        'user_id' => $author->id,
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'preview' => 'Paris',
        'content' => '<p>Paris</p>',
    ]);
    $this->head(route('post.show', $post))->assertOk();
    $this->get(route('post.show', $post), ['Purpose' => 'prefetch'])->assertOk()
        ->assertDontSee("getEntriesByType('navigation')", false);
    $this->get(route('post.show', $post), ['X-Inertia-Partial-Component' => 'Post/PostShow'])->assertOk();
    $this->getJson(route('post.content', $post), ['Sec-Purpose' => 'prefetch'])->assertJsonPath('views_count', 0);
    $post->update(['status_id' => PostStatus::idFor('draft')]);
    $this->actingAs($author)->get(route('post.show', $post))->assertOk()
        ->assertDontSee("getEntriesByType('navigation')", false);
    expect($post->fresh()->anonymous_views_count)->toBe(0);
    $this->assertDatabaseCount('post_views', 0);
});

it('does not disclose an unpublished or withdrawn post through the feed', function () {
    $author = User::factory()->create();
    $post = Post::create([
        'title' => 'Paris',
        'user_id' => $author->id,
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'preview' => 'Paris',
        'content' => '<p>Paris</p>',
    ]);
    $url = route('post.content', $post);
    $this->getJson($url)->assertOk();
    $post->update(['status_id' => PostStatus::idFor('draft')]);
    $this->getJson($url)->assertNotFound();
    $this->actingAs($author)->getJson($url)->assertNotFound();
    $this->getJson('/post/999999/content')->assertNotFound();
});

it('counts reading in the feed and visiting the post as one view with analytics consent', function () {
    $this->withoutVite();
    $post = Post::create([
        'title' => 'Paris',
        'status_id' => PostStatus::idFor(PostStatus::PUBLISHED_ALIAS),
        'preview' => 'Paris',
        'content' => '<p>Paris</p>',
    ]);
    $this->withCookie(CookiePreferences::NAME, CookiePreferences::value(true))
        ->withCookie('user_key', 'returning-reader')
        ->withCredentials()->getJson(route('post.content', $post))->assertOk()->assertJsonPath('views_count', 1);
    $this->getJson(route('post.content', $post))->assertOk()->assertJsonPath('views_count', 1);
    expect($post->views()->count())->toBe(1);
    $this->get(route('post.show', $post))->assertOk()->assertDontSee("getEntriesByType('navigation')", false);
    $this->postJson(route('post.view', $post))->assertNoContent();
    expect($post->fresh()->anonymous_views_count)->toBe(0);
    expect($post->views()->count())->toBe(1);
    $this->withCookie('user_key', 'another-reader')
        ->getJson(route('post.content', $post))->assertOk()->assertJsonPath('views_count', 2);
});
