<?php

use App\Models\FeedbackMessage;
use App\Models\User\Rang;
use App\Models\User\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->admin = User::factory()->create(['rang_id' => $rank->id]);
    $this->sender = User::factory()->create();
});

it('accepts feedback only from signed in users and takes the sender and initial status from the server', function () {
    $url = route('feedback.store');
    $this->postJson($url, ['message' => 'Тест'])->assertUnauthorized();
    $sender = User::factory()->unverified()->create();
    $this->actingAs($sender);
    foreach (['  ', ['text'], str_repeat('а', 4001)] as $invalid) {
        $this->postJson($url, ['message' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('message');
    }

    $response = $this->postJson($url, [
        'message' => "  Есть идея!\nВторая строка  ", 'user_id' => $this->admin->id, 'read_at' => now(),
    ])->assertCreated();
    $item = FeedbackMessage::sole();
    $response->assertExactJson(['id' => $item->id]);
    expect($item->message)->toBe("Есть идея!\nВторая строка")
        ->and($item->user_id)->toBe($sender->id)
        ->and($item->read_at)->toBeNull();
});

it('limits submissions per account and verifies the csrf token', function () {
    $this->actingAs($this->sender);
    $data = ['message' => 'Предложение'];
    $this->app->detectEnvironment(fn () => 'local');
    $this->postJson('/feedback', $data)->assertStatus(419);
    $this->app->detectEnvironment(fn () => 'testing');
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/feedback', $data)->assertCreated();
    }
    $this->postJson('/feedback', $data)->assertTooManyRequests();
    $this->actingAs($this->admin)->postJson('/feedback', $data)->assertCreated();
    expect(FeedbackMessage::count())->toBe(6);
});

it('keeps the inbox, read state and count private to the admin area', function () {
    $item = FeedbackMessage::create(['user_id' => $this->sender->id, 'message' => 'Письмо']);
    $read = route('admin.feedback.read', $item);
    $this->getJson(route('admin.feedback'))->assertUnauthorized();
    $this->postJson($read, ['read' => true])->assertUnauthorized();
    $this->actingAs($this->sender)->get(route('admin.feedback'))->assertRedirect(route('index'));
    $this->post($read, ['read' => true])->assertRedirect(route('index'));
    expect($item->fresh()->read_at)->toBeNull();
    $this->actingAs($this->admin)->get(route('grammar'))->assertInertia(fn (Assert $page) => $page
        ->where('unreadFeedbackCount', null)->missing('messages'));
    $this->postJson($read, ['read' => 'something'])->assertUnprocessable();
    $this->postJson(route('admin.feedback.read', 999999), ['read' => true])->assertNotFound();
});

it('allows administrators to open the migration panel before installing feedback', function () {
    (require database_path('migrations/2026_12_13_000000_create_feedback_messages_table.php'))->down();
    $this->actingAs($this->admin)->get(route('admin.migrations'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('unreadFeedbackCount', null));
});

it('counts and filters feedback independently of practice and only marks messages on explicit action', function () {
    $this->actingAs($this->sender)->postJson('/feedback', ['message' => 'Первое'])->assertCreated();
    $this->postJson('/feedback', ['message' => 'Второе'])->assertCreated();
    $item = FeedbackMessage::latest('id')->firstOrFail();
    $url = route('admin.feedback', ['status' => 'unread']);
    $this->actingAs($this->admin)->get($url)->assertInertia(fn (Assert $page) => $page
        ->component('Feedback/Index', false)->where('status', 'unread')->where('messages.total', 2)
        ->where('messages.data.0.message', 'Второе')->where('messages.data.0.user.name', $this->sender->name)
        ->where('messages.data.0.user.email', $this->sender->email)->missing('messages.data.0.user.password')
        ->where('unreadFeedbackCount', 2)->where('openReportsCount', 0));
    expect($item->fresh()->read_at)->toBeNull();

    $this->from($url)->post(route('admin.feedback.read', $item), ['read' => true])->assertRedirect($url);
    expect($item->fresh()->read_at)->not->toBeNull();
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('messages.total', 1)->where('messages.data.0.message', 'Первое')->where('unreadFeedbackCount', 1));
    $this->get(route('admin.feedback', ['status' => 'read']))->assertInertia(fn (Assert $page) => $page
        ->where('messages.total', 1)->where('messages.data.0.id', $item->id)->where('unreadFeedbackCount', 1));
    $this->get(route('admin.feedback'))->assertInertia(fn (Assert $page) => $page
        ->where('status', null)->where('messages.total', 2)->where('unreadFeedbackCount', 1));
    $this->post(route('admin.feedback.read', $item), ['read' => false])->assertRedirect();
    $this->get(route('admin.index'))->assertInertia(fn (Assert $page) => $page->where('unreadFeedbackCount', 2));
});

it('keeps the unread filter when the last message on a page is marked as read', function () {
    for ($i = 0; $i < 21; $i++) {
        FeedbackMessage::create(['user_id' => $this->sender->id, 'message' => "Сообщение $i"]);
    }
    $url = route('admin.feedback', ['status' => 'unread', 'page' => 2]);
    $this->actingAs($this->admin)->get($url)->assertInertia(fn (Assert $page) => $page
        ->has('messages.data', 1)->where('messages.data.0.message', 'Сообщение 0'));
    $this->from($url)->post(route('admin.feedback.read', FeedbackMessage::oldest('id')->first()), ['read' => true]);
    $this->get($url)->assertRedirect(route('admin.feedback', ['status' => 'unread', 'page' => 1]));
});
