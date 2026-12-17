<noscript>
    <article lang="ru" style="max-width:48rem;margin:auto;padding:1rem">
        <h1>{{ $seo['h1'] }}</h1>
        @if ($seo['pageType'] === 'Books/Index')
            <p>{{ $seo['description'] }}</p>
            @foreach ($books as $entry)
                <h2><a href="{{ route('books.read', [$entry['slug'], $entry['chapters'][0]['number']]) }}">{{ $entry['title'] }}</a></h2>
                <p>{{ $entry['author'] }} · <span lang="fr">{{ $entry['fr'] }}</span></p>
            @endforeach
        @else
            <a href="{{ route('books.index') }}">Книги на французском</a>
            <p>{{ $book['author'] }} · <span lang="fr">{{ $book['fr'] }}</span></p>
            <nav aria-label="Оглавление">
                <ol>
                    @foreach ($book['chapters'] as $part)
                        <li><a href="{{ route('books.read', [$book['slug'], $part['number']]) }}">{{ $part['chapter'] }}</a></li>
                    @endforeach
                </ol>
            </nav>
            @foreach ($chapter['sentences'] as $sentence)
                <p lang="fr">{{ $sentence['fr'] }}</p>
                <details>
                    <summary>Перевод и произношение</summary>
                    <p>{{ $sentence['translation'] }}</p>
                    <p>{{ $sentence['transcription'] }}</p>
                </details>
            @endforeach
        @endif
    </article>
</noscript>
