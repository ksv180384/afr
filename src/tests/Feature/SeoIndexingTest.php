<?php

use App\Support\InertiaSeoMeta;
use Illuminate\Http\Request;

test('dictionary word pages are marked noindex', function () {
    $meta = InertiaSeoMeta::make([
        'component' => 'Dictionary/DictionaryShow',
        'props' => [
            'word' => [
                'word' => 'bonjour',
                'translation' => 'привет',
                'transcription' => '[bɔ̃ʒuʁ]',
            ],
        ],
    ], Request::create('/dictionary/word/417'));

    expect($meta['noIndex'])->toBeTrue();
});

test('default seo description does not promote the removed lyrics section', function () {
    $meta = InertiaSeoMeta::make([
        'component' => 'Index/Index',
        'props' => [],
    ], Request::create('/'));

    expect($meta['description'])->not->toContain('тексты песен');
});

test('a curated grammar page uses its heading and description in structured data', function () {
    $meta = InertiaSeoMeta::make([
        'component' => 'Grammar/GrammarShow',
        'props' => ['grammarContent' => ['title' => 'Артикли']],
    ], Request::create('/grammar/item/1'));

    $copy = config('public_page_copy')['/grammar/item/1'];
    expect($meta['title'])->toBe($copy['title'].' | ApprendreFr')
        ->and($meta['h1'])->toBe($copy['h1'])
        ->and($meta['jsonLd'][0]['headline'])->toBe($copy['h1'])
        ->and($meta['jsonLd'][0]['description'])->toBe($copy['description']);
});

test('a different article at a curated address uses its own content', function () {
    $meta = InertiaSeoMeta::make([
        'component' => 'Grammar/GrammarShow',
        'props' => ['grammarContent' => ['title' => 'Другая тема', 'description' => 'Описание новой темы.']],
    ], Request::create('/grammar/item/1'));

    expect($meta['h1'])->toBe('Другая тема')
        ->and($meta['description'])->toBe('Описание новой темы.');
});

test('dictionary search keeps the selected language and search indexing rules', function () {
    $meta = InertiaSeoMeta::make([
        'component' => 'Dictionary/Dictionary',
        'props' => ['lang' => 'ru'],
    ], Request::create('/dictionary', 'GET', ['text' => 'дом']));

    expect($meta['h1'])->toBe('Русско-французский словарь')
        ->and($meta['noIndex'])->toBeTrue();
});

test('removed lyrics routes and malformed dictionary routes are unavailable', function () {
    $this->get('/lyrics/item/408.')->assertNotFound();
    $this->get('/dictionary/word/417.')->assertNotFound();
});
