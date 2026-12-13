<?php

use App\Models\Post\Post;
use App\Models\Post\PostStatus;
use App\Models\Post\PostTag;
use App\Models\User\Rang;
use App\Models\User\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shares the full moderation count across the admin header and refreshes it when a post changes status', function () {
    $this->withoutVite();
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $admin = User::factory()->create(['rang_id' => $rank->id]);
    $this->actingAs($admin);
    $pending = PostStatus::firstOrCreate(['alias' => 'under-moderation'], ['title' => 'На проверке']);
    $published = PostStatus::where('alias', 'published')->firstOrFail();
    $draft = PostStatus::where('alias', 'draft')->firstOrFail();
    $tag = PostTag::create(['title' => 'Новости']);
    $fields = ['title' => 'Bonjour', 'content' => 'Bonjour !', 'preview' => 'Bonjour !', 'user_id' => $admin->id];
    $first = Post::create($fields + ['status_id' => $pending->id]);
    $first->tags()->attach($tag);
    $second = Post::create($fields + ['status_id' => $pending->id]);
    Post::create($fields + ['status_id' => $draft->id]);
    foreach (range(1, 10) as $number) {
        Post::create($fields + ['status_id' => $published->id]);
    }

    $this->get(route('admin.posts', ['page' => 2]))->assertInertia(fn (Assert $p) => $p
        ->where('pendingPostsCount', 2)->where('paginate.current_page', 2));
    $url = route('admin.posts', ['tags' => [$tag->id], 'status' => $pending->alias]);
    $this->get($url)->assertInertia(fn (Assert $p) => $p
        ->where('pendingPostsCount', 2)->has('posts', 1)->where('posts.0.id', $first->id));
    $this->from($url)->post(route('admin.post.update-status', $first), ['status_id' => $published->id], ['X-Inertia' => 'true'])
        ->assertStatus(303)->assertRedirect($url);
    $this->get($url)->assertInertia(fn (Assert $p) => $p->where('pendingPostsCount', 1)->has('posts', 0));
    $this->postJson(route('admin.post.update-status', $second), ['status_id' => $draft->id])->assertOk();
    $this->get(route('admin.daily-postcards.index'))->assertInertia(fn (Assert $p) => $p->where('pendingPostsCount', 0));
    $this->get(route('grammar'))->assertInertia(fn (Assert $p) => $p->where('pendingPostsCount', null));
});
