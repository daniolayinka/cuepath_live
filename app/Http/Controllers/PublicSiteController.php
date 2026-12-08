<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicSiteController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('PublicSite', [
            'page' => $request->is('features') ? 'features' : 'home',
            'appUrl' => config('customer.separate_hosts') ? rtrim(config('customer.app_url'), '/') : '',
            'prices' => config('billing.prices'),
        ]);
    }
}
