<?php

namespace App\Http\Controllers;

use App\AccountManagement;
use App\AdminAudit;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\PublicContent;
use App\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffDirectoryController extends Controller
{
    public function index(Request $request, PublicContent $content): Response
    {
        $staff = User::whereIn('staff_role', StaffAccess::ROLES)->orderBy('name')->orderBy('id')->paginate(25)->through(fn (User $user): array => [
            'id' => $user->id, 'name' => StaffAccess::redactEmails($user->name), 'email' => StaffAccess::maskedEmail($user->email),
            'role' => StaffAccess::isSuper($user) ? 'Super Admin' : str_replace('_', ' ', $user->staff_role), 'active' => (bool) $user->is_active,
            'url' => route('admin.accounts.show', $user),
        ]);

        return Inertia::render('AdminStaff', [...$content->adminProps($request->user()), 'records' => $staff,
            'roles' => StaffAccess::ROLES, 'storeUrl' => route('admin.staff.store'), 'status' => $request->session()->get('status')]);
    }

    public function store(Request $request, AccountManagement $accounts): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', Rule::in(['assign', 'invite'])], 'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(StaffAccess::ROLES)], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $email = Str::lower(trim($data['email']));
        $target = User::where('email', $email)->first();
        if ($data['mode'] === 'assign') {
            if (! $target || ! $target->is_active || ! $target->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['email' => 'Enter the full email address of an active, verified account.']);
            }
            $accounts->change($request->user(), $target->id, ['action' => 'role', 'version' => $target->management_version, 'role' => $data['role'], 'reason' => $data['reason']]);

            return redirect()->route('admin.staff')->with('status', 'Staff role assigned.');
        }
        if ($target) {
            throw ValidationException::withMessages(['email' => 'This account already exists. Use Assign existing account after verification.']);
        }

        $token = Str::random(64);
        $until = now()->addHours(48);
        $actor = $request->user();
        DB::transaction(function () use ($actor, $email, $data, $token, $until): void {
            $issuer = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless(StaffAccess::allows($issuer, 'admin.staff') && $issuer->staff_access_version === $actor->staff_access_version, 403);
            DB::table('staff_invitations')->upsert([['email' => $email, 'role' => $data['role'], 'issued_by' => $issuer->id,
                'issuer_version' => $issuer->staff_access_version, 'token_hash' => hash('sha256', $token), 'expires_at' => $until,
                'accepted_at' => null, 'created_at' => now(), 'updated_at' => now()]], ['email'], ['role', 'issued_by', 'issuer_version', 'token_hash', 'expires_at', 'accepted_at', 'updated_at']);
            AdminAudit::record($issuer->id, 'staff.invitation.issued', details: ['invitation_id' => DB::table('staff_invitations')->where('email', $email)->value('id'), 'role' => $data['role'], 'reason' => $data['reason']]);
        });
        $url = URL::temporarySignedRoute('staff.invitation', $until, ['token' => $token]);
        Notification::route('mail', $email)->notify(new StaffInvitation($url, $data['role']));

        return redirect()->route('admin.staff')->with('status', 'Invitation sent. It expires in 48 hours.');
    }

    public function show(Request $request, string $token): Response
    {
        $invite = DB::table('staff_invitations')->where('token_hash', hash('sha256', $token))->whereNull('accepted_at')->where('expires_at', '>', now())->first();
        abort_unless($invite, 410);
        $user = $request->user();
        $matches = $user && Str::lower($user->email) === $invite->email;

        return Inertia::render('AcceptStaffInvitation', ['role' => str_replace('_', ' ', $invite->role), 'canAccept' => $matches && $user->hasVerifiedEmail(),
            'signedIn' => (bool) $user, 'matchingAccount' => $matches, 'actionUrl' => $request->fullUrl(), 'loginUrl' => route('login'), 'registerUrl' => route('register'), 'verificationUrl' => route('verification.notice')]);
    }

    public function accept(Request $request, string $token, AccountManagement $accounts): RedirectResponse
    {
        DB::transaction(function () use ($request, $token, $accounts): void {
            $invite = DB::table('staff_invitations')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            abort_unless($invite && ! $invite->accepted_at && $invite->expires_at > now()->toDateTimeString(), 410);
            $target = $request->user()->fresh();
            abort_unless($target->is_active && $target->hasVerifiedEmail() && Str::lower($target->email) === $invite->email && ! $target->staff_role && (int) $target->staff_access_version === 0, 403);
            $issuer = User::find($invite->issued_by);
            abort_unless($issuer && StaffAccess::allows($issuer, 'admin.staff') && (int) $issuer->staff_access_version === (int) $invite->issuer_version, 403);
            $accounts->change($issuer, $target->id, ['action' => 'role', 'version' => $target->management_version, 'role' => $invite->role, 'reason' => 'Accepted staff invitation #'.$invite->id]);
            DB::table('staff_invitations')->where('id', $invite->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            AdminAudit::record($target->id, 'staff.invitation.accepted', $target->id, details: ['invitation_id' => $invite->id, 'issued_by' => $issuer->id, 'role' => $invite->role]);
        });
        $request->session()->put('auth_version', (int) $request->user()->refresh()->session_version);

        return redirect()->route('admin.verify');
    }
}
