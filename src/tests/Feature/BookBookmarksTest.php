<?php

use App\Models\User\User;
use Inertia\Testing\AssertableInertia;

function readingUpdate(int $account, int $sequence = 1, int $revision = 0, string $device = 'a'): array
{
    return [
        'account' => $account, 'writer' => str_repeat($device, 32),
        'revision' => $revision, 'sequence' => $sequence, 'number' => 2, 'ms' => 17500,
    ];
}

test('bookmarks require an authenticated reader and a matching session', function () {
    $this->getJson('/books/bookmarks')->assertUnauthorized();
    $this->putJson('/books/cendrillon/bookmark', readingUpdate(1))->assertUnauthorized();
    $this->deleteJson('/books/cendrillon/bookmark', readingUpdate(1))->assertUnauthorized();
    $reader = User::factory()->create();
    $this->actingAs($reader)->putJson('/books/cendrillon/bookmark', readingUpdate($reader->id + 1))->assertForbidden();
    $this->assertDatabaseCount('book_bookmarks', 0);
});

test('server restores independent books on another device and exposes no other reader’s progress', function () {
    $this->withoutVite();
    [$a, $b] = User::factory()->count(2)->create();
    $data = readingUpdate($a->id);
    $this->actingAs($a)->putJson('/books/cendrillon/bookmark', $data)
        ->assertOk()->assertJsonPath('revision', 1)->assertJsonPath('position.ms', 17500);
    $this->putJson('/books/la-parure/bookmark', $data)->assertOk();
    $this->actingAs($b)->getJson('/books/bookmarks')->assertJsonCount(0, 'bookmarks');
    $this->get('/books/cendrillon/2')->assertInertia(fn (AssertableInertia $page) => $page->where('book.bookmark', null));
    $this->putJson('/books/cendrillon/bookmark', [...readingUpdate($b->id), 'ms' => 0])->assertOk();
    $this->actingAs($a)->get('/books')->assertInertia(fn (AssertableInertia $page) => $page->where('books', fn ($books) => $books->firstWhere('slug', 'cendrillon')['bookmark']['position']['ms'] === 17500));
    $this->get('/books/cendrillon/1?resume=1')->assertRedirect('/books/cendrillon/2?resume=1');
    $this->get('/books/cendrillon/2?resume=1')->assertInertia(fn (AssertableInertia $page) => $page->where('book.bookmark.position.number', 2)->where('book.bookmark.position.ms', 17500));
    $this->get('/books/cendrillon/1')->assertOk();
    $this->deleteJson('/books/cendrillon/bookmark', readingUpdate($a->id, 1, 1, 'b'))
        ->assertOk()->assertJsonPath('position', null);
    $this->getJson('/books/bookmarks')->assertJsonPath('bookmarks.cendrillon.position', null)
        ->assertJsonPath('bookmarks.la-parure.position.ms', 17500);
    $this->actingAs($b)->getJson('/books/bookmarks')->assertJsonPath('bookmarks.cendrillon.position.ms', 0);
});

test('late autosaves and outdated imports cannot overwrite a more recent position or restore a cleared one', function () {
    $reader = User::factory()->create();
    $this->actingAs($reader);
    $url = '/books/cendrillon/bookmark';
    $this->putJson($url, readingUpdate($reader->id, 2))->assertOk();
    $this->putJson($url, readingUpdate($reader->id))->assertConflict();
    $this->putJson($url, [...readingUpdate($reader->id, 3), 'ms' => 900])->assertOk()->assertJsonPath('revision', 2);
    $this->putJson($url, readingUpdate($reader->id, 1, 0, 'b'))->assertConflict()->assertJsonPath('position.ms', 900);
    $this->deleteJson($url, readingUpdate($reader->id, 1, 2, 'b'))->assertOk()->assertJsonPath('revision', 3);
    $this->putJson($url, readingUpdate($reader->id, 4, 2))->assertConflict()->assertJsonPath('position', null);
    $this->putJson($url, readingUpdate($reader->id, 1, 0, 'c'))->assertConflict()->assertJsonPath('position', null);
    $this->putJson($url, readingUpdate($reader->id, 2, 3, 'c'))->assertOk()->assertJsonPath('revision', 4);
    $this->assertDatabaseCount('book_bookmarks', 1);
});

test('only published books and valid chapter positions can be saved', function () {
    $reader = User::factory()->create();
    $this->actingAs($reader);
    $data = readingUpdate($reader->id);
    $url = '/books/cendrillon/bookmark';
    $this->putJson('/books/absent/bookmark', $data)->assertNotFound();
    $this->deleteJson('/books/absent/bookmark', $data)->assertNotFound();
    $this->putJson($url, [...$data, 'number' => 999])->assertNotFound();
    foreach (['number' => 0, 'writer' => 'x', 'sequence' => -1, 'ms' => -1, 'revision' => -1] as $key => $value) {
        $this->putJson($url, [...$data, $key => $value])->assertUnprocessable();
    }
    $this->putJson($url, [...$data, 'ms' => 99999999])->assertUnprocessable();
    $this->assertDatabaseCount('book_bookmarks', 0);
});
