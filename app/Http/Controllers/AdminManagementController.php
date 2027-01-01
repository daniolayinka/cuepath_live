<?php

namespace App\Http\Controllers;

use App\AccountManagement;
use App\AdminAudit;
use App\CustomerFunnel;
use App\CustomerJourney;
use App\EmailOperations;
use App\Jobs\SendSubscriptionFollowup;
use App\Models\User;
use App\PlanCatalog;
use App\PublicContent;
use App\SquadPayments;
use App\StaffAccess;
use App\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminManagementController extends Controller
{
    public function verifyPayment(Request $request, string $reference, SquadPayments $squad): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $payment = DB::table('billing_payments')->where('reference', $reference)->first();
        abort_unless($payment, 404);
        $confirmed = $squad->confirm($reference);
        AdminAudit::record($request->user()->id, 'payment.provider_check', $payment->user_id, $confirmed ? 'confirmed' : 'pending', ['reason' => $data['reason'], 'reference' => $reference]);

        return back()->with('status', $confirmed ? 'Payment confirmed by the existing provider verification flow.' : 'The provider has not confirmed this payment. Its status was not changed to paid.');
    }

    public function plans(Request $request, PlanCatalog $catalog): Response
    {
        return $this->page($request, 'plans', ['plans' => $catalog->all(), 'featureOptions' => PlanCatalog::FEATURES,
            'selectedPlan' => $request->query('plan') ? $catalog->find((string) $request->query('plan')) : null,
            'storePlanUrl' => route('admin.plans.store'), 'hardStorageLimit' => config('media.hard_library_limit_bytes')]);
    }

    public function savePlan(Request $request, PlanCatalog $catalog, ?string $plan = null): RedirectResponse
    {
        $data = $request->validate(['slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(['free', 'test'])],
            'name' => ['required', 'string', 'max:80'], 'monthly_naira' => ['required', 'numeric', 'decimal:0,2', 'between:1,10000000'],
            'live_monthly_naira' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,10000000'],
            'live_annual_naira' => ['required_with:live_monthly_naira', 'numeric', 'decimal:0,2', 'between:0,100000000'],
            'live_effective_at' => ['nullable', 'date'],
            'annual_naira' => ['required', 'numeric', 'decimal:0,2', 'between:1,100000000'], 'storage_gb' => ['required', 'numeric', 'between:0.001,1000'],
            'additional_members' => ['required', 'integer', 'between:0,100'], 'features' => ['required', 'array', 'min:1'], 'features.*' => ['required', 'distinct', Rule::in(PlanCatalog::FEATURES)],
            'active' => ['required', 'boolean'], 'public' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        abort_if($plan && $plan !== $data['slug'], 422, 'Plan identifiers cannot change.');
        abort_if((int) round($data['storage_gb'] * 1000000000) > config('media.hard_library_limit_bytes'), 422, 'The configured server storage cap is lower than this plan.');
        DB::transaction(function () use ($request, $plan, $data, $catalog): void {
            $record = DB::table('billing_plans')->where('slug', $data['slug'])->lockForUpdate()->first();
            abort_if(! $plan && ($record || $data['slug'] === 'paid'), 422, 'This plan identifier is already reserved.');
            abort_if($plan && (int) ($record->version ?? 0) !== $data['version'], 409, 'This plan changed. Reload before saving.');
            $before = $record ? $catalog->find($data['slug']) : null;
            $values = ['name' => $data['name'], 'monthly_amount' => $catalog->kobo($data['monthly_naira']), 'annual_amount' => $catalog->kobo($data['annual_naira']),
                'storage_bytes' => (int) round($data['storage_gb'] * 1000000000), 'additional_members' => $data['additional_members'],
                'features' => json_encode(array_values(array_unique(['song', ...$data['features']])), JSON_THROW_ON_ERROR), 'active' => $data['active'], 'public' => $data['public'],
                'version' => ($record->version ?? 0) + 1, 'updated_at' => now()];
            if (isset($data['live_monthly_naira'], $data['live_annual_naira'])) {
                $previous = $catalog->livePrices($record->live_terms ?? null);
                $values['live_terms'] = json_encode([
                    'previous_monthly' => $previous['monthly_amount'], 'previous_annual' => $previous['annual_amount'],
                    'monthly' => $catalog->kobo($data['live_monthly_naira']), 'annual' => $catalog->kobo($data['live_annual_naira']),
                    'effective_at' => filled($data['live_effective_at'] ?? null) ? Carbon::parse($data['live_effective_at'])->utc()->toIso8601String() : now()->toIso8601String(),
                ], JSON_THROW_ON_ERROR);
            }
            if (! $record) {
                $values['created_at'] = now();
            }
            DB::table('billing_plans')->updateOrInsert(['slug' => $data['slug']], $values);
            AdminAudit::record($request->user()->id, 'plan.saved', details: ['reason' => $data['reason'], 'before' => $before, 'after' => $catalog->find($data['slug'])]);
        });

        return redirect()->route('admin.plans', ['plan' => $data['slug']])->with('status', 'Plan saved. New checkouts use these prices; existing payment amounts are unchanged.');
    }

    public function account(Request $request, int $user, WorkspaceAccess $access): Response
    {
        $target = User::findOrFail($user);
        $canManage = StaffAccess::allows($request->user(), 'admin.manage_accounts');
        $details = $target->only(['id', 'name', 'email', 'account_owner_id', 'is_active', 'email_verified_at', 'onboarding_required', 'staff_role', 'paid_until',
            'billing_plan_slug', 'complimentary_until', 'complimentary_plan_slug', 'management_version', 'marketing_opt_in', 'customer_tags', 'created_at']);
        $protected = StaffAccess::isSuperPrincipal($target) && ! StaffAccess::isSuper($request->user());
        $details['display_role'] = StaffAccess::isSuper($target) ? 'Super Admin' : str_replace('_', ' ', $target->staff_role ?? 'Customer');
        $details['name'] = StaffAccess::redactEmails($target->name);
        $details['email'] = StaffAccess::maskedEmail($target->email);
        $details['management_version'] = (int) $target->management_version;

        return $this->page($request, 'account', ['target' => $details, 'access' => $access->summary($target), 'protectedTarget' => $protected, 'canGrant' => StaffAccess::isSuper($request->user()), 'canManageAccounts' => $canManage && ! $protected,
            'plans' => app(PlanCatalog::class)->all(), 'roleOptions' => array_values(array_diff([...StaffAccess::ROLES, 'customer'], StaffAccess::isSuper($request->user()) ? [] : ['administrator'])),
            'members' => User::where('account_owner_id', $target->workspaceId())->get(['id', 'name', 'is_active'])->map(fn (User $member): array => [...$member->only(['id', 'is_active']), 'name' => StaffAccess::redactEmails($member->name)]),
            'revealUrl' => ! $target->staff_role || StaffAccess::isSuper($request->user()) ? route('admin.accounts.reveal', ['user' => $user]) : null, 'actionUrl' => route('admin.accounts.action', ['user' => $user]), 'recoveryUrl' => route('admin.accounts.recovery', ['user' => $user])]);
    }

    public function accountAction(Request $request, int $user, AccountManagement $management): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['role', 'suspend', 'reactivate', 'revoke_sessions', 'grant_access', 'revoke_access', 'tags'])],
            'version' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'min:5', 'max:500'],
            'role' => ['required_if:action,role', 'nullable', Rule::in([...StaffAccess::ROLES, 'customer'])],
            'plan_slug' => ['required_if:action,grant_access', 'nullable', 'string', 'max:40'],
            'expires_at' => ['required_if:action,grant_access', 'nullable', 'date_format:Y-m-d\TH:i'],
            'tags' => ['sometimes', 'array', 'max:30'], 'tags.*' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/']]);
        $management->change($request->user(), $user, $data);

        return back()->with('status', 'Account action completed and audited.');
    }

    public function reveal(Request $request, int $user): JsonResponse
    {
        $data = $request->validate(['case_reference' => ['required', 'string', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_-]{2,63}$/']]);
        $target = User::findOrFail($user);
        abort_if($target->staff_role && ! StaffAccess::isSuper($request->user()), 403);
        AdminAudit::record($request->user()->id, 'account.email.reveal', $user, details: $data);

        return response()->json(['email' => $target->email])->header('Cache-Control', 'private, no-store');
    }

    public function recovery(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $target = User::findOrFail($user);
        abort_if(StaffAccess::isSuperPrincipal($target) && ! StaffAccess::isSuper($request->user()), 403);
        abort_if($request->user()->staff_role === 'support' && $target->staff_role, 403);
        abort_unless($target->is_active, 422, 'Reactivate the account before sending a recovery email.');
        $result = Password::sendResetLink(['email' => $target->email, 'is_active' => true]);
        AdminAudit::record($request->user()->id, 'account.recovery', $user, $result === Password::ResetLinkSent ? 'accepted' : 'not_sent', ['reason' => $data['reason']]);

        return back()->with('status', $result === Password::ResetLinkSent ? 'Recovery email accepted by the mail transport. Delivery is not yet confirmed.' : 'The recovery email was not sent. Check throttling and mail configuration.');
    }

    public function marketing(Request $request, CustomerJourney $journey): Response|RedirectResponse
    {
        if (is_string($request->query('search')) && str_contains($request->query('search'), '@')) {
            return redirect()->route('admin.marketing');
        }
        $data = $request->validate(['days' => ['nullable', 'integer', Rule::in([7, 30, 90])], 'stage' => ['nullable', Rule::in(['unverified', 'onboarding', 'free_workspace', 'checkout_pending', 'checkout_failed', 'expired', 'active_access'])],
            'search' => ['nullable', 'string', 'max:100']]);
        $query = $journey->customers();
        $counts = DB::query()->fromSub(clone $query, 'lifecycle')->selectRaw('journey_stage, COUNT(*) AS total')->groupBy('journey_stage')->pluck('total', 'journey_stage')->all();
        if (! empty($data['stage'])) {
            $matching = DB::query()->fromSub($journey->customers(), 'lifecycle')->where('journey_stage', $data['stage'])->select('id');
            $query->whereIn('users.id', $matching);
        }
        $query->when(! empty($data['search']), fn ($builder) => $builder->where('name', 'like', '%'.$data['search'].'%'));
        $customers = $query->latest('id')->paginate(20)->withQueryString()->through(fn (User $user): array => [
            ...$user->only(['id', 'name', 'email', 'marketing_opt_in', 'created_at']), 'name' => StaffAccess::redactEmails($user->name), 'email' => StaffAccess::maskedEmail($user->email), 'stage' => $journey->stage($user),
            'eligible' => $journey->followupEligible($user), 'account_url' => StaffAccess::allows($request->user(), 'admin.accounts') ? route('admin.accounts.show', ['user' => $user->id]) : null]);
        $messages = DB::table('subscription_followups')->join('users', 'users.id', '=', 'subscription_followups.user_id')
            ->select(['subscription_followups.*', 'users.email', 'users.name as recipient_name'])->orderByDesc('subscription_followups.id')->paginate(15, pageName: 'messages_page')->withQueryString();
        $messages->through(fn ($row): array => [...(array) $row, 'email' => StaffAccess::maskedEmail($row->email), 'recipient_name' => StaffAccess::redactEmails($row->recipient_name), 'subject' => StaffAccess::redactEmails($row->subject), 'body' => StaffAccess::redactEmails($row->body), 'reason' => StaffAccess::redactEmails($row->reason)]);
        $events = DB::table('customer_journey_events')->where('occurred_at', '>=', now()->subDays(30))->selectRaw('event, COUNT(*) as total')->groupBy('event')->get();

        return $this->page($request, 'marketing', ['customers' => $customers, 'stageCounts' => $counts, 'events' => $events, 'filters' => $data,
            'canSend' => StaffAccess::allows($request->user(), 'admin.send_campaigns'), 'messages' => $messages, 'trackingSince' => DB::table('customer_journey_events')->min('occurred_at'), 'funnel' => app(CustomerFunnel::class)->report((int) ($data['days'] ?? 30)), 'automationsUrl' => route('admin.automations'), 'draftFollowupUrl' => route('admin.marketing.draft')]);
    }

    public function draftFollowup(Request $request, CustomerJourney $journey): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id'], 'subject' => ['required', 'string', 'max:150', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'min:10', 'max:5000'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $user = User::findOrFail($data['user_id']);
        abort_unless($user->isOwner() && ! $user->staff_role, 422);
        $id = DB::table('subscription_followups')->insertGetId(['user_id' => $user->id, 'created_by' => $request->user()->id,
            'subject' => $data['subject'], 'body' => $data['body'], 'reason' => $data['reason'], 'stage' => $journey->stage($user), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        AdminAudit::record($request->user()->id, 'marketing.followup.draft', $user->id, details: ['followup_id' => $id, 'reason' => $data['reason']]);

        return back()->with('status', 'Follow-up draft created. Review its subject and body below before queueing. No email has been sent.');
    }

    public function followupAction(Request $request, int $message, CustomerJourney $journey): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['queue', 'cancel'])]]);
        DB::transaction(function () use ($request, $message, $data, $journey): void {
            $record = DB::table('subscription_followups')->where('id', $message)->lockForUpdate()->first();
            abort_unless($record, 404);
            if ($data['action'] === 'cancel') {
                abort_unless(in_array($record->status, ['draft', 'queued'], true), 422, 'This message can no longer be cancelled.');
                DB::table('subscription_followups')->where('id', $message)->update(['status' => 'cancelled', 'updated_at' => now()]);
            } else {
                abort_unless($record->status === 'draft', 422, 'Only a reviewed draft can be queued.');
                $user = User::lockForUpdate()->findOrFail($record->user_id);
                if (! $journey->followupEligible($user)) {
                    throw ValidationException::withMessages(['action' => 'This customer is not eligible: check consent, verification, active access, 24-hour inactivity and the 72-hour cooldown.']);
                }
                DB::table('subscription_followups')->where('id', $message)->update(['status' => 'queued', 'queued_by' => $request->user()->id, 'queued_at' => now(), 'updated_at' => now()]);
                SendSubscriptionFollowup::dispatch($message)->afterCommit();
            }
            AdminAudit::record($request->user()->id, 'marketing.followup.'.$data['action'], $record->user_id, details: ['followup_id' => $message]);
        });

        return back()->with('status', $data['action'] === 'queue' ? 'Follow-up queued. Its status will update when the queue worker processes it.' : 'Follow-up cancelled.');
    }

    public function operations(Request $request): Response
    {
        $jobs = DB::table('failed_jobs')->orderByDesc('failed_at')->paginate(20, ['id', 'uuid', 'connection', 'queue', 'failed_at']);
        $media = DB::table('media_assets')->where('status', 'failed')->orderByDesc('id')->paginate(20, ['id', 'user_id', 'kind', 'status', 'updated_at'], 'media_page');

        return $this->page($request, 'operations', ['failedJobs' => $jobs, 'failedMedia' => $media,
            'emailReadiness' => app(EmailOperations::class)->status(), 'queueDriver' => config('queue.default'), 'mailDriver' => config('mail.default'), 'followupCounts' => DB::table('subscription_followups')->selectRaw('status, COUNT(*) as total')->groupBy('status')->get()]);
    }

    /** @param array<string, mixed> $props */
    private function page(Request $request, string $section, array $props): Response
    {
        return Inertia::render('AdminManagement', [...app(PublicContent::class)->adminProps($request->user()),
            'section' => $section, 'status' => $request->session()->get('status'), 'appUrl' => config('customer.app_url'), ...$props]);
    }
}
