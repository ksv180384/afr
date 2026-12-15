<?php

use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\Post\PostTag;
use App\Models\Proverb;
use App\Models\User\Rang;
use App\Models\User\User;
use App\Services\App\Post\PostPublicationService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-13T10:00:00Z')->setTimezone(config('app.timezone')));
    Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    $adminRank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->admin = User::factory()->create(['rang_id' => $adminRank->id, 'timezone' => 'Europe/Moscow']);
    $this->author = User::factory()->create(['timezone' => 'Europe/Paris']);
    $this->publish = ['status_id' => PostStatus::idFor('published')];
    $this->fields = [
        ...$this->publish,
        'title' => 'Bonjour',
        'content' => '<p>Bonjour à tous !</p>',
    ];
});

it('publishes admins immediately and requires approval for other authors even with forged fields', function () {
    $this->actingAs($this->admin)->post(route('post.store'), $this->fields)->assertRedirect();
    $first = Post::sole();
    expect($first->status->alias)->toBe('published')
        ->and($first->published_at->equalTo(now()))->toBeTrue();

    $this->actingAs($this->author)->post(route('post.store'), [
        ...$this->fields,
        'user_id' => $this->admin->id,
        'is_admin' => true,
        'published_at' => now(),
    ])->assertRedirect();
    $post = Post::where('user_id', $this->author->id)->sole();
    expect($post->status->alias)->toBe('under-moderation')
        ->and($post->published_at)->toBeNull();
    $this->get(route('post.show', $post))->assertNotFound();
    $this->post(route('admin.post.update-status', $post), $this->publish)->assertRedirect(route('index'));
    $this->get(route('index'))->assertInertia(fn (Assert $p) => $p->has('posts', 1)->where('posts.0.id', $first->id));

    $this->actingAs($this->admin)->postJson(route('admin.post.update-status', $post), $this->publish)->assertOk();
    expect($post->refresh()->status->alias)->toBe('published');
    $this->actingAs($this->author)->post(route('user.post.update', $post), [
        ...$this->fields, 'title' => 'Bonsoir',
    ])->assertRedirect();
    expect($post->refresh()->status->alias)->toBe('under-moderation');
});

it('runs scheduled admin posts once and orders the feed by actual publication time', function () {
    $this->actingAs($this->admin)->post(route('post.store'), [
        ...$this->fields, 'scheduled_at' => '2026-12-13T15:00',
    ])->assertRedirect();
    $post = Post::sole();
    expect($post->status->alias)->toBe('scheduled')
        ->and($post->published_at)->toBeNull();
    $this->travel(1)->hour();
    $this->post(route('post.store'), $this->fields)->assertRedirect();
    $this->travelTo(CarbonImmutable::parse('2026-12-13T11:59:59Z')->setTimezone(config('app.timezone')));
    expect(app(PostPublicationService::class)->publishDue())->toBe(0);
    $this->get(route('post.show', $post))->assertNotFound();
    $this->get(route('index'))->assertInertia(fn (Assert $p) => $p->has('posts', 1));

    $this->travel(1)->second();
    expect(app(PostPublicationService::class)->publishDue())->toBe(1);
    expect($post->refresh()->status->alias)->toBe('published')
        ->and($post->scheduled_at)->toBeNull()
        ->and($post->published_at->equalTo(now()))->toBeTrue();
    $this->get(route('index'))->assertInertia(fn (Assert $p) => $p
        ->has('posts', 2)->where('posts.0.id', $post->id)->where('posts.0.created_at', '13.12.2026 15:00'));
    $this->get(route('post.show', $post))->assertInertia(fn (Assert $p) => $p
        ->where('post.created_at_iso', $post->published_at->toIso8601String()));
    $this->postJson(route('post.view', $post))->assertNoContent();
    $published = $post->refresh()->getRawOriginal();
    expect($published['anonymous_views_count'])->toBe(1);
    $this->travel(1)->hour();
    expect(app(PostPublicationService::class)->publishDue())->toBe(0);
    expect($post->refresh()->getRawOriginal())->toBe($published);
});

