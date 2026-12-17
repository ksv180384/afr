<?php

use App\Models\User\Rang;
use App\Models\User\User;
use App\Services\Books\BookLibrary;
use App\Services\Books\ChapterValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->bookRoot = storage_path('framework/testing/books-'.Str::uuid());
    app()->instance(BookLibrary::class, new BookLibrary($this->bookRoot));
});

afterEach(function () {
    Illuminate\Support\Facades\File::deleteDirectory($this->bookRoot);
});

function bookEditor(): User
{
    $rank = Rang::firstOrCreate(['alias' => 'administrator'], ['title' => 'Администратор']);

    return User::factory()->create(['rang_id' => $rank->id]);
}

function sampleChapter(): array
{
    return app(BookLibrary::class)->chapter('le-petit-chaperon-rouge', 1);
}

// On a clean checkout use silent CBR frames in the isolated test library.
// With local recordings installed, always verify the actual files and their hashes.
function prepareBookTestAudio(string $slug = 'le-petit-chaperon-rouge'): void
{
    if (glob(resource_path('books/audio/*.mp3'))) {
        return;
    }

    $library = app(BookLibrary::class);
    $frame = "\xff\xf3\x84\xc4".str_repeat("\0", 188);
    foreach ($library->catalog()[$slug]['chapters'] as $entry) {
        $chapter = $library->chapter($slug, $entry['number']);
        foreach ($chapter['sentences'] as $i => $line) {
            $bytes = str_repeat($frame, intdiv($line['ms'], 24));
            $hash = hash('sha256', $bytes);
            $library->storeTake($hash, base64_encode($bytes));
            $chapter['sentences'][$i]['take'] = $hash;
        }
        $library->save($chapter, true);
    }
}

test('book pages expose a complete original and byte-addressable chapter audio', function (string $slug, string $title, int $count) {
    prepareBookTestAudio($slug);
    $this->withoutVite();
    $this->get('/books')->assertOk()->assertInertia(fn (AssertableInertia $page) =>
        $page->component('Books/Index', false)->where('books', fn ($books) => $books->contains('slug', $slug)));
    $this->get("/books/$slug/999")->assertNotFound();
    $library = app(BookLibrary::class);
    expect($library->catalog()[$slug]['chapters'])->toHaveCount($count);
    $editing = $library->catalog(true)[$slug]['chapters'];
    foreach ($library->catalog()[$slug]['chapters'] as $index => $entry) {
        expect($entry)->not->toHaveKeys(['count', 'recorded']);
        $number = $entry['number'];
        $this->get("/books/$slug/$number")->assertOk()->assertInertia(fn (AssertableInertia $page) =>
            $page->component('Books/Read', false)->where('chapter.title', $title)->where('chapter.number', $number));
        $this->get("/books/$slug/$number/audio", ['Range' => 'bytes=100-199'])->assertStatus(206)
            ->assertHeader('Content-Type', 'audio/mpeg')->assertHeader('Content-Length', '100');
        $chapter = $library->chapter($slug, $number);
        expect($editing[$index]['recorded'])->toBe(count($chapter['sentences']))
            ->and($editing[$index]['count'])->toBe(count($chapter['sentences']));
        $validated = app(ChapterValidator::class)->validate($chapter, true);
        expect($validated['sentences'])->toBe($chapter['sentences']);
        expect(filesize($library->track($chapter)))->toBe($entry['ms'] * 8);
        foreach ($chapter['sentences'] as $row) {
            expect(hash_file('sha256', $library->take($row['take'])))->toBe($row['take'])
                ->and($row['notes'])->not->toBeEmpty();
        }
    }
})->with([
    ['le-petit-chaperon-rouge', 'Красная Шапочка', 2],
    ['cendrillon', 'Золушка', 3],
    ['le-chat-botte', 'Кот в сапогах', 3],
    ['la-parure', 'Ожерелье', 3],
    ['boule-de-suif', 'Пышка', 12],
]);

test('a missing recording does not leave a partial track or break the reading page', function () {
    $this->withoutVite();
    $library = app(BookLibrary::class);
    $chapter = sampleChapter();
    $chapter['sentences'][0]['take'] = str_repeat('0', 64);
    $library->save($chapter, true);
    $this->get('/books/le-petit-chaperon-rouge/1')->assertOk();
    $this->get('/books/le-petit-chaperon-rouge/1/audio')->assertNotFound();
    expect(glob($this->bookRoot.'/tracks/*'))->toBeEmpty();
    $this->actingAs(bookEditor())->get('/admin/books/export?slug=le-petit-chaperon-rouge&number=1')->assertNotFound();
});

