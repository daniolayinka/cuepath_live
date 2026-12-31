<?php

namespace App\Http\Controllers;

use App\AuthPresentation;
use App\PublicContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PublicBlogController extends Controller
{
    public function index(Request $request, PublicContent $content): Response
    {
        $page = $content->page('blog');
        $articles = $content->published('post')->orderByDesc('published_at')->orderByDesc('id')->paginate(9)->withQueryString();
        $articles->through(function ($entry) use ($content): array {
            $data = $content->present($content->decode($entry->published));

            return ['title' => $data['title'], 'excerpt' => $data['excerpt'], 'author' => $data['author'],
                'cover_url' => $data['cover_url'], 'cover_image_alt' => $data['cover_image_alt'] ?? '',
                'published_at' => $entry->published_at, 'url' => rtrim(config('customer.public_url'), '/').route('public.blog.show', ['slug' => $entry->published_slug], false)];
        });
        $seo = $content->seo($page, '/blog');
        if ($articles->currentPage() > 1) {
            $seo['canonical'] .= '?page='.$articles->currentPage();
        }

        return $content->render('Blog', ['articles' => $articles, 'content' => $page, 'faqs' => $content->faqs('blog'),
            'appUrl' => config('customer.separate_hosts') ? config('customer.app_url') : '', 'preview' => false], $seo);
    }

    public function show(Request $request, string $slug, PublicContent $content): Response|RedirectResponse
    {
        $entry = $content->published('post')->where('published_slug', $slug)->first();
        if (! $entry) {
            $redirect = DB::table('content_redirects')->where('slug', $slug)->first();
            $target = $redirect ? $content->published('post')->where('id', $redirect->entry_id)->first() : null;
            abort_unless($target, 404);

            return redirect()->away(rtrim(config('customer.public_url'), '/').route('public.blog.show', ['slug' => $target->published_slug], false), 301);
        }
        $article = [...$content->present($content->decode($entry->published)), 'published_at' => $entry->published_at];

        return $content->render('Blog', ['article' => $article, 'preview' => false, 'faqs' => [],
            'appUrl' => config('customer.separate_hosts') ? config('customer.app_url') : ''], $content->seo($article, '/blog/'.$slug));
    }

    public function sitemap(PublicContent $content): HttpResponse
    {
        $destinations = json_decode(file_get_contents(resource_path('content/public-destinations.json')), true, flags: JSON_THROW_ON_ERROR);
        $urls = array_map(fn (string $path): string => rtrim(config('customer.public_url'), '/').'/'.$path, array_filter(array_keys($destinations), fn (string $path): bool => ! isset($destinations[$path]['anchor'])));
        foreach (['page', 'post'] as $kind) {
            foreach ($content->published($kind)->get() as $entry) {
                $data = $content->decode($entry->published);
                if (($kind === 'page' && $entry->slug === AuthPresentation::SLUG) || ! ($data['indexable'] ?? true)) {
                    continue;
                }
                if ($kind === 'page' && in_array($entry->published_slug, ['privacy-policy', 'terms-of-service'], true)) {
                    $urls[] = rtrim(config('customer.public_url'), '/').'/'.$entry->published_slug;

                    continue;
                }
                $path = $kind === 'post' ? '/blog/'.$entry->published_slug : ($entry->slug === 'home' ? '/' : '/'.$entry->slug);
                $urls[] = $content->seo($data, $path)['canonical'];
            }
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach (array_unique($urls) as $url) {
            $xml .= '<url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'no-cache, max-age=0, must-revalidate']);
    }

    public function robots(Request $request): HttpResponse
    {
        $appHost = parse_url(config('customer.app_url'), PHP_URL_HOST);
        $appOnly = config('customer.separate_hosts') && $request->getHost() === $appHost;
        $body = $appOnly ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /output/\nDisallow: /projector/\nDisallow: /companion\nSitemap: ".rtrim(config('customer.public_url'), '/')."/sitemap.xml\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
