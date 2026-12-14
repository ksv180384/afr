<?php

namespace App\Support;

use App\Services\App\HtmlTruncatorService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class InertiaSeoMeta
{
    private const BRAND = 'ApprendreFr';

    public static function render(string $component, array $props = []): Response
    {
        $meta = self::make(['component' => $component, 'props' => $props]);

        return Inertia::render($component, [
            ...$props,
            'pageSeo' => [
                'h1' => $meta['h1'],
                'head' => [
                    'title' => Str::beforeLast($meta['title'], ' | '.self::BRAND),
                    'description' => $meta['description'],
                    'canonicalUrl' => $meta['canonicalUrl'],
                    'noIndex' => $meta['noIndex'],
                    'jsonLd' => $meta['jsonLd'],
                ],
            ],
        ]);
    }

    public static function make(array $page, ?Request $request = null): array
    {
        $request ??= request();

        $component = $page['component'] ?? null;
        $canonicalUrl = $request->url();
        $appName = config('app.name', self::BRAND);

        $meta = [
            'title' => $appName,
            'description' => 'Изучайте французский язык: грамматика, уроки и словарь с переводом и транскрипцией.',
            'canonicalUrl' => $canonicalUrl,
            'imageUrl' => asset('img/og-default.jpg'),
            'noIndex' => $request->is('daily', 'daily/*', 'profile', 'profile/*', 'admin', 'admin/*', 'search', 'song/search*', 'word/search'),
            'jsonLd' => null,
            'pageType' => $component,
            'h1' => null,
        ];

        if ($pageSeo = data_get($page, 'props.pageSeo')) {
            return [
                ...$meta,
                ...$pageSeo['head'],
                'title' => $pageSeo['head']['title'].' | '.self::BRAND,
                'h1' => $pageSeo['h1'],
            ];
        }

        $props = $page['props'] ?? [];
        $copy = config('public_page_copy')['/'.ltrim($request->path(), '/')] ?? null;
        $content = match ($component) {
            'Grammar/GrammarShow' => $props['grammarContent'] ?? null,
            'Lessons/LessonShow' => $props['lessonContent'] ?? null,
            'Post/PostShow' => $props['post'] ?? null,
            default => null,
        };
        if (isset($copy['source_title']) && $copy['source_title'] !== trim((string) data_get($content, 'title'))) {
            $copy = null;
        }

        if ($copy || $content || $component === 'Dictionary/Dictionary') {
            $appName = self::BRAND;
        }

        $meta = match ($component) {
            'Info/LegalDocument' => [
                ...$meta,
                'title' => $page['props']['title'].' — apprendrefr.ru',
                'description' => $page['props']['title'].' сайта apprendrefr.ru',
                'noIndex' => true,
            ],
            'Grammar/Grammar' => self::grammarIndex($meta, $appName),
            'Grammar/GrammarShow' => self::grammarShow($meta, $appName, data_get($page, 'props.grammarContent'), $canonicalUrl, $copy),
            'Lessons/Lessons' => self::lessonsIndex($meta, $appName),
            'Lessons/LessonShow' => self::lessonShow($meta, $appName, data_get($page, 'props.lessonContent'), $canonicalUrl, $copy),
            'Dictionary/Dictionary' => self::dictionaryIndex($meta, $appName, $request, $props['lang'] ?? null),
            'Dictionary/DictionaryShow' => self::dictionaryShow($meta, $appName, data_get($page, 'props.word')),
            'Post/PostShow' => self::postShow($meta, $appName, data_get($page, 'props.post'), $canonicalUrl, $copy),
            default => $meta,
        };

        if ($copy && ! $meta['noIndex']) {
            $meta['title'] = $copy['title'].' | '.self::BRAND;
            $meta['description'] = $copy['description'];
            $meta['h1'] = $copy['h1'];
            if ($component === 'Index/Index') {
                $meta['jsonLd'] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'WebSite',
                    'name' => self::BRAND,
                    'url' => $canonicalUrl,
                    'description' => $copy['description'],
                    'inLanguage' => 'ru',
                ];
            }
        }

        return $meta;
    }

    private static function grammarIndex(array $meta, string $appName): array
    {
        return [
            ...$meta,
            'title' => 'Грамматика французского языка | '.$appName,
            'description' => 'Грамматика французского языка: правила, объяснения и примеры для изучающих французский.',
        ];
    }

    private static function grammarShow(array $meta, string $appName, mixed $content, string $canonicalUrl, ?array $copy): array
    {
        $title = $copy['h1'] ?? data_get($content, 'title');

        if (! $title) {
            return $meta;
        }

        $description = ($copy['description'] ?? data_get($content, 'description')) ?: 'Грамматика французского языка: '.$title.'. Правила, объяснения и примеры.';
        $articleEntityId = $canonicalUrl.'#article';
        $breadcrumbsEntityId = $canonicalUrl.'#breadcrumbs';

        return [
            ...$meta,
            'title' => $title.' - грамматика французского языка | '.$appName,
            'h1' => $title,
            'description' => $description,
            'jsonLd' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Article',
                    '@id' => $articleEntityId,
                    'headline' => $title,
                    'description' => $description,
                    'inLanguage' => 'ru',
                    'mainEntityOfPage' => $canonicalUrl,
                    'url' => $canonicalUrl,
                    'isPartOf' => [
                        '@type' => 'WebSite',
                        'name' => $appName,
                        'url' => url('/'),
                    ],
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    '@id' => $breadcrumbsEntityId,
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Главная',
                            'item' => url('/'),
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => 'Грамматика',
                            'item' => route('grammar'),
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 3,
                            'name' => $title,
                            'item' => $canonicalUrl,
                        ],
                    ],
                ],
            ],
        ];
    }

    private static function lessonsIndex(array $meta, string $appName): array
    {
        return [
            ...$meta,
            'title' => 'Уроки французского языка | '.$appName,
            'description' => 'Уроки французского языка для начинающих: темы для общения, слова, упражнения и произношение.',
        ];
    }

    private static function lessonShow(array $meta, string $appName, mixed $content, string $canonicalUrl, ?array $copy): array
    {
        $title = $copy['h1'] ?? data_get($content, 'title');

        if (! $title) {
            return $meta;
        }

        $description = ($copy['description'] ?? data_get($content, 'description')) ?: 'Урок французского языка: '.$title.'. Слова, примеры и упражнения для начинающих.';
        $learningEntityId = $canonicalUrl.'#learning-resource';
        $breadcrumbsEntityId = $canonicalUrl.'#breadcrumbs';

        return [
            ...$meta,
            'title' => $title.' - урок французского языка | '.$appName,
            'h1' => $title,
            'description' => $description,
            'jsonLd' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'LearningResource',
                    '@id' => $learningEntityId,
                    'name' => $title,
                    'description' => $description,
                    'educationalLevel' => 'beginner',
                    'learningResourceType' => 'lesson',
                    'inLanguage' => 'ru',
                    'mainEntityOfPage' => $canonicalUrl,
                    'url' => $canonicalUrl,
                    'isPartOf' => [
                        '@type' => 'WebSite',
                        'name' => $appName,
                        'url' => url('/'),
                    ],
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    '@id' => $breadcrumbsEntityId,
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Главная',
                            'item' => url('/'),
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => 'Уроки',
                            'item' => route('lessons'),
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 3,
                            'name' => $title,
                            'item' => $canonicalUrl,
                        ],
                    ],
                ],
            ],
        ];
    }

    private static function dictionaryIndex(array $meta, string $appName, Request $request, ?string $lang): array
    {
        $dictionaryTitle = ($lang ?? $request->query('lang')) === 'ru'
            ? 'Русско-французский словарь'
            : 'Французско-русский словарь';

        return [
            ...$meta,
            'h1' => $dictionaryTitle,
            'title' => $dictionaryTitle.' | '.$appName,
            'description' => $dictionaryTitle.': перевод, транскрипция, произношение и примеры употребления слов.',
            'noIndex' => $request->hasAny(['parts_of_speech', 'page', 'lang', 'text']),
        ];
    }

    private static function dictionaryShow(array $meta, string $appName, mixed $word): array
    {
        $wordText = data_get($word, 'word');
        $translation = data_get($word, 'translation');

        if (! $wordText || ! $translation) {
            return $meta;
        }

        $description = $wordText.' - '.$translation;
        $transcription = data_get($word, 'transcription');

        if ($transcription) {
            $description .= ' ('.$transcription.')';
        }

        return [
            ...$meta,
            'title' => $wordText.' - '.$translation.' | '.$appName,
            'description' => $description.': перевод, транскрипция, произношение и примеры употребления.',
            'noIndex' => true,
        ];
    }

    private static function postShow(array $meta, string $appName, mixed $post, string $canonicalUrl, ?array $copy): array
    {
        $title = $copy['h1'] ?? data_get($post, 'title');
        $author = data_get($post, 'user.name');

        if (! $title) {
            return $meta;
        }

        $description = $copy['description'] ?? self::makePostDescription($post, $title, $author);
        $articleEntityId = $canonicalUrl.'#article';
        $breadcrumbsEntityId = $canonicalUrl.'#breadcrumbs';

        return [
            ...$meta,
            'title' => $title.' | '.$appName,
            'h1' => $title,
            'description' => $description,
            'jsonLd' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Article',
                    '@id' => $articleEntityId,
                    'headline' => $title,
                    'description' => $description,
                    'author' => [
                        '@type' => 'Person',
                        'name' => $author ?: $appName,
                    ],
                    'datePublished' => data_get($post, 'created_at_iso') ?: data_get($post, 'created_at'),
                    'dateModified' => data_get($post, 'updated_at_iso') ?: data_get($post, 'updated_at'),
                    'inLanguage' => 'ru',
                    'mainEntityOfPage' => $canonicalUrl,
                    'url' => $canonicalUrl,
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    '@id' => $breadcrumbsEntityId,
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Главная',
                            'item' => url('/'),
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => $title,
                            'item' => $canonicalUrl,
                        ],
                    ],
                ],
            ],
        ];
    }

    private static function makePostDescription(mixed $post, string $title, ?string $author): string
    {
        $visible = (new HtmlTruncatorService)->previewText((string) data_get($post, 'content', ''));
        $text = trim(preg_replace('/\s+/u', ' ', $visible));

        if ($text !== '') {
            return mb_strlen($text) > 180 ? mb_substr($text, 0, 177).'...' : $text;
        }

        $authorText = $author ? ' автора '.$author : '';

        return $title.' - статья'.$authorText.' на ApprendreFr о французском языке.';
    }
}