it('keeps early approvals private until cron and displays the same deadline in each profile timezone', function () {
    $this->actingAs($this->author)->post(route('post.store'), [
        ...$this->fields, 'scheduled_at' => '2026-12-13T13:00',
    ])->assertRedirect();
    $post = Post::sole();
    expect($post->status->alias)->toBe('under-moderation');
    $this->get(route('user.post.edit', $post))->assertInertia(fn (Assert $p) => $p
        ->where('post.scheduled_at', '2026-12-13T13:00'));
    $this->actingAs($this->admin)->get(route('admin.posts'))->assertInertia(fn (Assert $p) => $p
        ->where('pendingPostsCount', 1)->where('posts.0.scheduled_at', '13.12.2026 15:00 MSK'));
    $this->postJson(route('admin.post.update-status', $post), [
        ...$this->publish, 'scheduled_at' => null,
    ])->assertOk();
    expect($post->refresh()->status->alias)->toBe('scheduled');
    $this->get(route('admin.posts'))->assertInertia(fn (Assert $p) => $p->where('pendingPostsCount', 0));
    $this->actingAs($this->author)->get(route('user.posts', ['status' => 'scheduled']))
        ->assertInertia(fn (Assert $p) => $p->has('posts', 1)->where('posts.0.scheduled_at', '13.12.2026 13:00 CET'));
    $this->get(route('post.show', $post))->assertNotFound();

    $this->travel(3)->hours();
    $this->get(route('post.show', $post))->assertNotFound();
    expect(app(PostPublicationService::class)->publishDue())->toBe(1);
    expect($post->refresh()->status->alias)->toBe('published')
        ->and($post->published_at->equalTo(now()))->toBeTrue();
});

it('never runs unapproved posts and publishes them at approval if already due', function (int $minutes) {
    $this->actingAs($this->author)->post(route('post.store'), [
        ...$this->fields, 'scheduled_at' => '2026-12-13T11:30',
    ])->assertRedirect();
    $post = Post::sole();
    $this->travel($minutes)->minutes();
    expect(app(PostPublicationService::class)->publishDue())->toBe(0);
    expect($post->refresh()->status->alias)->toBe('under-moderation');
    $this->actingAs($this->admin)->postJson(route('admin.post.update-status', $post), $this->publish)->assertOk();
    expect($post->refresh()->status->alias)->toBe('published')
        ->and($post->scheduled_at)->toBeNull()
        ->and($post->published_at->equalTo(now()))->toBeTrue();
})->with([30, 45]);

it('keeps approval for tag changes but requires review again for revised text', function (string $route) {
    $fields = [...$this->fields, 'scheduled_at' => '2026-12-13T11:30'];
    $this->actingAs($this->author)->post(route('post.store'), $fields)->assertRedirect();
    $post = Post::sole();
    $this->actingAs($this->admin)->postJson(route('admin.post.update-status', $post), $this->publish)->assertOk();
    $this->actingAs($this->author)->post(route($route, $post), [
        'tag_ids' => [PostTag::create(['title' => 'Чтение'])->id],
    ])->assertRedirect();
    expect($post->refresh()->status->alias)->toBe('scheduled');
    $this->post(route($route, $post), [...$fields, 'content' => '<p>Bonsoir !</p>'])->assertRedirect();
    expect($post->refresh()->status->alias)->toBe('under-moderation');
    $this->travel(1)->hour();
    expect(app(PostPublicationService::class)->publishDue())->toBe(0);
    expect($post->refresh()->status->alias)->toBe('under-moderation');
})->with(['post.update', 'user.post.update']);

it('allows moving or cancelling a schedule and never publishes drafts or hidden posts', function () {
    $this->actingAs($this->admin)->post(route('post.store'), [
        ...$this->fields, 'scheduled_at' => '2026-12-13T14:00',
    ])->assertRedirect();
    $post = Post::sole();
    $this->post(route('post.update', $post), [...$this->fields, 'scheduled_at' => '2026-12-13T15:00'])->assertRedirect();
    $this->travel(1)->hour();
    expect(app(PostPublicationService::class)->publishDue())->toBe(0);
    expect($post->refresh()->status->alias)->toBe('scheduled');
    $this->post(route('user.post.update', $post), [
        ...$this->fields, 'status_id' => PostStatus::idFor('draft'),
    ])->assertRedirect();
    expect($post->refresh()->scheduled_at)->toBeNull();

    $this->post(route('post.store'), [...$this->fields, 'scheduled_at' => '2026-12-13T15:00'])->assertRedirect();
    $other = Post::whereKeyNot($post->id)->sole();
    $hidden = PostStatus::create(['alias' => 'hidden', 'title' => 'Скрыт', 'for_create' => false]);
    $this->postJson(route('admin.post.update-status', $other), ['status_id' => $hidden->id])->assertOk();
    $this->travel(2)->hours();
    expect(app(PostPublicationService::class)->publishDue())->toBe(0);
    expect($post->refresh()->status->alias)->toBe('draft')
        ->and($other->refresh()->status->alias)->toBe('hidden')
        ->and($other->scheduled_at)->toBeNull();
});

