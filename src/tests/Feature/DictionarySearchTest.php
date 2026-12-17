<?php

use App\Models\Word\Word;
use App\Models\Word\WordsPartOfSpeech;

it('permanently redirects old word searches to the first page of dictionary results', function (string $text, string $lang) {
    $this->withoutVite();
    $url = '/word/search?text='.rawurlencode($text).'&page=4';
    $response = $this->get($url)->assertStatus(301)->assertRedirectToRoute('dictionary', ['text' => $text]);

    $this->get($response->headers->get('Location'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Dictionary/Dictionary', false)->where('query.text', $text)
        ->where('lang', $lang)->where('pagination.current_page', 1));
})->with([
    ['bonjour', 'fr'],
    ['à côté', 'fr'],
    ['добрый день', 'ru'],
    ['café + thé & sucre', 'fr'],
]);

it('redirects empty or malformed old searches to the dictionary without a filter', function (string $suffix) {
    $this->get('/word/search'.$suffix)->assertStatus(301)->assertRedirectToRoute('dictionary');
})->with(['', '?text=', '?text=%20', '?text%5B%5D=bonjour']);

it('finds accented French words and Russian translations in the filtered dictionary', function () {
    $this->withoutVite();
    $noun = WordsPartOfSpeech::create(['title' => 'Существительное']);
    Word::create(['word' => 'à côté', 'translation' => 'рядом, поблизости']);
    Word::create(['word' => 'le côté', 'translation' => 'бок, сторона', 'id_part_of_speech' => $noun->id]);
    Word::create(['word' => 'côté', 'translation' => 'сторона', 'id_part_of_speech' => $noun->id]);

    $this->get(route('dictionary', ['text' => 'côté']))->assertInertia(fn ($page) => $page
        ->where('lang', 'fr')->where('pagination.total', 3)->where('dictionaryWords.0.word', 'côté'));

    $this->get(route('dictionary', ['text' => 'сторона', 'parts_of_speech' => $noun->id]))
        ->assertInertia(fn ($page) => $page->where('lang', 'ru')->where('pagination.total', 2)
            ->where('dictionaryWords.0.translation', 'côté')->where('dictionaryWords.1.word_original', 'бок, сторона'));

    foreach (['%', '_'] as $literal) {
        $this->get(route('dictionary', ['text' => $literal]))->assertInertia(fn ($page) => $page->has('dictionaryWords', 0));
    }
});
