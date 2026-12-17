@php($theme = app(\App\Support\SiteThemes::class)->active(request()))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($theme['style'] !== 'default') data-afr-theme="{{ $theme['style'] }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @include('partials.cookie-preferences')

    @php($seo = \App\Support\InertiaSeoMeta::make($page))

    <title inertia>{{ $seo['title'] }}</title>
    <meta inertia="description" name="description" content="{{ $seo['description'] }}" />
    @if ($seo['noIndex'])
        <meta inertia="robots" name="robots" content="noindex, follow" />
    @endif
    <link inertia="canonical" rel="canonical" href="{{ $seo['canonicalUrl'] }}" />

    <link rel="icon" href="/favicon.ico" sizes="any" />
    <link rel="icon" href="/favicon.svg" type="image/svg+xml" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" />

    <meta property="og:type" content="website" />
    <meta property="og:site_name" content="{{ config('app.name', 'ApprendreFr') }}" />
    <meta property="og:locale" content="ru_RU" />
    <meta inertia="og:url" property="og:url" content="{{ $seo['canonicalUrl'] }}" />
    <meta inertia="og:title" property="og:title" content="{{ $seo['title'] }}" />
    <meta inertia="og:description" property="og:description" content="{{ $seo['description'] }}" />
    <meta inertia="og:image" property="og:image" content="{{ $seo['imageUrl'] }}" />
    <meta property="og:image:width" content="1200" />
    <meta property="og:image:height" content="630" />

    <meta inertia="twitter:image" name="twitter:image" content="{{ $seo['imageUrl'] }}" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta inertia="twitter:title" name="twitter:title" content="{{ $seo['title'] }}" />
    <meta inertia="twitter:description" name="twitter:description" content="{{ $seo['description'] }}" />
    @if ($seo['jsonLd'])
        <script inertia="jsonld" type="application/ld+json">{!! json_encode($seo['jsonLd'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @endif

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="dns-prefetch" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />

    <!-- Scripts -->
    @routes
    @vite(['resources/js/app.js', "resources/js/App/Pages/{$page['component']}.vue"])
    @if ($theme['style'] !== 'default')
        @php($stylesheet = 'resources/css/themes/'.$theme['style'].'.css')
        @if (Vite::isRunningHot())
            @vite($stylesheet)
        @else
            <style>{!! Vite::content($stylesheet) !!}</style>
        @endif
        @if ($theme['style'] === 'palette')
            <style>
                :root {
                    --theme-header: {{ $theme['header'] }};
                    --theme-header-text: {{ $theme['headerText'] }};
                    --theme-button: {{ $theme['button'] }};
                    --theme-button-text: {{ $theme['buttonText'] }};
                    --theme-background: {{ $theme['background'] }};
                }
            </style>
        @endif
    @endif
    @unless (isset($page['props']['pageSeo']))
        @inertiaHead
    @endunless
</head>
<body class="font-sans antialiased">
@inertia

@isset($anonymousPostViewUrl)
    <script>
        // Runs once per document, never on an Inertia navigation or a component remount.
        if (performance.getEntriesByType('navigation')[0]?.type === 'navigate') {
            fetch(@js($anonymousPostViewUrl), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json' },
                keepalive: true,
                referrerPolicy: 'no-referrer',
            }).catch(() => {});
        }
    </script>
@endisset

@if (empty($__inertiaSsrResponse) || ! isset($page['props']['pageSeo']))
@if (in_array($seo['pageType'], ['Books/Index', 'Books/Read'], true))
    @include('seo.books-noscript', ['books' => $page['props']['books'] ?? [], 'book' => $page['props']['book'] ?? null, 'chapter' => $page['props']['chapter'] ?? null])
@elseif ($seo['pageType'] === 'Info/LegalDocument')
    <noscript>
        <article lang="ru" style="max-width:48rem;margin:auto;padding:1rem">
            <h1>{{ $page['props']['title'] }}</h1>
            <p>Редакция от {{ $page['props']['revision'] }}</p>
            {!! $page['props']['content'] !!}
        </article>
    </noscript>
@elseif ($seo['pageType'] === 'Post/PostShow')
    @include('seo.post-show-noscript', ['post' => data_get($page, 'props.post')])
@elseif ($seo['pageType'] === 'Grammar/GrammarShow')
    @include('seo.grammar-show-noscript', ['grammarContent' => data_get($page, 'props.grammarContent')])
@else
<noscript>
    <div style="max-width:800px;margin:0 auto;padding:40px 20px;font-family:sans-serif">
        <h1>{{ $seo['h1'] ?? 'ApprendreFr — Французский язык онлайн' }}</h1>
        <p>{{ $seo['description'] }}</p>
        <nav>
            <ul>
                <li><a href="/">Главная</a></li>
                <li><a href="/grammar">Грамматика французского языка</a></li>
                <li><a href="/dictionary">Французско-русский словарь</a></li>
            </ul>
        </nav>
    </div>
</noscript>

@endif
@endif
</body>
</html>
