<?php

namespace App\Http\Controllers;

use App\PlanCatalog;
use App\PublicContent;
use Illuminate\Http\Request;
use Inertia\Response;

class PublicSiteController extends Controller
{
    public function privacy(PublicContent $content): Response
    {
        $page = $content->present($content->page('privacy-policy'));
        $seo = $content->seo($page, '/privacy-policy');
        $seo['canonical'] = rtrim(config('customer.public_url'), '/').'/privacy-policy';
        $seo['type'] = 'website';

        return $content->render('PrivacyPolicy', ['content' => $page], $seo);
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
