<?php

namespace App\Http\Controllers;

use App\CustomerJourney;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class JourneyHandoffController extends Controller
{
    public function start(Request $request, string $destination, CustomerJourney $journey): RedirectResponse
    {
        $visitor = $journey->visitor($request);
        $parameters = ['destination' => $destination, 'visitor' => $visitor, ...$request->session()->get('journey_acquisition', [])];
        $path = URL::temporarySignedRoute('journey.accept', now()->addMinutes(15), $parameters, absolute: false);

        return redirect()->away(rtrim(config('customer.app_url'), '/').$path)->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function accept(Request $request, string $destination): RedirectResponse
    {
        $visitor = $request->query('visitor');
        abort_unless(is_string($visitor) && Str::isUuid($visitor), 422);
        if (! $request->user()) {
            $request->session()->put('journey_visitor_id', $request->query('visitor'));
            $acquisition = [];
            foreach (['source', 'medium', 'campaign'] as $field) {
                $value = $request->query($field);
                if (is_string($value) && preg_match('/^[\pL\pN _.\-]{1,100}$/u', $value)) {
                    $acquisition[$field] = $value;
                }
            }
            $request->session()->put('journey_acquisition', $acquisition);
        }

        return redirect('/'.$destination)->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
