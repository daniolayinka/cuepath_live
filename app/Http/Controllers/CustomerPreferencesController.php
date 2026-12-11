<?php

namespace App\Http\Controllers;

use App\CampaignService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CustomerPreferencesController extends Controller
{
    public function account(Request $request): Response
    {
        return Inertia::render('EmailPreferences', ['optedIn' => $request->user()->marketing_opt_in,
            'updateUrl' => rtrim(config('customer.app_url'), '/').URL::signedRoute('preferences.show', ['user' => $request->user()->id], absolute: false),
            'status' => $request->session()->get('status')]);
    }

    public function show(Request $request, int $user): Response
    {
        $account = User::findOrFail($user);

        return Inertia::render('EmailPreferences', ['optedIn' => $account->marketing_opt_in,
            'updateUrl' => $request->fullUrl(), 'status' => $request->session()->get('status')]);
    }

    public function update(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate(['marketing_opt_in' => ['required', 'boolean']]);
        $account = User::findOrFail($user);
        if (! $data['marketing_opt_in']) {
            app(CampaignService::class)->unsubscribe($account, $request->query('recipient') ? (int) $request->query('recipient') : null);
        } else {
            $account->marketing_opt_in = true;
            $account->marketing_opt_in_at = now();
            $account->save();
            DB::table('email_suppressions')->where('email', Str::lower($account->email))->where('reason', 'unsubscribe')->delete();
        }

        return back()->with('status', 'Your email preferences have been saved.');
    }
}
