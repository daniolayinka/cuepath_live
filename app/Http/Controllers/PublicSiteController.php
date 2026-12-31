<?php

namespace App\Http\Controllers;

use App\PlanCatalog;
use App\PublicContent;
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
