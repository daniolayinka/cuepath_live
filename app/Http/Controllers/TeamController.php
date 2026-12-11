<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\Models\StudioState;
use App\Models\User;
use App\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->owner($request);

        return response()->json(['members' => User::where('account_owner_id', $request->user()->id)->get(['id', 'name', 'email', 'is_active']), 'invitations' => DB::table('team_invitations')->where('owner_id', $request->user()->id)->whereNull('accepted_at')->where('expires_at', '>', now())->get(['id', 'email', 'expires_at'])]);
    }

    public function invite(Request $request): JsonResponse
    {
        $this->owner($request);
        $request->merge(['email' => strtolower(trim($request->input('email', '')))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:255', 'unique:users,email']]);
        $token = Str::random(64);
        $id = (string) Str::uuid();
        DB::transaction(function () use ($request, $data, $token, $id): void {
            User::lockForUpdate()->findOrFail($request->user()->id);
            DB::table('team_invitations')->where('owner_id', $request->user()->id)->where('email', $data['email'])->whereNull('accepted_at')->delete();
            app(WorkspaceAccess::class)->requireSeat($request->user());
            DB::table('team_invitations')->insert(['id' => $id, 'owner_id' => $request->user()->id, 'email' => $data['email'], 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now()]);
        });

        return response()->json(['id' => $id, 'url' => route('team.join', $token), 'email' => $data['email']], 201);
    }

    public function cancel(Request $request, string $invitation): JsonResponse
    {
        $this->owner($request);
        $deleted = DB::table('team_invitations')->where('id', $invitation)->where('owner_id', $request->user()->id)->whereNull('accepted_at')->delete();
        abort_unless($deleted, 404);

        return response()->json(['ok' => true]);
    }

    public function member(Request $request, User $member): JsonResponse
    {
        $this->owner($request);
        abort_unless($member->account_owner_id === $request->user()->id, 404);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $old = DB::transaction(function () use ($member, $data): ?string {
            $owner = User::lockForUpdate()->findOrFail($member->account_owner_id);
            if ($data['is_active'] && ! $member->is_active) {
                app(WorkspaceAccess::class)->requireSeat($owner, exceptMember: $member->id);
            }
            $member->is_active = $data['is_active'];
            $member->save();
            if ($member->is_active) {
                return null;
            }
            DB::table('transcript_captures')->where('user_id', $member->id)->delete();
            $state = StudioState::where('user_id', $member->id)->lockForUpdate()->first();
            if (! $state) {
                return null;
            }
            $old = $state->output_token;
            $state->update(['output_token' => Str::random(64), 'snapshot' => null, 'background' => null, 'revision' => $state->revision + 1]);

            return $old;
        });
        if ($old) {
            try {
                event(new LiveStateChanged($old, [], true));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return response()->json($member->only('id', 'name', 'email', 'is_active'));
    }

    public function show(string $token): Response
    {
        $invite = DB::table('team_invitations')->where('token_hash', hash('sha256', $token))->whereNull('accepted_at')->where('expires_at', '>', now())->first();
        abort_unless($invite && User::whereKey($invite->owner_id)->where('is_active', true)->exists(), 404, 'This invitation has expired or been cancelled.');

        return Inertia::render('JoinTeam', ['token' => $token, 'email' => $invite->email, 'ownerName' => User::findOrFail($invite->owner_id)->name]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'password' => ['required', 'confirmed', Password::min(12)]]);
        $user = DB::transaction(function () use ($data, $token): User {
            $pending = DB::table('team_invitations')->where('token_hash', hash('sha256', $token))->first();
            abort_unless($pending, 404);
            $owner = User::lockForUpdate()->findOrFail($pending->owner_id);
            $invite = DB::table('team_invitations')->where('id', $pending->id)->whereNull('accepted_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($invite && User::whereKey($invite->owner_id)->where('is_active', true)->exists(), 404);
            app(WorkspaceAccess::class)->requireSeat($owner, exceptInvitation: $invite->id);
            abort_if(User::where('email', $invite->email)->exists(), 422, 'This email already has an account.');
            $user = User::create([...$data, 'email' => $invite->email]);
            $user->account_owner_id = $invite->owner_id;
            $user->save();
            StudioState::forUser($user);
            DB::table('team_invitations')->where('id', $invite->id)->update(['accepted_at' => now(), 'updated_at' => now()]);

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $request->user()->session_version);

        return redirect()->route('studio');
    }

    private function owner(Request $request): void
    {
        abort_unless($request->user()->isOwner(), 403, 'Only the account owner can manage members.');
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'team');
    }
}
