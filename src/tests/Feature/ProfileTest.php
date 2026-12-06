<?php

use App\Http\Resources\App\User\UserShowResource;
use App\Models\Learning\LearningProfile;
use App\Models\Proverb;
use App\Models\User\Rang;
use App\Models\User\User;
use App\Models\User\UserConfigsView;
use App\Services\App\UserService;
use Database\Seeders\Learning\LearningLevelSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('profile page is displayed', function () {
    Proverb::query()->create([
        'text' => 'Qui vivra verra.',
        'translation' => 'Поживём — увидим.',
    ]);

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('retired profile details stay private and are ignored on update', function () {
    Proverb::query()->create(['text' => 'Bonjour', 'translation' => 'Привет']);
    $public = UserConfigsView::query()->create(['alias' => UserConfigsView::VSEM, 'title' => 'Всем']);
    $user = User::factory()->create();
    $details = ['birthday' => '1990-01-15', 'residence' => 'Paris'];
    $contacts = ['skype' => 'legacy-name', 'whatsapp' => '+33123456789'];
    $visibility = [
        'day_birthday' => true, 'yar_birthday' => true,
        'skype' => $public->id, 'whatsapp' => $public->id, 'residence' => $public->id,
    ];
    $user->forceFill($details)->save();
    $user->infos()->update([...$contacts, 'telegram' => 'bonjour']);
    $user->config()->update([...$visibility, 'telegram' => $public->id]);

    $profileUser = app(UserService::class)->getById($user->id);
    $publicProfile = UserShowResource::make($profileUser->toArray())->resolve(request());
    expect($publicProfile)->toHaveKey('telegram', 'bonjour');
    foreach (['birthday', 'day_birthday', 'yar_birthday', 'residence', 'whatsapp', 'skype'] as $field) {
        expect($publicProfile)->not->toHaveKey($field);
    }

    $assertDetailsHidden = function (Assert $page) {
        return $page->missing('user.birthday')->missing('user.residence')
            ->missing('user.infos.skype')->missing('user.infos.whatsapp')
            ->missing('user.config.day_birthday')->missing('user.config.yar_birthday')
            ->missing('user.config.skype')->missing('user.config.whatsapp')->missing('user.config.residence');
    };
    $this->actingAs($user)->get('/profile')->assertOk()
        ->assertInertia(fn (Assert $page) => $assertDetailsHidden($page)->where('user.infos.telegram', 'bonjour')
            ->missing('auth.user.birthday')->missing('auth.user.residence')->missing('auth.user.infos.whatsapp'));

    $this->patch('/profile', [
        'name' => $user->name,
        'telegram' => 'salut',
        'view_telegram' => $user->config->email,
        'birthday' => '2000-03-04', 'residence' => 'Lyon',
        'skype' => 'ignored', 'whatsapp' => '+33987654321',
        'day_birthday' => false, 'yar_birthday' => false,
        'view_skype' => $user->config->email, 'view_whatsapp' => $user->config->email,
        'view_residence' => $user->config->email,
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');

    $this->assertDatabaseHas('users', ['id' => $user->id, ...$details]);
    $this->assertDatabaseHas('user_infos', ['user_id' => $user->id, ...$contacts, 'telegram' => 'salut']);
    $this->assertDatabaseHas('user_configs', ['user_id' => $user->id, ...$visibility, 'telegram' => $user->config->email]);

    $rank = Rang::query()->create(['alias' => 'administrator', 'title' => 'Администратор']);
    $admin = User::factory()->create(['rang_id' => $rank->id]);
    $this->actingAs($admin)->get(route('admin.user.show', $user->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $assertDetailsHidden($page)->where('user.infos.telegram', 'salut'));
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', ['name' => 'Test User']);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', ['name' => 'Test User']);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete('/profile', [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    $this->assertGuest();
    $this->assertNull($user->fresh());
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->delete('/profile', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect('/profile');

    $this->assertNotNull($user->fresh());
});

test('profile offers a timezone list without creating learning data on a read', function () {
    Proverb::query()->create(['text' => 'Bonjour', 'translation' => 'Привет']);
    $this->actingAs(User::factory()->create())->get('/profile')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('practiceTimezone', null)
            ->where('timezones', fn ($zones) => in_array('Europe/Moscow', $zones->all(), true) && in_array('Europe/Paris', $zones->all(), true)));
    expect(LearningProfile::count())->toBe(0);
});

test('profile timezone is validated and saved without changing the selected learning level', function () {
    $this->seed(LearningLevelSeeder::class);
    $user = User::factory()->create();
    $profile = LearningProfile::factory()->create(['user_id' => $user->id, 'current_level' => 'A1', 'revision' => 3]);
    $input = ['name' => $user->name];
    $this->actingAs($user)->patch('/profile', [...$input, 'timezone' => 'Europe/Paris'])
        ->assertSessionHasNoErrors()->assertRedirect('/profile');
    expect($user->fresh()->timezone)->toBe('Europe/Paris')
        ->and($profile->fresh()->getRawOriginal('current_level'))->toBe('A1')
        ->and($profile->fresh()->revision)->toBe(4);
    $this->patch('/profile', [...$input, 'timezone' => 'Europe/Paris'])->assertSessionHasNoErrors();
    expect($profile->fresh()->revision)->toBe(4);
    $this->patch('/profile', [...$input, 'timezone' => 'Not/A_Timezone'])->assertSessionHasErrors('timezone');
    expect($user->fresh()->timezone)->toBe('Europe/Paris');
});

test('saving the detected timezone initializes it for new practice sessions', function () {
    $this->seed(LearningLevelSeeder::class);
    $user = User::factory()->create();
    $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'timezone' => 'Asia/Vladivostok'])
        ->assertSessionHasNoErrors();
    expect(app(\App\Services\Learning\AccountRunService::class)->profile($user))
        ->toMatchArray(['timezone' => 'Asia/Vladivostok', 'persisted' => false, 'current_level' => 'PRE_A1']);
});

test('site dates use the viewer timezone without altering the stored timestamp', function () {
    $request = \Illuminate\Http\Request::create('/posts');
    $request->setUserResolver(fn () => new User(['timezone' => 'Asia/Tokyo']));
    $instant = \Carbon\Carbon::parse('2026-11-22 16:00:00', 'UTC');

    expect(\App\Support\ViewerTime::format($instant, $request))->toBe('23.11.2026 01:00')
        ->and($instant->format('d.m.Y H:i T'))->toBe('22.11.2026 16:00 UTC');
});
