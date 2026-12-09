<?php

use App\Models\Learning\DailyAssignment;
use App\Models\Learning\GuestSyncBatch;
use App\Models\Learning\GuestSyncEpisode;
use App\Models\Learning\LearningAttempt;
use App\Models\Learning\LearningContentReport;
use App\Models\Learning\LearningPresentation;
use App\Models\Learning\LearningProfile;
use App\Models\Learning\LearningRun;
use App\Models\Learning\LearningRunOperation;
use App\Models\Learning\PersonalVocabulary;
use App\Models\Proverb;
use App\Models\User\Rang;
use App\Models\User\User;
use App\Support\LegalDocuments;
use Database\Factories\Learning\PersonalVocabularyFactory;
use Database\Seeders\Learning\LearningLevelSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->freezeSecond();
    $this->seed(LearningLevelSeeder::class);
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    $this->admin = User::factory()->create(['rang_id' => $rank->id]);
    $this->url = '/admin/daily-practice/retention';
    $this->cutoff = now('UTC')->subMonthsNoOverflow(6);
});

it('lists only inactive accounts with practice and rechecks visits before resetting a selection', function () {
    $old = ['practice_retention_since' => $this->cutoff->copy()->subSecond()->toDateTimeString()];
    $owner = User::factory()->create($old + ['timezone' => 'Europe/Paris', 'word_exercise_dictionary' => 'site']);
    $returning = User::factory()->create($old);
    $boundary = User::factory()->create(['practice_retention_since' => $this->cutoff->toDateTimeString()]);
    User::factory()->create($old); // Six months of inactivity, but nothing to clear.
    $unselected = User::factory()->create($old + ['word_exercise_dictionary' => 'site']);
    foreach ([$owner, $returning, $boundary] as $user) {
        PersonalVocabulary::factory()->create(['user_id' => $user->id]);
    }

    $this->actingAs($this->admin)->get($this->url)->assertInertia(fn (Assert $p) => $p->where('candidates', null));
    $this->get($this->url.'?scan=1')->assertInertia(fn (Assert $p) => $p->where('candidates.total', 3)
        ->where('candidates.data.0.id', $owner->id)->where('candidates.data.0.words_count', 1)
        ->where('candidates.data.1.id', $returning->id)->where('candidates.data.2.id', $unselected->id));
    $updatedAt = $returning->updated_at;
    Proverb::create(['text' => 'Bonjour', 'translation' => 'Здравствуйте']);
    $this->actingAs($returning)->get('/profile')->assertOk();
    expect($returning->fresh()->practice_retention_since)->toBe(now('UTC')->toDateTimeString())
        ->and($returning->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();

    $input = ['ids' => [$owner->id, $returning->id, $boundary->id], 'confirmed' => true];
    $this->actingAs($this->admin)->post($this->url.'/reset', $input)->assertRedirect($this->url.'?scan=1')
        ->assertSessionHas('practiceResetResult', ['cleared' => 1, 'skipped' => 2]);
    $this->post($this->url.'/reset', $input)->assertSessionHas('practiceResetResult', ['cleared' => 0, 'skipped' => 3]);
    $this->assertDatabaseHas('users', ['id' => $owner->id, 'practice_reset_version' => 1, 'timezone' => 'Europe/Paris', 'word_exercise_dictionary' => 'personal']);
    $this->assertDatabaseHas('users', ['id' => $unselected->id, 'word_exercise_dictionary' => 'site']);
    $this->assertDatabaseHas('personal_vocabulary', ['user_id' => $returning->id]);
    $this->assertDatabaseHas('personal_vocabulary', ['user_id' => $boundary->id]);
    $this->assertDatabaseMissing('personal_vocabulary', ['user_id' => $owner->id]);
});

it('clears independent practice records, dependent history and legacy vocabulary sources', function () {
    $owner = User::factory()->create(['practice_retention_since' => $this->cutoff->copy()->subDay()]);
    $owned = ['user_id' => $owner->id];
    LearningProfile::create($owned);
    $run = LearningRun::factory()->create($owned);
    $presentation = LearningPresentation::factory()->create(['run_id' => $run->id]);
    LearningAttempt::factory()->create(['presentation_id' => $presentation->id]);
    $word = PersonalVocabulary::factory()->create($owned);
    PersonalVocabularyFactory::addSource($word, $run->session);
    DailyAssignment::create($owned + ['local_date' => now()->toDateString()]);
    LearningRunOperation::create($owned + ['client_event_id' => Str::uuid(), 'operation' => 'profile',
        'payload_hash' => hash('sha256', 'fixture'), 'receipt' => [], 'received_at' => now()]);
    LearningContentReport::create($owned + ['session_id' => $run->session_id, 'text' => 'Ошибка в вопросе']);
    $episode = GuestSyncEpisode::create(['guest_id' => Str::uuid(), 'owner_user_id' => $owner->id, 'started_at' => now()]);
    GuestSyncBatch::create(['episode_id' => $episode->id, 'guest_id' => $episode->guest_id, 'owner_user_id' => $owner->id,
        'batch_id' => Str::uuid(), 'payload_hash' => hash('sha256', 'fixture'), 'received_at' => now()]);

    $this->actingAs($this->admin)->post($this->url.'/reset', ['ids' => [$owner->id], 'confirmed' => true])
        ->assertSessionHas('practiceResetResult', ['cleared' => 1, 'skipped' => 0]);
    foreach (['learning_profiles', 'learning_runs', 'learning_attempts', 'learning_presentations', 'learning_run_operations',
        'daily_assignments', 'learning_vocabulary_legacy_studies', 'personal_vocabulary', 'learning_content_reports'] as $table) {
        $this->assertDatabaseMissing($table, $owned);
    }
    $this->assertDatabaseMissing('guest_sync_episodes', ['owner_user_id' => $owner->id]);
    $this->assertDatabaseMissing('guest_sync_batches', ['owner_user_id' => $owner->id]);
    $this->assertDatabaseHas('learning_sessions', ['id' => $run->session_id]);
    $this->assertDatabaseHas('learning_lexemes', ['lexeme_key' => $word->lexeme_key]);
    $this->get($this->url.'?scan=1')->assertInertia(fn (Assert $p) => $p->where('candidates.total', 0));
});

it('requires a verified administrator and explicit confirmation', function () {
    $owner = User::factory()->create(['practice_retention_since' => $this->cutoff->copy()->subDay()]);
    $word = PersonalVocabulary::factory()->create(['user_id' => $owner->id]);
    $input = ['ids' => [$owner->id], 'confirmed' => true];
    $this->getJson($this->url.'?scan=1')->assertUnauthorized();
    $this->postJson($this->url.'/reset', $input)->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson($this->url.'?scan=1')->assertForbidden();
    $this->postJson($this->url.'/reset', $input)->assertForbidden();
    $this->actingAs($this->admin)->postJson($this->url.'/reset', ['ids' => [$owner->id]])->assertUnprocessable();
    $this->postJson($this->url.'/reset', ['ids' => [], 'confirmed' => true])->assertUnprocessable();
    $this->assertDatabaseHas('personal_vocabulary', ['id' => $word->id]);
});

it('records a successful login even before the next page view', function () {
    $owner = User::factory()->create(['practice_retention_since' => $this->cutoff->copy()->subDay()]);
    LegalDocuments::record($owner);
    $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertSessionHasNoErrors();
    expect($owner->fresh()->practice_retention_since)->toBe(now('UTC')->toDateTimeString());
});
