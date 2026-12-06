<?php

use App\Models\DailyPostcard;
use App\Models\User\Rang;
use App\Models\User\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;

function postcardAdmin(): User
{
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);
    return User::factory()->create(['rang_id' => $rank->id]);
}

test('every annual date has a different ready-to-read postcard including leap day', function () {
    $start = CarbonImmutable::create(2000, 1, 1);
    $expected = collect(range(0, 365))->map(fn ($offset) => $start->addDays($offset)->format('m-d'));
    $cards = DailyPostcard::orderBy('day_key')->get();
    expect($cards->pluck('day_key')->all())->toBe($expected->all())
        ->and($cards->pluck('french')->unique())->toHaveCount(366);
    foreach ($cards as $card) {
        expect($card->translation)->not->toBeEmpty()
            ->and($card->transcription)->not->toBeEmpty()
            ->and($card->transcription)->toBe(DailyPostcard::cleanTranscription($card->transcription))
            ->and($card->category)->not->toBeEmpty();
        if ($card->category === 'Загадка') expect($card->answer)->not->toBeEmpty();
    }
    $this->getJson(route('postcards.show', '02-29'))->assertOk()->assertJsonPath('postcard.day_key', '02-29');
    DailyPostcard::whereKey('02-29')->delete();
    $this->getJson(route('postcards.show', '02-29'))->assertOk()->assertJsonPath('postcard', null);
});

