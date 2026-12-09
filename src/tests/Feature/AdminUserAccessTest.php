<?php

use App\Models\User\Rang;
use App\Models\User\User;
use App\Support\LegalDocuments;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $adminRank = Rang::create(['alias' => 'administrator', 'title' => 'Администратор']);
    $this->admin = User::factory()->create(['rang_id' => $adminRank->id]);
    $this->member = User::factory()->create();
});

it('preserves the role and revokes existing sessions and remembered credentials on block', function () {
    $moderator = Rang::create(['alias' => 'moderator', 'title' => 'Модератор']);
    $this->member->rang()->associate($moderator)->save();
    $remember = $this->member->getRememberToken();
    $this->actingAs($this->admin);
    $change = fn (bool $block) => $this->postJson(route('admin.users.ban'), ['id' => $this->member->id, 'ban' => $block]);
    $change(true)->assertOk()->assertJsonPath('user.is_ban', true)->assertJsonPath('user.is_moderator', false);
    $version = $this->member->refresh()->session_version;
    expect($this->member->getRememberToken())->not->toBe($remember);
    $change(true)->assertOk();
    expect($this->member->refresh()->session_version)->toBe($version);
    $change(false)->assertOk()->assertJsonPath('user.rang.alias', 'moderator')->assertJsonPath('user.is_moderator', true);

    $this->actingAs($this->member->fresh())->withSession([User::SESSION_VERSION_KEY => 0])
        ->getJson('/profile')->assertUnauthorized();
    $this->assertGuest();
    \App\Models\Proverb::create(['text' => 'Petit à petit', 'translation' => 'Мало-помалу']);
    LegalDocuments::record($this->member);
    $this->post('/login', ['email' => $this->member->email, 'password' => 'password'])->assertSessionHasNoErrors();
    $this->get('/profile')->assertOk();
    $this->assertAuthenticatedAs($this->member);
});

it('rejects blocked logins only after verifying the password and rejects an open session', function () {
    $this->member->forceFill(['banned_at' => now()])->save();
    $login = ['email' => $this->member->email, 'remember' => true];
    $this->postJson('/login', $login + ['password' => 'incorrect'])->assertJsonPath('errors.email.0', trans('auth.failed'));
    $this->postJson('/login', $login + ['password' => 'password'])->assertJsonPath('errors.email.0', User::BANNED_MESSAGE);
    $this->assertGuest();
    $this->actingAs($this->member)->get('/profile')->assertRedirect(route('login'))->assertSessionHas('accountNotice', User::BANNED_MESSAGE);
    $this->assertGuest();
    $this->actingAs($this->member)->patchJson('/daily/api/profile', [])->assertForbidden()->assertJsonPath('code', 'account_blocked');
    $this->assertGuest();
});

it('requires an administrator and protects the current account', function () {
    $change = ['id' => $this->admin->id, 'ban' => true];
    $this->actingAs($this->admin)->postJson(route('admin.users.ban'), $change)->assertUnprocessable()->assertJsonValidationErrors('id');
    $this->actingAs($this->member)->postJson(route('admin.users.ban'), $change)->assertForbidden();
    expect($this->admin->refresh()->is_ban)->toBeFalse();
});

it('shows both newer and legacy blocks in the directory and restores legacy access', function () {
    $legacy = Rang::create(['alias' => User::LEGACY_BANNED_RANK, 'title' => 'Забанен']);
    $old = User::factory()->create(['rang_id' => $legacy->id]);
    $this->member->forceFill(['banned_at' => now()])->save();
    $this->actingAs($this->admin);
    $this->get('/admin/users?status=blocked')->assertInertia(fn (Assert $p) => $p->component('User/Users', false)
        ->where('pagination.total', 2)->where('users.0.is_ban', true)->where('users.1.is_ban', true));
    $this->get('/admin/users?status=active')->assertInertia(fn (Assert $p) => $p->where('pagination.total', 1)->where('users.0.id', $this->admin->id));
    $this->get(route('admin.user.show', $old->id))->assertInertia(fn (Assert $p) => $p->component('User/UserShow', false)->where('user.is_ban', true));
    $this->postJson(route('admin.users.ban'), ['id' => $old->id, 'ban' => false])->assertOk()->assertJsonPath('user.is_ban', false)
        ->assertJsonPath('user.rang.alias', 'polzovatel');
});
