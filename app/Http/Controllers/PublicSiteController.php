<?php

namespace App\Http\Controllers;

use App\PlanCatalog;
use App\PublicContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class PublicSiteController extends Controller
{
    public function legal(PublicContent $content, string $slug): Response
    {
        $page = $content->present($content->page($slug));
        $seo = $content->seo($page, '/'.$slug);
        $seo['canonical'] = rtrim(config('customer.public_url'), '/').'/'.$slug;
        $seo['type'] = 'website';

        return $content->render('LegalPage', ['content' => $page], $seo);
    }

    public function destination(string $destination, PublicContent $content): Response|RedirectResponse
    {
        $pages = json_decode(file_get_contents(resource_path('content/public-destinations.json')), true, flags: JSON_THROW_ON_ERROR);
        abort_unless(isset($pages[$destination]), 404);
        if (isset($pages[$destination]['anchor'])) {
            return redirect('/features#'.$pages[$destination]['anchor'], 301);
        }

        $page = $pages[$destination];
        $data = ['title' => $page['title'], 'meta_title' => $page['title'].' · CuePath', 'meta_description' => $page['intro'], 'hero_description' => $page['intro'], 'sections' => $page['sections']];

        $resourceImage = null;
        if (isset($page['landing_slot'])) {
            $home = $content->decode($content->published('page')->where('published_slug', 'home')->value('published'));
            $image = $home['landing_images'][$page['landing_slot']] ?? [];
            if (! empty($image['asset_id'])) {
                $resourceImage = ['url' => $content->assetUrl($image['asset_id']), 'alt' => $image['alt'] ?? ''];
            }
        }

        return $content->render('PublicDestination', [
            'path' => $destination,
            'resourceImage' => $resourceImage,
            'content' => $data,
            'faqs' => $destination === 'faq' ? $content->faqs() : [],
        ], $content->seo($data, '/'.$destination));
    }

    public function show(Request $request, PublicContent $content): Response
    {
        $page = $request->is('features') ? 'features' : 'home';
        $data = $content->present($content->page($page));

        return $content->render('PublicSite', [
            'page' => $page, 'content' => $data, 'faqs' => $content->faqs($page),
            'appUrl' => config('customer.separate_hosts') ? rtrim(config('customer.app_url'), '/') : '',
            'prices' => app(PlanCatalog::class)->prices(),
            'defaultPaidPlan' => app(PlanCatalog::class)->find(),
        ], $content->seo($data, $page === 'home' ? '/' : '/features'));
    }
}
