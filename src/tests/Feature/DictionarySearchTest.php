<?php

use App\Models\Word\Word;
use App\Models\Word\WordsPartOfSpeech;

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
