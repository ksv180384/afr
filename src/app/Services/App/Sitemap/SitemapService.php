<?php

namespace App\Services\App\Sitemap;

use App\Models\Post\Post;
use App\Models\Word\Word;
use App\Services\Books\BookLibrary;
use DateTimeInterface;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

class SitemapService
{
    public function renderXml(): string
    {
        return $this->build()->render();
    }

    public function generate(?string $path = null): void
    {
        $path ??= public_path('sitemap.xml');
        $this->build()->writeToFile($path);
    }

    private function build(): Sitemap
    {
        $sitemap = Sitemap::create();

        $this->addStaticPages($sitemap);
        $sitemap->add(Url::create(route('books.index')));
        foreach (app(BookLibrary::class)->catalog() as $book) {
            foreach ($book['chapters'] as $chapter) {
                $sitemap->add(Url::create(route('books.read', [$book['slug'], $chapter['number']])));
            }
        }
        $this->addPosts($sitemap);
        foreach (app(\App\Services\Learning\PublicPracticeCatalog::class)->sitemapEntries() as $entry) {
            $sitemap->add($this->makeUrlTag(\App\Services\Learning\PracticeUrls::absolute($entry['path']),
                $entry['modified'] ? new \DateTimeImmutable($entry['modified']) : null, Url::CHANGE_FREQUENCY_WEEKLY, 0.7));
        }
        //        $this->addDictionaryWords($sitemap);

        return $sitemap;
    }

    private function addStaticPages(Sitemap $sitemap): void
    {
        $sitemap->add(
            Url::create(config('app.url'))
                ->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
                ->setPriority(1.0)
        );

        $staticPages = [
            ['route' => 'grammar', 'freq' => Url::CHANGE_FREQUENCY_WEEKLY, 'priority' => 0.8],
            ['route' => 'dictionary', 'freq' => Url::CHANGE_FREQUENCY_WEEKLY, 'priority' => 0.7],
        ];

        foreach ($staticPages as $page) {
            $sitemap->add(
                Url::create(route($page['route']))
                    ->setChangeFrequency($page['freq'])
                    ->setPriority($page['priority'])
            );
        }
    }

    private function addPosts(Sitemap $sitemap): void
    {
        Post::query()
            ->select(['id', 'updated_at'])
            ->whereHas('status', function ($q) {
                $q->where('alias', 'published');
            })
            ->orderBy('id')
            ->chunk(500, function ($posts) use ($sitemap) {
                foreach ($posts as $post) {
                    $sitemap->add(
                        $this->makeUrlTag(
                            route('post.show', ['id' => $post->id]),
                            $post->updated_at,
                            Url::CHANGE_FREQUENCY_WEEKLY,
                            0.8
                        )
                    );
                }
            });
    }

    private function addDictionaryWords(Sitemap $sitemap): void
    {
        Word::query()
            ->select(['id'])
            ->orderBy('id')
            ->chunk(500, function ($words) use ($sitemap) {
                foreach ($words as $word) {
                    $sitemap->add(
                        $this->makeUrlTag(
                            route('dictionary.show', ['id' => $word->id]),
                            null,
                            Url::CHANGE_FREQUENCY_MONTHLY,
                            0.5
                        )
                    );
                }
            });
    }

    private function makeUrlTag(string $location, mixed $lastModified, string $changeFrequency, float $priority): Url
    {
        $tag = Url::create($location)
            ->setChangeFrequency($changeFrequency)
            ->setPriority($priority);

        if ($lastModified instanceof DateTimeInterface) {
            $tag->setLastModificationDate($lastModified);
        }

        return $tag;
    }
}
