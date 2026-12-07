<?php

namespace App\Console\Commands;

use App\Actions\ManageMemberAccount;
use App\Actions\ManageRoleAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BootstrapLocalRoleAdministrator extends Command
{
    protected $signature = 'somobay:local-role-admin {email}';

    protected $description = 'Grant initial role administration access to a local development account';

    public function handle(): int
    {
        if (! $this->laravel->environment('local') || ! $this->input->isInteractive()) {
            $this->error('This command requires an interactive local environment.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();
        if ($user === null || $user->isSuspended() || ! $user->hasVerifiedEmail()) {
            $this->error('Select an active local account with a verified email.');

            return self::FAILURE;
        }

        if (! $this->confirm('Grant role administration and member recovery to this local account?')) {
            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($user): bool {
            $authority = Permission::query()->where('code', ManageRoleAccess::PERMISSION)->lockForUpdate()->firstOrFail();
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $role = Role::query()->where('code', 'super-admin')->firstOrFail();
            if ($user->isSuspended() || ! $user->hasVerifiedEmail()
                || $role->permissions()->whereKey($authority->getKey())->exists()
                || $user->roles()->exists()
                || DB::table('role_user')->where('role_id', $role->getKey())->exists()) {
                return false;
            }

            $recovery = Permission::query()->where('code', ManageMemberAccount::PERMISSION)->firstOrFail();
            $changes = $role->permissions()->syncWithoutDetaching([$authority->getKey(), $recovery->getKey()]);
            $user->roles()->attach($role);

            $event = ['actor_id' => $user->id, 'role_id' => $role->getKey(), 'granted' => true, 'occurred_at' => now()];
            DB::table('role_access_events')->insert([
                ...$event, 'subject_id' => $user->id,
            ]);
            foreach ($changes['attached'] as $permissionId) {
                DB::table('role_access_events')->insert([...$event, 'permission_id' => $permissionId]);
            }

            return true;
        });

        if (! $created) {
            $this->error('Bootstrap is available only for an unassigned account and an unused Super Admin role.');

            return self::FAILURE;
        }

        $this->info('Local role administrator enabled.');

        return self::SUCCESS;
    }
}