test('editing and importing replace by annual date while independent valid rows still succeed', function () {
    $this->withoutVite()->actingAs(postcardAdmin());
    $this->get(route('admin.daily-postcards.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) =>
        $page->component('DailyPostcards/Index', false)->has('days', 366));
    $url = route('admin.daily-postcards.store');
    $new = ['day_key' => '02-29', 'french' => "Ça marche !\nÀ demain, Nina.", 'transcription' => "[Са / марш!]\n/А дёмэ(н), Нина./", 'translation' => 'Договорились! До завтра, Нина.'];
    DailyPostcard::whereKey('02-29')->delete();
    $this->postJson($url, ['cards' => [$new]])->assertOk()->assertJsonPath('results.02-29.created', true);
    $changes = [
        [...$new, 'translation' => 'До завтра!', 'category' => 'Встреча'],
        [...$new, 'day_key' => '12-02', 'french' => ''],
        [...$new, 'day_key' => '04-31'],
    ];
    $original = DailyPostcard::find('12-02')->french;
    $this->postJson($url, ['cards' => $changes])->assertOk()->assertJsonPath('results.02-29.created', false)
        ->assertJsonStructure(['results' => ['12-02' => ['error'], '04-31' => ['error']]]);
    $this->getJson(route('postcards.show', '02-29'))->assertJsonPath('postcard.translation', 'До завтра!')
        ->assertJsonPath('postcard.transcription', "Са марш!\nА дёмэ(н), Нина.")
        ->assertJsonPath('postcard.french', $new['french'])->assertJsonPath('postcard.category', 'Встреча');
    $this->postJson($url, ['cards' => [$new]])->assertOk();
    expect(DailyPostcard::find('02-29')->category)->toBeNull()->and(DailyPostcard::find('12-02')->french)->toBe($original);
    $this->postJson($url, ['cards' => [[...$new, 'transcription' => '[/]']]])
        ->assertOk()->assertJsonStructure(['results' => ['02-29' => ['error']]]);
    $this->postJson($url, ['cards' => [$new, $new]])->assertUnprocessable();
    $this->assertDatabaseCount('daily_postcards', 366);
});

test('the calendar and all writes require an administrator', function () {
    $url = route('admin.daily-postcards.store');
    $this->postJson($url)->assertUnauthorized();
    $this->postJson(route('admin.daily-postcards.import'))->assertUnauthorized();
    $this->getJson(route('admin.daily-postcards.export'))->assertUnauthorized();
    $this->actingAs(User::factory()->create())->get(route('admin.daily-postcards.index'))->assertRedirect(route('index'));
    $this->postJson($url)->assertRedirect(route('index'));
    $this->postJson(route('admin.daily-postcards.import'))->assertRedirect(route('index'));
    $this->getJson(route('admin.daily-postcards.export'))->assertRedirect(route('index'));
});

test('the exported calendar includes saved edits and imports back without changes', function () {
    $this->actingAs(postcardAdmin());
    $edit = [
        'day_key' => '02-29', 'category' => 'Загадка', 'french' => "Qui suis-je ?\nJe reviens en février.",
        'transcription' => "Ки сюи-ж?\nЖё рёвьен ан февриэ.", 'translation' => "Кто я?\nЯ возвращаюсь в феврале.",
        'answer' => 'Le 29 février — 29 февраля.',
    ];
    $this->postJson(route('admin.daily-postcards.store'), ['cards' => [$edit]])
        ->assertOk()->assertJsonPath('results.02-29.created', false);

    $expected = DailyPostcard::orderBy('day_key')->get()->toArray();
    $download = $this->get(route('admin.daily-postcards.export'))->assertOk()
        ->assertDownload('daily_postcards.json')->assertHeader('Content-Type', 'application/json')
        ->assertJsonCount(366);
    expect($download->json())->toBe($expected)
        ->and(collect($download->json())->firstWhere('day_key', '02-29'))->toBe($edit);

    DailyPostcard::whereKey('02-29')->delete();
    DailyPostcard::whereKey('12-31')->update(['translation' => 'Другой перевод.']);
    $file = UploadedFile::fake()->createWithContent('daily_postcards.json', $download->getContent());
    $this->post(route('admin.daily-postcards.import'), ['calendar' => $file], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('created', 1)->assertJsonPath('updated', 365);
    expect(DailyPostcard::orderBy('day_key')->get()->toArray())->toBe($expected);
});

test('one JSON upload restores the complete calendar and can be repeated', function () {
    $this->actingAs(postcardAdmin());
    $json = file_get_contents(database_path('data/daily_postcards.json'));
    $expected = collect(json_decode($json, true))->keyBy('day_key');
    DailyPostcard::whereKey('02-29')->delete();
    DailyPostcard::whereKey('01-01')->update(['french' => 'Ancienne carte', 'answer' => 'Ancienne réponse']);

    foreach ([1, 0] as $created) {
        $file = UploadedFile::fake()->createWithContent('daily_postcards.json', "\xEF\xBB\xBF".$json);
        $this->post(route('admin.daily-postcards.import'), ['calendar' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonCount(366, 'days')->assertJsonPath('created', $created)
            ->assertJsonPath('updated', 366 - $created);
    }
    $this->assertDatabaseCount('daily_postcards', 366);
    foreach ($expected as $card) {
        $this->assertDatabaseHas('daily_postcards', $card);
    }
});

test('a partial JSON calendar overwrites matching dates in file order', function () {
    $this->actingAs(postcardAdmin());
    $other = DailyPostcard::findOrFail('12-31');
    $original = DailyPostcard::findOrFail('01-02')->getAttributes();
    $last = [...$original, 'translation' => 'Новый перевод.', 'transcription' => '[Бон анэ!]'];
    unset($last['answer'], $last['category']);
    $file = UploadedFile::fake()->createWithContent('calendar.json', json_encode([$original, $last]));
    $this->post(route('admin.daily-postcards.import'), ['calendar' => $file], ['Accept' => 'application/json'])
        ->assertOk()->assertExactJson(['days' => ['01-02'], 'created' => 0, 'updated' => 1]);
    $this->getJson(route('postcards.show', '01-02'))->assertJsonPath('postcard.translation', 'Новый перевод.')
        ->assertJsonPath('postcard.transcription', 'Бон анэ!')->assertJsonPath('postcard.answer', null)
        ->assertJsonPath('postcard.category', null);
    expect($other->fresh()->getAttributes())->toBe($other->getAttributes());
});

test('invalid JSON or an invalid card rejects the whole upload', function () {
    $this->actingAs(postcardAdmin());
    $original = DailyPostcard::findOrFail('01-01');
    $first = [...$original->getAttributes(), 'translation' => 'Черновик'];
    foreach (['{', '{}', '[]', json_encode([$first, null]),
        json_encode([$first, [...$first, 'day_key' => '02-30']]),
        json_encode([$first, [...$first, 'day_key' => '02-29', 'transcription' => '[/]']]),
        json_encode([$first, [...$first, 'day_key' => '12-31', 'translation' => (object) []]]),
    ] as $invalid) {
        $file = UploadedFile::fake()->createWithContent('calendar.json', $invalid);
        $this->post(route('admin.daily-postcards.import'), ['calendar' => $file], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('calendar');
        expect($original->fresh()->getAttributes())->toBe($original->getAttributes());
    }
});

test('new year postcards span the ten days before midnight and the first five days of January', function () {
    foreach ([...range(22, 31), ...range(1, 5)] as $day) {
        $key = sprintf('%02d-%02d', $day > 5 ? 12 : 1, $day);
        expect(DailyPostcard::findOrFail($key)->french)->toMatch('/Nouvel An|nouvelle année|bonne année/iu');
    }
    expect(DailyPostcard::findOrFail('12-25')->french)->toContain('Noël')
        ->and(DailyPostcard::findOrFail('01-07')->french)->toContain('Noël')
        ->and(DailyPostcard::findOrFail('05-09')->french)->toContain('Victoire')
        ->and(DailyPostcard::findOrFail('07-14')->french)->toContain('fête nationale');
});

test('the calendar upgrade changes original content and preserves editorial changes on reruns', function () {
    $countdown = DailyPostcard::findOrFail('12-22');
    $newStory = $countdown->getAttributes();
    $countdown->update([
        'french' => 'Un cadeau emballé est un cadeau déjà enveloppé de papier.',
        'transcription' => 'э(н) кадо а(н)балэ эт э(н) кадо дэжа а(н)влопэ дё папйэ',
        'translation' => '«Un cadeau emballé» — это подарок, уже завёрнутый в бумагу.',
    ]);
    $ordinary = DailyPostcard::findOrFail('12-02');
    $newReading = $ordinary->transcription;
    $ordinary->update([
        'transcription' => 'мо(н) ша апра(н) лё фра(н)сэ пур лэ(н)ста(н) иль ко(н)пра(н) сюрту фромаж',
        'translation' => 'Редакторский перевод.',
    ]);
    $custom = DailyPostcard::findOrFail('01-01');
    $custom->update([
        'french' => 'Une tasse chaude entre les mains, et le matin paraît déjà plus doux.',
        'transcription' => 'юн тас шод а(н)тр лэ мэ(н) э лё матэ(н) парэ дэжа плю ду',
        'translation' => 'Семейная версия.',
    ]);
    $customStory = $custom->getAttributes();
    $olderEdition = DailyPostcard::findOrFail('01-25');
    $olderEdition->update([
        'french' => 'Donne un nom précis à une petite envie.',
        'transcription' => 'дон э(н) но(н) прэси а юн пётит а(н)ви',
    ]);
    $migration = require database_path('migrations/2026_12_02_000003_update_daily_postcard_holidays_and_readings.php');
    $migration->up();
    expect($countdown->fresh()->getAttributes())->toBe($newStory)
        ->and($ordinary->fresh()->transcription)->toBe($newReading)
        ->and($ordinary->fresh()->translation)->toBe('Редакторский перевод.')
        ->and($custom->fresh()->getAttributes())->toBe($customStory)
        ->and($olderEdition->fresh()->transcription)->toBe($olderEdition->transcription);

    $ordinary->update(['transcription' => 'Моя запись!']);
    $migration->up();
    expect($ordinary->fresh()->transcription)->toBe('Моя запись!');
});
