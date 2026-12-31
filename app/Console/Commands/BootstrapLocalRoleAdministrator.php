<?php

namespace App\Console\Commands;

use App\Actions\ManageMemberAccount;
use App\Actions\ManageRoleAccess;
use App\Actions\ProvisionAccount;
use App\Actions\ViewAs;
use App\Http\Controllers\Settings\ContributionPolicyController;
use App\Http\Controllers\Settings\MembershipApplicationController;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Http\Controllers\Settings\RegistrationReviewController;
use App\Http\Controllers\Settings\SocietyProfileController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BootstrapLocalRoleAdministrator extends Command
{
    protected $signature = 'somobay:local-role-admin {email}
        {--enable-provisioning : Add account provisioning to the existing local role administrator}
        {--enable-settings : Add organization, registration and contribution policy permissions}
        {--enable-membership : Add membership intake and review access}
        {--enable-view-as : Add audited View As (act as another account) for support}';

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

        $additional = [];
        $areas = [];
        if ($this->option('enable-provisioning')) {
            $additional[] = ProvisionAccount::PERMISSION;
            $areas[] = 'account provisioning';
        }
        if ($this->option('enable-settings')) {
            $additional = [...$additional, SocietyProfileController::PERMISSION, RegistrationReviewController::PERMISSION, ContributionPolicyController::PERMISSION];
            $areas[] = 'organization settings, registration and contribution policy access';
        }
        if ($this->option('enable-membership')) {
            $additional = [...$additional, MembershipApplicationController::PERMISSION, MembershipReviewController::PERMISSION];
            $areas[] = 'membership intake and review';
        }
        if ($this->option('enable-view-as')) {
            $additional[] = ViewAs::PERMISSION;
            $areas[] = 'audited View As';
        }
        $confirmation = $additional === []
            ? 'Grant role administration, account provisioning and member recovery to this local account?'
            : 'Grant '.implode(' and ', $areas).' to the existing local role administrator?';
        if (! $this->confirm($confirmation)) {
            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($user, $additional): bool {
            $authority = Permission::query()->where('code', ManageRoleAccess::PERMISSION)->lockForUpdate()->firstOrFail();
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $role = Role::query()->where('code', 'super-admin')->firstOrFail();
            if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
                return false;
            }

            $provisioning = Permission::query()->where('code', ProvisionAccount::PERMISSION)->firstOrFail();
            $roleHolders = DB::table('role_user')->where('role_id', $role->getKey());
            $hasAuthority = $role->permissions()->whereKey($authority->getKey())->exists();
            if ($additional !== []) {
                if (! $hasAuthority || (int) $roleHolders->count() !== 1
                    || ! $roleHolders->where('user_id', $user->id)->exists()) {
                    return false;
                }

                $permissionIds = Permission::query()->whereIn('code', $additional)->pluck('id');
                if ($permissionIds->count() !== count($additional)) {
                    $this->error('Run the database seeder before enabling additional permissions.');

                    return false;
                }

                $changes = $role->permissions()->syncWithoutDetaching($permissionIds->all());
                $this->recordGrants($user, $role, $changes['attached']);

                return true;
            }

            if ($hasAuthority || $user->roles()->exists() || $roleHolders->exists()) {
                return false;
            }

            $recovery = Permission::query()->where('code', ManageMemberAccount::PERMISSION)->firstOrFail();
            $changes = $role->permissions()->syncWithoutDetaching([$authority->getKey(), $recovery->getKey(), $provisioning->getKey()]);
            $user->roles()->attach($role);

            DB::table('role_access_events')->insert([
                'actor_id' => $user->id,
                'subject_id' => $user->id,
                'role_id' => $role->getKey(),
                'granted' => true,
                'occurred_at' => now(),
            ]);
            $this->recordGrants($user, $role, $changes['attached']);

            return true;
        });

        if (! $created) {
            $this->error($additional !== []
                ? 'Select the sole existing local Super Admin.'
                : 'Bootstrap is available only for an unassigned account and an unused Super Admin role.');

            return self::FAILURE;
        }

        $this->info('Local role administrator enabled.');

        return self::SUCCESS;
    }

    /** @param array<int, int|string> $permissionIds */
    private function recordGrants(User $user, Role $role, array $permissionIds): void
    {
        foreach ($permissionIds as $permissionId) {
            DB::table('role_access_events')->insert([
                'actor_id' => $user->id,
                'role_id' => $role->getKey(),
                'permission_id' => $permissionId,
                'granted' => true,
                'occurred_at' => now(),
            ]);
        }
    }
}
