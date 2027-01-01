<?php

namespace App\Console\Commands;

use App\AdminAudit;
use App\Models\User;
use App\StaffAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManageStaffAccess extends Command
{
    protected $signature = 'admin:staff {email : Existing account email} {role : Departmental staff role, administrator, support, or revoke} {--reason= : Required reason for the change}';

    protected $description = 'Grant or revoke staff access for an existing verified account and audit the change';

    public function handle(): int
    {
        $role = $this->argument('role');
        $reason = trim((string) $this->option('reason'));
        if (! in_array($role, [...StaffAccess::ROLES, 'revoke'], true) || strlen($reason) < 5 || strlen($reason) > 500) {
            $this->error('Choose a valid role and provide a reason between 5 and 500 characters.');

            return self::FAILURE;
        }
        $changed = DB::transaction(function () use ($role, $reason): bool {
            $user = User::where('email', Str::lower(trim($this->argument('email'))))->lockForUpdate()->first();
            if (! $user || StaffAccess::isSuperPrincipal($user) || ($role !== 'revoke' && (! $user->is_active || ! $user->hasVerifiedEmail()))) {
                return false;
            }
            $before = $user->staff_role;
            $user->staff_role = $role === 'revoke' ? null : $role;
            $user->staff_access_version++;
            $user->save();
            AdminAudit::record(null, 'admin.staff.changed', $user->id, details: [
                'source' => 'console', 'reason' => $reason, 'before' => $before, 'after' => $user->staff_role,
            ]);

            return true;
        });
        if (! $changed) {
            $this->error('An existing active, email-verified account is required to grant staff access.');

            return self::FAILURE;
        }
        $this->info('Staff access updated. Previous admin verifications are no longer valid.');

        return self::SUCCESS;
    }
}
