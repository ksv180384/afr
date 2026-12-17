<?php

namespace App\Support;

final class BookSeo
{
    private static function image(string $slug): string
    {
        $path = "books-og/$slug.png";

        return asset(is_file(public_path($path)) ? $path : 'books-og/catalog.png');
    }

    private static function book(array $book): array
    {
        $url = route('books.read', [$book['slug'], $book['chapters'][0]['number']]);

        return [
            '@type' => 'Book', '@id' => $url.'#book', 'url' => $url,
            'name' => $book['fr'], 'alternateName' => $book['title'], 'inLanguage' => 'fr',
            'author' => ['@type' => 'Person', 'name' => $book['author']],
            'image' => self::image($book['slug']),
        ];
    }

    private static function graph(array $entity, array $extra = []): array
    {
        $links = [['Главная', url('/')], ['Книги на французском', route('books.index')], ...$extra];
        $items = [];
        foreach ($links as $i => [$name, $url]) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $url];
        }

        return ['@context' => 'https://schema.org', '@graph' => [
            $entity, ['@type' => 'BreadcrumbList', 'itemListElement' => $items],
        ]];
    }

    public static function index(array $meta, array $books): array
    {
        $items = [];
        foreach ($books as $book) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'item' => self::book($book)];
        }

        return [
            ...$meta, 'h1' => 'Книги на французском',
            'title' => 'Книги на французском языке с аудио и переводом | ApprendreFr',
            'description' => 'Читайте и слушайте книги на французском языке с переводом на русский, транскрипцией и пояснениями. Сказки и рассказы в оригинале с озвучкой каждого предложения.',
            'imageUrl' => self::image('catalog'),
            'jsonLd' => self::graph(['@type' => 'ItemList', 'name' => 'Книги на французском', 'itemListElement' => $items]),
        ];
    }

    public static function chapter(array $meta, array $book, array $chapter): array
    {
        $entity = self::book($book);
        $name = $book['title'];
        $number = $chapter['number'];
        $heading = "Часть $number — ".$chapter['chapter'];
        $url = $meta['canonicalUrl'];

        return [
            ...$meta, 'h1' => "$name. $heading",
            'title' => "$name — {$book['author']} на французском с аудио и переводом | Часть $number | ApprendreFr",
            'description' => "«{$name}» ({$book['fr']}), {$book['author']}. $heading. Читайте и слушайте оригинал с переводом, русской транскрипцией и разбором выражений.",
            'imageUrl' => $entity['image'],
            'jsonLd' => self::graph([
                '@type' => 'Chapter', 'name' => $heading, 'position' => $number,
                'url' => $url, 'inLanguage' => 'fr', 'isPartOf' => $entity,
            ], [["$name. $heading", $url]]),
        ];
    }
}
