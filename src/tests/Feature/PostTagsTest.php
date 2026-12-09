<?php

use App\Jobs\SendTelegramLogJob;
use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\Post\PostTag;
use App\Models\Proverb;
use App\Models\User\Rang;
use App\Models\User\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Bus::fake([SendTelegramLogJob::class]);
    $this->withoutVite();
    $this->writer = User::factory()->create();
    $this->grammar = PostTag::create(['title' => 'Грамматика']);
    $this->reading = PostTag::create(['title' => 'Чтение']);
    $this->fields = [
        'title' => 'Bonjour',
        'content' => '<p>Bonjour à tous !</p>',
        'status_id' => PostStatus::where('alias', 'published')->firstOrFail()->id,
    ];
});

test('an author assigns catalog tags at creation and invalid selections are rejected atomically', function () {
    $this->actingAs($this->writer);
    foreach ([[$this->grammar->id, $this->grammar->id], [99999], ['Новый тег']] as $invalid) {
        $this->postJson(route('post.store'), [...$this->fields, 'tag_ids' => $invalid])->assertUnprocessable();
    }
    expect(Post::count())->toBe(0);
    $this->post(route('post.store'), [...$this->fields, 'tag_ids' => [$this->grammar->id, $this->reading->id]])
        ->assertRedirect(route('user.posts'));
    expect(Post::sole()->tags->modelKeys())->toEqualCanonicalizing([$this->grammar->id, $this->reading->id]);
});

test('changing or clearing only tags preserves legacy content, preview, timestamp and notifications', function (string $route) {
    $post = Post::create([
        ...$this->fields, 'user_id' => $this->writer->id,
        'content' => '<p data-legacy="true">Bonjour à tous !</p>', 'preview' => 'Старое превью',
    ]);
    $original = $post->fresh()->getRawOriginal();
    $this->travel(2)->days();
    $this->actingAs($this->writer);
    $this->post(route($route, $post), [...$this->fields, 'tag_ids' => [$this->grammar->id]])->assertRedirect();
    expect($post->refresh()->getRawOriginal())->toBe($original)
        ->and($post->tags->modelKeys())->toBe([$this->grammar->id]);
    $this->post(route($route, $post), ['tag_ids' => []])->assertRedirect();
    expect($post->refresh()->getRawOriginal())->toBe($original)->and($post->tags)->toBeEmpty();
    Bus::assertNotDispatchedAfterResponse(SendTelegramLogJob::class);

    $post->tags()->attach($this->reading);
    $this->post(route($route, $post), [...$this->fields, 'title' => 'Bonsoir'])->assertRedirect();
    expect($post->refresh()->getRawOriginal('updated_at'))->not->toBe($original['updated_at'])
        ->and($post->tags->modelKeys())->toBe([$this->reading->id]);
    Bus::assertDispatchedAfterResponse(SendTelegramLogJob::class);
})->with(['post.update', 'user.post.update']);