it('requires approval for a new deadline and allows an author to withdraw the schedule', function () {
    $this->actingAs($this->author)->post(route('post.store'), [
        ...$this->fields, 'scheduled_at' => '2026-12-13T14:00',
    ])->assertRedirect();
    $post = Post::sole();
    $this->actingAs($this->admin)->postJson(route('admin.post.update-status', $post), $this->publish)->assertOk();
    $this->actingAs($this->author)->post(route('user.post.update', $post), [
        ...$this->fields, 'scheduled_at' => '2026-12-13T11:30',
    ])->assertRedirect();
    expect($post->refresh()->status->alias)->toBe('under-moderation');
    $this->post(route('user.post.update', $post), [...$this->fields, 'scheduled_at' => null])->assertRedirect();
    expect($post->refresh()->scheduled_at)->toBeNull();
    $this->actingAs($this->admin)->postJson(route('admin.post.update-status', $post), $this->publish)->assertOk();
    expect($post->refresh()->status->alias)->toBe('published');
});

it('accepts only cron times on creation and editing for both roles', function (string $role, string $time) {
    $this->actingAs($this->{$role});
    $invalid = [...$this->fields, 'scheduled_at' => '2026-12-13T14:35'];
    $this->postJson(route('post.store'), $invalid)->assertUnprocessable()->assertJsonValidationErrors('scheduled_at');
    $this->post(route('post.store'), [...$this->fields, 'scheduled_at' => $time])->assertRedirect();
    $post = Post::sole();
    foreach (['post.update', 'user.post.update'] as $route) {
        $this->postJson(route($route, $post), $invalid)->assertUnprocessable()->assertJsonValidationErrors('scheduled_at');
    }
    expect($post->refresh()->scheduled_at->utc()->format('H:i'))->toBe('10:30');
})->with([['admin', '2026-12-13T13:30'], ['author', '2026-12-13T11:30']]);

it('aligns a fractional timezone with the actual cron run', function () {
    $this->admin->update(['timezone' => 'Asia/Kathmandu']);
    $this->actingAs($this->admin)->postJson(route('post.store'), [
        ...$this->fields, 'scheduled_at' => '2026-12-13T16:00',
    ])->assertUnprocessable()->assertJsonValidationErrors('scheduled_at');
    $this->post(route('post.store'), [...$this->fields, 'scheduled_at' => '2026-12-13T16:15'])->assertRedirect();
    $post = Post::sole();
    expect($post->scheduled_at->utc()->format('H:i'))->toBe('10:30');
    $this->travel(30)->minutes();
    expect(app(PostPublicationService::class)->publishDue())->toBe(1);
    expect($post->refresh()->status->alias)->toBe('published');
});

it('leaves an existing off-grid deadline intact when editing text', function () {
    $post = Post::create([
        ...$this->fields,
        'user_id' => $this->admin->id,
        'status_id' => PostStatus::idFor('scheduled'),
        'scheduled_at' => now()->addMinutes(35),
        'preview' => 'Bonjour',
    ]);
    $this->actingAs($this->admin)->post(route('post.update', $post), [
        ...$this->fields, 'title' => 'Bonsoir', 'scheduled_at' => '2026-12-13T13:35',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($post->refresh()->scheduled_at->minute)->toBe(35);
    $this->travel(1)->hour();
    expect(app(PostPublicationService::class)->publishDue())->toBe(1);
    expect($post->refresh()->status->alias)->toBe('published');
});

it('validates future times and blocks direct selection of the scheduled status', function () {
    $this->actingAs($this->author);
    foreach (['2026-12-13T10:59', '2027-02-31T12:00', '2027-03-28T02:30', 'tomorrow'] as $date) {
        $this->postJson(route('post.store'), [...$this->fields, 'scheduled_at' => $date])
            ->assertUnprocessable()->assertJsonValidationErrors('scheduled_at');
    }

    $scheduled = PostStatus::where('alias', 'scheduled')->firstOrFail();
    $scheduled->update(['for_create' => true]);
    $this->postJson(route('post.store'), [...$this->fields, 'status_id' => $scheduled->id])
        ->assertUnprocessable()->assertJsonValidationErrors('status_id');
    expect(Post::count())->toBe(0);
});
