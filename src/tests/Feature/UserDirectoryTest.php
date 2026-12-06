<?php

use App\Models\User\User;
use App\Services\App\UserService;
use Illuminate\Support\Facades\Route;

it('keeps the directory and public profiles unavailable to guests and signed-in users', function () {
    $user = User::factory()->create();
    $paths = ['/users', '/user/show/'.$user->id];

    expect(Route::has('users'))->toBeFalse();
    expect(Route::has('user.show'))->toBeFalse();
    foreach ($paths as $path) {
        $this->get($path)->assertNotFound();
    }

    $this->actingAs($user);
    foreach ($paths as $path) {
        $this->get($path)->assertNotFound();
    }
});

it('searches names across directory pages and treats wildcard characters as text', function () {
    $service = app(UserService::class);
    User::factory()->create(['name' => 'Lecteur-100bis']);
    User::factory()->count(60)->sequence(fn ($row) => ['name' => 'Camille '.$row->index])->create();
    $last = User::factory()->create(['name' => 'Camille_100%']);

    request()->query->set('page', 2);
    $page = $service->getUsersPagination(60, 'Camille');
    expect($page->total())->toBe(61);
    expect($page->getCollection()->modelKeys())->toBe([$last->id]);

    request()->query->remove('page');
    expect($service->getUsersPagination(60, '_100%')->getCollection()->modelKeys())->toBe([$last->id]);
    expect($service->getUsersPagination(60, 'Inconnu')->total())->toBe(0);
});
