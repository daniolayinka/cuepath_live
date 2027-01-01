<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Models\User;
use App\PublicContent;
use App\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function index(Request $request): Response
    {
        $overview = null;
        if (StaffAccess::allows($request->user(), 'admin.overview')) {
            $overview = [
                'workspaces' => User::whereNull('account_owner_id')->count(),
                'members' => User::whereNotNull('account_owner_id')->count(),
                'active_paid_workspaces' => User::whereNull('account_owner_id')->where('is_active', true)->where('paid_until', '>', now())->count(),
                'complimentary_workspaces' => User::whereNull('account_owner_id')->where('is_active', true)->where('complimentary_until', '>', now())->count(),
                'storage_bytes' => (int) MediaAsset::where('source', 'r2')->sum('size'),
                'failed_media' => MediaAsset::where('status', 'failed')->count(),
                'failed_jobs' => DB::table('failed_jobs')->count(),
            ];
            if (StaffAccess::allows($request->user(), 'admin.payments')) {
                $overview['live_receipts_kobo'] = (int) DB::table('billing_payments')
                    ->where('status', 'paid')->where('environment', 'live')->where('currency', 'NGN')->where('interval', '!=', 'test')
                    ->whereBetween('paid_at', [now()->startOfMonth(), now()])->sum('amount');
                $overview['pending_live_payments'] = DB::table('billing_payments')->where('environment', 'live')->where('status', 'pending')->count();
                $overview['failed_live_checkouts'] = DB::table('billing_payments')->where('environment', 'live')->where('status', 'initiation_failed')->count();
            }
        }

        return $this->page($request, 'overview', [
            'overview' => $overview,
            'reportingPeriod' => now()->startOfMonth()->toDateString().' to '.now()->toDateString().' ('.config('app.timezone').')',
        ]);
    }

    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate(['search' => ['required', 'email', 'max:255']]);
        $id = User::where('email', strtolower(trim($data['search'])))->value('id');
        if (! $id) {
            return back()->withErrors(['search' => 'No account matched the submitted address.']);
        }

        return redirect()->route('admin.accounts.show', ['user' => $id]);
    }

    public function accounts(Request $request): Response|RedirectResponse
    {
        if (is_string($request->query('search')) && str_contains($request->query('search'), '@')) {
            return redirect()->route('admin.accounts');
        }
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($data['search'] ?? '');
        $accounts = User::query()->select(['id', 'name', 'email', 'account_owner_id', 'is_active', 'email_verified_at', 'paid_until', 'created_at'])
            ->withCasts(['active_members' => 'integer', 'storage_bytes' => 'integer'])
            ->selectSub(User::query()->selectRaw('COUNT(*)')->from('users as members')->whereColumn('members.account_owner_id', 'users.id')->where('members.is_active', true), 'active_members')
            ->selectSub(MediaAsset::query()->selectRaw('COALESCE(SUM(size), 0)')->whereColumn('media_assets.user_id', 'users.id')->where('source', 'r2'), 'storage_bytes')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('id')->paginate(20)->withQueryString();
        $accounts->through(fn (User $account): array => [...$account->toArray(), 'name' => StaffAccess::redactEmails($account->name), 'email' => StaffAccess::maskedEmail($account->email), 'manage_url' => route('admin.accounts.show', ['user' => $account->id])]);

        return $this->page($request, 'accounts', ['records' => $accounts, 'search' => $search]);
    }

    public function payments(Request $request): Response
    {
        $payments = DB::table('billing_payments')->orderByDesc('created_at')->orderByDesc('id')->paginate(20, [
            'reference', 'user_id', 'interval', 'amount', 'currency', 'environment', 'status', 'paid_at', 'access_until', 'created_at',
        ])->withQueryString();

        return $this->page($request, 'payments', ['records' => $payments]);
    }

    public function audit(Request $request): Response
    {
        $events = DB::table('admin_audit_events')->orderByDesc('id')->paginate(20)->withQueryString();

        $events->through(fn ($event): array => [...(array) $event, 'details' => StaffAccess::redactEmails($event->details)]);

        return $this->page($request, 'audit', ['records' => $events]);
    }

    /** @param array<string, mixed> $props */
    private function page(Request $request, string $section, array $props): Response
    {
        return Inertia::render('Admin', [
            ...app(PublicContent::class)->adminProps($request->user()), 'section' => $section,
            'urls' => ['accounts' => route('admin.accounts'), 'lookup' => route('admin.accounts.lookup'), 'logout' => route('logout'), 'studio' => route('studio')],
            ...$props,
            'status' => $request->session()->get('status'),
        ]);
    }
}
