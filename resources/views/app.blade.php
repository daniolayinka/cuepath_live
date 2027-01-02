<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="application-name" content="CuePath">
    @isset($seo)
        <title data-inertia="">{{ $seo['title'] }}</title>
        <meta data-inertia="description" name="description" content="{{ $seo['description'] }}">
        <meta data-inertia="robots" name="robots" content="{{ $seo['robots'] }}">
        <link data-inertia="canonical" rel="canonical" href="{{ $seo['canonical'] }}">
        <meta data-inertia="og:title" property="og:title" content="{{ $seo['social_title'] }}">
        <meta data-inertia="og:description" property="og:description" content="{{ $seo['social_description'] }}">
        <meta data-inertia="og:url" property="og:url" content="{{ $seo['canonical'] }}">
        <meta data-inertia="og:type" property="og:type" content="{{ $seo['type'] }}">
        <meta data-inertia="twitter:card" name="twitter:card" content="{{ $seo['social_image'] ? 'summary_large_image' : 'summary' }}">
        @if($seo['social_image'])
            <meta data-inertia="og:image" property="og:image" content="{{ $seo['social_image'] }}">
            <meta data-inertia="og:image:alt" property="og:image:alt" content="{{ $seo['social_image_alt'] }}">
            <meta data-inertia="twitter:image" name="twitter:image" content="{{ $seo['social_image'] }}">
        @endif
    @else
        <title>CuePath — From cue to screen.</title>
        <meta name="description" content="CuePath — From cue to screen. Live presentation and screen control for lyrics, Scripture, graphics and media.">
    @endisset
    <link rel="icon" type="image/svg+xml" href="/brand/cuepath-icon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/brand/cuepath-icon-32.png">
    <link rel="apple-touch-icon" href="/brand/cuepath-touch.png">
    {{-- Shared tokens also style the initial frame before JavaScript/CSS chunks load. --}}
    <style>{!! file_get_contents(resource_path('css/brand-tokens.css')) !!}</style>
    @if(request()->is('login', 'register', 'onboarding', 'verify-email', 'forgot-password', 'reset-password/*', '/', 'companion'))
        <script>
            (() => {
                const mobile = window.matchMedia('(max-width: 800px)');
                const rememberLayout = () => {
                    document.cookie = 'cuepath_layout=' + (mobile.matches ? 'mobile' : 'desktop') + '; Path=/; SameSite=Lax';
                };
                rememberLayout();
                mobile.addEventListener('change', rememberLayout);
            })();
        </script>
    @endif
    @vite('resources/js/app.js')
    @inertiaHead
</head>
<body style="margin:0">
    @if(!empty($publicFallback))
        <script data-page="app" type="application/json">{!! json_encode($page, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
        <noscript>
            <style>#app { display: none; }</style>
            <main class="public-fallback" style="max-width:960px;margin:40px auto;padding:24px;font-family:Arial,sans-serif;line-height:1.7">
                @php($destinations = json_decode(file_get_contents(resource_path('content/public-destinations.json')), true, flags: JSON_THROW_ON_ERROR))
                <nav aria-label="Public navigation">
                    <a href="/">CuePath</a>
                    @foreach(['Product', 'Use cases', 'Pricing', 'Resources'] as $group)
                        @if($group === 'Pricing')
                            <a href="/pricing">Pricing</a>
                        @else
                            <details><summary>{{ $group }}</summary>
                                @if($group === 'Product')<a href="/features">All features</a>@endif
                                <ul>
                                    @foreach($destinations as $slug => $item)
                                        @if($item['group'] === $group || ($group === 'Product' && str_starts_with($slug, 'features/')))
                                            <li><a href="{{ isset($item['anchor']) ? '/features#'.$item['anchor'] : '/'.$slug }}">{{ $item['title'] }}</a></li>
                                        @endif
                                    @endforeach
                                    @if($group === 'Resources')<li><a href="/blog">Blog</a></li>@endif
                                </ul>
                            </details>
                        @endif
                    @endforeach
                    <a href="/start/login">Sign in</a> · <a href="/start/register">Start free</a>
                </nav>
                @if(request()->is('docs'))
                    <ul>
                        @foreach($destinations as $slug => $item)
                            @if($item['group'] === 'Help guides')<li><a href="{{ isset($item['anchor']) ? '/features#'.$item['anchor'] : '/'.$slug }}">{{ $item['title'] }}</a></li>@endif
                        @endforeach
                    </ul>
                @endif
                <h1>{{ $publicFallback['hero_title'] ?? $publicFallback['title'] }}</h1>
                <p>{{ $publicFallback['hero_description'] ?? $publicFallback['excerpt'] ?? '' }}</p>
                @if(!empty($publicFallback['author']))<p>By {{ $publicFallback['author'] }}</p>@endif
                @if(!empty($publicFallback['cover_url']))<img src="{{ $publicFallback['cover_url'] }}" alt="{{ $publicFallback['cover_image_alt'] ?? '' }}" style="max-width:100%">@endif
                @if(!empty($publicFallback['body_html']))<article>{!! $publicFallback['body_html'] !!}</article>@endif
                @foreach($publicFallback['sections'] ?? [] as $section)
                    <section><h2>{{ $section['title'] }}</h2><p>{{ $section['text'] }}</p></section>
                @endforeach
                @if(request()->is('features'))
                    @foreach($destinations as $entry)
                        @if(isset($entry['anchor']))
                            <section id="{{ $entry['anchor'] }}">
                                <h2>{{ $entry['headline'] ?? $entry['title'] }}</h2><p>{{ $entry['intro'] }}</p>
                                <ol>@foreach($entry['sections'] as $step)
                                    <li><strong>{{ $step['title'] }}</strong><p>{{ $step['text'] }}</p>
                                    @foreach($step['figures'] ?? [] as $figure)
                                        <figure><img style="max-width:100%" src="/marketing/studio-captures/walkthrough/{{ $figure['image'] }}.webp" alt="{{ $figure['alt'] }}"><figcaption>{{ $figure['caption'] }}</figcaption></figure>
                                    @endforeach</li>
                                @endforeach</ol>
                            </section>
                        @endif
                    @endforeach
                @endif
                @foreach($publicListing ?? [] as $article)
                    <article><h2><a href="{{ $article['url'] }}">{{ $article['title'] }}</a></h2><p>{{ $article['excerpt'] }}</p></article>
                @endforeach
                @foreach($publicFaqs ?? [] as $faq)
                    <details><summary>{{ $faq['title'] }}</summary><p>{{ $faq['answer'] }}</p></details>
                @endforeach
                <footer><a href="/privacy-policy">Privacy policy</a> <a href="/terms-of-service">Terms of service</a></footer>
            </main>
        </noscript>
        @php($darkBoot = ($page['component'] ?? '') === 'PublicSite' && ($page['props']['page'] ?? '') === 'home')
        <div id="app">
            <div role="status" aria-live="polite" style="min-height:100vh;display:grid;place-content:center;justify-items:center;gap:16px;margin:0;background:{{ $darkBoot ? 'var(--cuepath-navy)' : 'var(--cuepath-surface)' }};color:{{ $darkBoot ? 'var(--cuepath-on-brand)' : 'var(--cuepath-ink)' }};font:14px/1.5 Arial,sans-serif">
                <img src="/brand/{{ $darkBoot ? 'cuepath-white.svg' : 'cuepath-color.svg' }}" width="48" height="42" alt="">
                <span>Loading CuePath…</span>
            </div>
        </div>
    @else
        @inertia
    @endif
</body>
</html>