test('tag filters combine with visibility, ownership and status and survive pagination', function () {
    Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    $draft = PostStatus::firstOrCreate(['alias' => 'draft'], ['title' => 'Черновик']);
    $other = User::factory()->create();
    $fields = [...$this->fields, 'user_id' => $other->id, 'preview' => 'Bonjour'];
    foreach (range(1, 11) as $i) {
        $post = Post::create($fields);
        $post->tags()->attach($i === 1 ? [$this->grammar->id, $this->reading->id] : [$this->grammar->id]);
    }
    Post::create($fields)->tags()->attach($this->reading);
    Post::create($fields);
    $mine = Post::create([...$fields, 'user_id' => $this->writer->id, 'status_id' => $draft->id]);
    $mine->tags()->attach($this->grammar);
    $ids = [$this->grammar->id, $this->reading->id];

    DB::enableQueryLog();
    $this->get(route('index', ['tags' => $ids]))->assertOk()->assertInertia(fn (Assert $page) =>
        $page->has('posts', 10)->where('paginate.current_page', 1)->where('paginate.has_more', true)
            ->missing('paginate.total')->missing('paginate.last_page'));
    $this->get(route('index', ['tags' => $ids, 'page' => 2]))->assertOk()->assertInertia(fn (Assert $page) =>
        $page->where('selectedTags', $ids)->where('paginate.current_page', 2)->where('paginate.has_more', false)
            ->has('posts', 2)->has('posts.0.tags'));
    $this->get(route('index', ['tags' => [99999]]))->assertOk()->assertInertia(fn (Assert $page) =>
        $page->has('posts', 0)->where('paginate.has_more', false));
    $postCounts = collect(DB::getQueryLog())->pluck('query')->filter(
        fn (string $sql) => preg_match('/^select count\(\*\) as aggregate from ["`]?posts\b/i', $sql)
    );
    DB::disableQueryLog();
    expect($postCounts)->toBeEmpty();
    $this->actingAs($this->writer)->get(route('user.posts', ['tags' => $ids, 'status' => 'draft']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('posts', 1)->where('posts.0.id', $mine->id));
    $this->get(route('post.show', $mine))->assertOk()->assertInertia(fn (Assert $page) =>
        $page->where('post.tags.0.title', $this->grammar->title)->missing('post.tags.0.pivot'));
});

test('only administrators manage tag names and renaming preserves assigned posts', function () {
    $this->actingAs($this->writer)->post(route('admin.post-tags.store'), ['title' => 'Музыка'])->assertRedirect();
    expect(PostTag::count())->toBe(2);
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $admin = User::factory()->create(['rang_id' => $rank->id]);
    $this->actingAs($admin)->post(route('admin.post-tags.store'), ['title' => 'Музыка'])->assertRedirect(route('admin.post-tags.index'));
    $this->post(route('admin.post-tags.store'), ['title' => 'Музыка'])->assertSessionHasErrors('title');
    $tag = PostTag::where('title', 'Музыка')->sole();
    $post = Post::create([...$this->fields, 'user_id' => $this->writer->id, 'preview' => 'Bonjour']);
    $post->tags()->attach($tag);
    $before = $post->updated_at;
    $this->travel(1)->day();
    $this->put(route('admin.post-tags.update', $tag), ['title' => 'Песни'])->assertRedirect();
    expect($post->fresh()->tags->sole()->title)->toBe('Песни')->and($post->fresh()->updated_at->equalTo($before))->toBeTrue();
});

test('an admin can remove a shared tag without updating posts or removing their other tags', function () {
    $fields = [...$this->fields, 'user_id' => $this->writer->id, 'preview' => 'Bonjour'];
    $first = Post::create($fields);
    $second = Post::create($fields);
    $first->tags()->attach([$this->grammar->id, $this->reading->id]);
    $second->tags()->attach($this->grammar);
    $firstBefore = $first->fresh()->getRawOriginal();
    $secondBefore = $second->fresh()->getRawOriginal();
    $this->travel(1)->day();
    $url = route('admin.post-tags.destroy', $this->grammar);

    $this->actingAs($this->writer)->delete($url)->assertRedirect(route('index'));
    $this->assertDatabaseCount('post_tag_assignments', 3);
    $admin = User::factory()->create(['rang_id' => Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор'])->id]);
    $this->actingAs($admin)->delete($url)->assertRedirect(route('admin.post-tags.index'));
    $this->delete($url)->assertRedirect(route('admin.post-tags.index'));

    $this->assertDatabaseMissing('post_tags', ['id' => $this->grammar->id]);
    $this->assertDatabaseCount('post_tag_assignments', 1);
    expect($first->refresh()->getRawOriginal())->toBe($firstBefore)
        ->and($second->refresh()->getRawOriginal())->toBe($secondBefore)
        ->and($first->tags->modelKeys())->toBe([$this->reading->id])
        ->and($second->tags)->toBeEmpty();
    Bus::assertNotDispatchedAfterResponse(SendTelegramLogJob::class);

    $this->actingAs($this->writer)->postJson(route('post.update', $first), ['tag_ids' => [$this->grammar->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('tag_ids.0');
    expect($first->fresh()->tags->modelKeys())->toBe([$this->reading->id]);
});
