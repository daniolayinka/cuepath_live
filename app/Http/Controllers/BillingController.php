<?php

namespace App\Http\Controllers;

use App\PlanCatalog;
use App\PublicContent;
use App\SquadAutoRenewals;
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
        $user = $request->user();
        $owner = $access->owner($user);

        return Inertia::render('Billing', [
            'account' => ['name' => $user->name, 'email' => $user->email, 'workspace' => $owner?->workspace_name, 'role' => $user->isOwner() ? 'Owner' : 'Member'],
            'plan' => $access->summary($request->user()), 'checkoutReady' => $squad->configured(), 'authenticated' => true,
            'planCatalog' => app(PlanCatalog::class)->all(true),
            'payments' => $request->user()->isOwner() ? DB::table('billing_payments')->where('user_id', $request->user()->id)->latest()->limit(20)->get(['reference', 'interval', 'amount', 'currency', 'status', 'paid_at', 'access_until', 'created_at']) : [],
            'status' => $request->session()->get('status'),
            'autoRenewal' => app(SquadAutoRenewals::class)->details($request->user()),
            'testCheckout' => $squad->testCheckoutDetails($request->user()),
        ]);
    }

    public function studioLive(Request $request, WorkspaceAccess $access): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $data, $access): void {
            $owner = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($owner->isOwner() && $owner->is_active && ! $owner->complimentary_until?->isFuture(), 403);
            if (! $data['enabled']) {
                $owner->studio_live_until = null;
                $owner->studio_live_revision++;
            } else {
                $access->requireFeature($owner, 'video');
                $plan = $access->plan($owner);
                $price = $plan['studio_live'][$owner->billing_interval === 'annual' ? 'annual_amount' : 'monthly_amount'];
                $until = collect([$owner->trial_ends_at, $owner->complimentary_until, $owner->paid_until])->filter(fn ($date) => $date?->isFuture())->max();
                abort_unless($until, 403);
                abort_unless(in_array('video', $plan['features'], true), 403);
                abort_if($price > 0, 422, 'Choose Studio Live at manual renewal.');
                if (! $owner->studio_live_until || $until->gt($owner->studio_live_until)) {
                    $owner->studio_live_until = $until;
                }
            }
            $owner->save();
        });

        return redirect()->route($data['enabled'] ? 'studio' : 'billing');
    }

    public function startTrial(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner() && $user->is_active && $user->trial_eligible, 403);
        $start = now();
        $changed = $user->newQuery()->whereKey($user->id)->whereNull('account_owner_id')
            ->where('is_active', true)->where('trial_eligible', true)->whereNull('trial_started_at')
            ->where(fn ($query) => $query->whereNull('complimentary_until')->orWhere('complimentary_until', '<=', $start))
            ->update(['trial_started_at' => $start, 'trial_ends_at' => $start->copy()->addMonthsNoOverflow(2)]);
        abort_unless($changed || $user->fresh()?->trial_ends_at?->isFuture(), 409, 'This workspace has already used its trial.');

        return redirect()->route('billing')->with('status', 'Your CuePath Studio trial is active.');
    }

    public function checkout(Request $request, SquadPayments $squad): HttpResponse
    {
        abort_unless($request->user()->isOwner(), 403, 'Only the workspace owner can manage billing.');
        $data = $request->validate(['interval' => ['required', Rule::in($squad->testCheckoutAvailable($request->user()) ? ['monthly', 'annual', 'test'] : ['monthly', 'annual'])], 'plan_slug' => ['nullable', 'string', 'max:40'], 'studio_live' => ['sometimes', 'boolean'], 'studio_live_amount' => ['required_if:studio_live,true', 'nullable', 'integer', 'min:0'], 'auto_renew' => ['sometimes', 'boolean'], 'auto_renew_amount' => ['required_if:auto_renew,true', 'nullable', 'integer', 'min:1'], 'plan_version' => ['required_if:auto_renew,true', 'required_if:studio_live,true', 'nullable', 'integer', 'min:0'], 'campaign_recipient_id' => ['prohibited'], 'amount' => ['prohibited'], 'currency' => ['prohibited'], 'user_id' => ['prohibited']]);

        return Inertia::location($squad->initiate($request->user(), $data['interval'], $data['plan_slug'] ?? 'paid', (bool) ($data['studio_live'] ?? false), isset($data['studio_live_amount']) ? (int) $data['studio_live_amount'] : null, isset($data['plan_version']) ? (int) $data['plan_version'] : null, (bool) ($data['auto_renew'] ?? false), isset($data['auto_renew_amount']) ? (int) $data['auto_renew_amount'] : null));
    }

    public function cancelRenewal(Request $request, SquadAutoRenewals $renewals, SquadPayments $squad): RedirectResponse
    {
        $renewals->cancel($request->user(), $squad);

        return redirect()->route('billing')->with('status', 'Automatic renewal is cancelled.');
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
                app(SquadAutoRenewals::class)->acceptVerifiedToken(DB::table('billing_payments')->where('id', $payment->id)->first(), $request->input('Body'));
                Log::info('Squad webhook confirmed', ['reference' => $payment->reference]);
            }
        }

        return response()->json(['response_code' => 200, 'transaction_reference' => $data['TransactionRef'], 'response_description' => 'Success']);
    }
}
