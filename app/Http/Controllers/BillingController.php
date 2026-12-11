<?php

namespace App\Http\Controllers;

use App\PlanCatalog;
use App\PublicContent;
use App\SquadPayments;
use App\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class BillingController extends Controller
{
    public function pricing(Request $request, PublicContent $content): Response|RedirectResponse
    {
        if ($request->user() && ! config('customer.separate_hosts')) {
            return redirect()->route('billing');
        }

        $page = $content->page('pricing');

        return $content->render('Billing', [
            'faqs' => $content->faqs('pricing'),
            'plan' => ['plan' => 'free', 'is_owner' => false, 'prices' => app(PlanCatalog::class)->prices()],
            'planCatalog' => app(PlanCatalog::class)->all(true),
            'payments' => [], 'checkoutReady' => false, 'authenticated' => false,
            'appUrl' => config('customer.separate_hosts') ? rtrim(config('customer.app_url'), '/') : '',
        ], $content->seo($page, '/pricing'));
    }

    public function show(Request $request, WorkspaceAccess $access, SquadPayments $squad): Response
    {
        return Inertia::render('Billing', [
            'plan' => $access->summary($request->user()), 'checkoutReady' => $squad->configured(), 'authenticated' => true,
            'planCatalog' => app(PlanCatalog::class)->all(true),
            'payments' => $request->user()->isOwner() ? DB::table('billing_payments')->where('user_id', $request->user()->id)->latest()->limit(20)->get(['reference', 'interval', 'amount', 'currency', 'status', 'paid_at', 'access_until', 'created_at']) : [],
            'status' => $request->session()->get('status'),
            'testCheckout' => $squad->testCheckoutDetails($request->user()),
        ]);
    }

    public function checkout(Request $request, SquadPayments $squad): HttpResponse
    {
        abort_unless($request->user()->isOwner(), 403, 'Only the workspace owner can manage billing.');
        $data = $request->validate(['interval' => ['required', Rule::in($squad->testCheckoutAvailable($request->user()) ? ['monthly', 'annual', 'test'] : ['monthly', 'annual'])], 'plan_slug' => ['nullable', 'string', 'max:40'], 'campaign_recipient_id' => ['prohibited'], 'amount' => ['prohibited'], 'currency' => ['prohibited'], 'user_id' => ['prohibited']]);

        return Inertia::location($squad->initiate($request->user(), $data['interval'], $data['plan_slug'] ?? 'paid'));
    }

    public function returned(Request $request, string $reference, SquadPayments $squad): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        abort_unless(DB::table('billing_payments')->where('reference', $reference)->where('user_id', $request->user()->id)->exists(), 404);
        $paid = $squad->confirm($reference);
        Log::info('Squad checkout callback processed', ['reference' => $reference, 'confirmed' => $paid]);

        return redirect()->route('billing')->with('status', $paid ? 'Payment verified. Your Paid plan is active.' : 'Payment has not been confirmed yet. You can check it again below.');
    }

    public function webhook(Request $request, SquadPayments $squad): JsonResponse
    {
        abort_unless($squad->configured(), 503);
        abort_if(strlen($request->getContent()) > 65536, 413);
        $signature = $request->header('x-squad-encrypted-body', '');
        abort_unless(is_string($signature) && preg_match('/^[a-fA-F0-9]{128}$/', $signature) && hash_equals(hash_hmac('sha512', $request->getContent(), config('billing.squad.secret_key')), strtolower($signature)), 401);
        $data = $request->validate(['Event' => ['required', 'string'], 'TransactionRef' => ['required', 'string', 'max:80']]);
        if ($data['Event'] === 'charge_successful') {
            $payment = DB::table('billing_payments')->where('reference', $data['TransactionRef'])->first();
            if ($payment) {
                abort_unless($request->input('Body.transaction_ref') === $payment->reference, 422);
                $confirmed = $squad->confirm($payment->reference);
                abort_unless($confirmed, 503, 'Awaiting payment verification.');
                Log::info('Squad webhook confirmed', ['reference' => $payment->reference]);
            }
        }

        return response()->json(['response_code' => 200, 'transaction_reference' => $data['TransactionRef'], 'response_description' => 'Success']);
    }
}