test('book pronunciation follows the French typography without losing nasal sounds and stress', function () {
    $fr = "« Mon Loup ! »\n— Comment ça va ?";
    $expected = "« Мон: Лу ! »\n— Кома́н: са ва ?";
    expect(ChapterValidator::transcription($fr, '[мон: лу кома́н: СА ВА]'))->toBe($expected)
        ->and(ChapterValidator::transcription($fr, $expected))->toBe($expected)
        ->and(ChapterValidator::transcription('C’est joli.', '[Сэ жоли́.]'))->toBe('Сэ жоли́.');
});

test('an editor can keep the narrator inside a character’s line and import old pronunciation', function () {
    $chapter = sampleChapter();
    $chapter['sentences'] = [[
        'fr' => '— Qui ? dit le Loup.', 'voice' => 'wolf', 'narration' => 'dit le Loup.',
        'paragraph' => true, 'notes' => [], 'transcription' => '[ки ди лё лу]',
    ]];
    $row = app(ChapterValidator::class)->validate($chapter, false)['sentences'][0];
    expect($row['transcription'])->toBe('— Ки ? ди лё Лу.')
        ->and($row['narration'])->toBe('dit le Loup.');
});

test('only an editor can manage books and generation is local only', function () {
    $this->getJson('/admin/books')->assertUnauthorized();
    $this->actingAs(User::factory()->create())->get('/admin/books')->assertRedirect(route('index'));
    $this->actingAs(bookEditor())->postJson('/admin/books/generate', [])->assertNotFound();
    $this->withoutVite()->get('/admin/books')->assertOk()->assertInertia(fn (AssertableInertia $page) =>
        $page->component('BookEditor/Index', false)->has('catalog'));
    $this->getJson('/admin/books/chapter?slug=../x&number=1')->assertUnprocessable();
});

test('an unpublished revision never replaces the live chapter and an exported chapter can be reloaded', function () {
    prepareBookTestAudio();
    $this->actingAs(bookEditor());
    $data = sampleChapter();
    $data['slug'] = $slug = 'test-'.Str::uuid();
    $data['sentences'] = [$data['sentences'][0]];
    $input = ['data' => $data, 'publish' => false];
    $this->postJson('/admin/books/save', $input)->assertOk();
    $this->get("/books/$slug/1")->assertNotFound();
    $this->postJson('/admin/books/save', ['data' => $data, 'publish' => true])->assertOk();
    $input['data']['chapter'] = 'Новая редакция';
    $this->postJson('/admin/books/save', $input)->assertOk();
    expect(app(BookLibrary::class)->chapter($slug, 1)['chapter'])->toBe($data['chapter']);
    $this->getJson("/admin/books/chapter?slug=$slug&number=1")->assertJsonPath('chapter', 'Новая редакция');
    $archive = $this->getJson("/admin/books/export?slug=$slug&number=1")->assertOk()->getContent();
    $file = UploadedFile::fake()->createWithContent('book.json', $archive);
    $this->postJson('/admin/books/import', ['file' => $file])->assertOk()
        ->assertJsonPath('sentences.0.starts', $data['sentences'][0]['starts']);
});

test('publication rejects broken audio timing, incomplete translation and mismatched annotations', function () {
    $this->actingAs(bookEditor());
    $data = sampleChapter();
    $data['slug'] = 'test-'.Str::uuid();
    $first = $data['sentences'][0];
    foreach ([
        ['starts' => [0]], ['starts' => array_fill(0, count($first['starts']), 5)],
        ['take' => str_repeat('0', 64)], ['ms' => 42], ['take' => '../test'],
        ['translation' => ''], ['transcription' => '[]'], ['notes' => [['phrase' => 'absent', 'body' => 'нет']]],
        ['narration' => 'autre phrase'], ['voice' => 'unknown'],
    ] as $invalid) {
        $data['sentences'] = [array_replace($first, $invalid)];
        $this->postJson('/admin/books/save', ['data' => $data, 'publish' => true])->assertUnprocessable();
    }
});
