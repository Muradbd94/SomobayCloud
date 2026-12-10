<?php

namespace Tests\Feature\Auth;

use App\Actions\ManageMemberAccount;
use App\Actions\ManageRoleAccess;
use App\Actions\ProvisionAccount;
use App\Http\Controllers\Settings\ContributionPolicyController;
use App\Http\Controllers\Settings\RegistrationReviewController;
use App\Http\Controllers\Settings\SocietyProfileController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RoleAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_administrator_can_delegate_and_revoke_recovery_access(): void
    {
        $this->seed();
        $actor = $this->administrator();
        $subject = User::factory()->create();
        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $permission = Permission::query()->where('code', ManageMemberAccount::PERMISSION)->firstOrFail();
        $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

        $this->get(route('role-access.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('role-access/index')->has('accounts.data', 1)->where('accounts.data.0.id', $subject->id));

        $grant = ['role_id' => $role->id, 'permission_id' => $permission->id, 'granted' => true];
        $this->post(route('role-access.role-permission'), $grant)->assertRedirect();
        $this->post(route('role-access.role-permission'), $grant)->assertRedirect();
        $this->post(route('role-access.user-role'), [
            'subject_id' => $subject->id, 'role_id' => $role->id, 'granted' => true,
        ])->assertRedirect();
        $this->assertTrue($subject->hasPermission($permission->code));

        $this->post(route('role-access.role-permission'), [...$grant, 'granted' => false])->assertRedirect();
        $this->assertFalse($subject->hasPermission($permission->code));
        $this->assertDatabaseCount('role_access_events', 3);
    }

    public function test_grants_require_authority_and_cannot_change_the_operators_own_access(): void
    {
        $this->seed();
        $actor = $this->administrator();
        $subject = User::factory()->create();
        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $member = Role::query()->where('code', 'member')->firstOrFail();
        $authority = Permission::query()->where('code', ManageRoleAccess::PERMISSION)->firstOrFail();
        $unheld = Permission::query()->where('code', 'accounting.post')->firstOrFail();
        $subject->roles()->attach($member);

        $this->actingAs($subject)->get(route('role-access.index'))->assertForbidden();
        $this->actingAs($actor)->get(route('role-access.index'))->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);

        $this->post(route('role-access.user-role'), [
            'subject_id' => $actor->id, 'role_id' => $role->id, 'granted' => true,
        ])->assertForbidden();
        $this->post(route('role-access.user-role'), [
            'subject_id' => $subject->id, 'role_id' => $role->id, 'granted' => true,
        ])->assertSessionHasErrors('role_id');
        foreach ([$authority, $unheld] as $permission) {
            $this->post(route('role-access.role-permission'), [
                'role_id' => $role->id, 'permission_id' => $permission->id, 'granted' => true,
            ])->assertForbidden();
        }
        $this->assertDatabaseCount('role_access_events', 0);
    }

    public function test_local_bootstrap_is_explicit_audited_and_cannot_be_repeated(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $arguments = ['email' => $user->email];
        $this->artisan('somobay:local-role-admin', $arguments)->assertFailed();

        $this->app->detectEnvironment(fn () => 'local');
        $this->artisan('somobay:local-role-admin', $arguments)
            ->expectsConfirmation('Grant role administration, account provisioning and member recovery to this local account?', 'yes')
            ->assertSuccessful();
        $this->assertTrue($user->hasPermission(ManageRoleAccess::PERMISSION));
        $this->assertDatabaseCount('role_access_events', 4);
        $this->artisan('somobay:local-role-admin', $arguments)
            ->expectsConfirmation('Grant role administration, account provisioning and member recovery to this local account?', 'yes')
            ->assertFailed();
        $this->assertDatabaseCount('role_access_events', 4);
    }

    public function test_existing_local_administrator_can_enable_provisioning_explicitly(): void
    {
        $this->seed();
        $admin = $this->administrator();
        $this->app->detectEnvironment(fn () => 'local');
        $arguments = ['email' => $admin->email, '--enable-provisioning' => true];

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->artisan('somobay:local-role-admin', $arguments)
                ->expectsConfirmation('Grant account provisioning to the existing local role administrator?', 'yes')
                ->assertSuccessful();
        }

        $this->assertTrue($admin->hasPermission(ProvisionAccount::PERMISSION));
        $this->assertDatabaseCount('role_access_events', 1);
    }

    public function test_local_settings_grants_are_explicit_and_idempotent(): void
    {
        $this->seed();
        $admin = $this->administrator();
        $other = User::factory()->create();
        $this->app->detectEnvironment(fn () => 'local');
        $phrase = 'Grant organization settings, registration and contribution policy access to the existing local role administrator?';

        $this->artisan('somobay:local-role-admin', ['email' => $other->email, '--enable-settings' => true])
            ->expectsConfirmation($phrase, 'yes')->assertFailed();
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->artisan('somobay:local-role-admin', ['email' => $admin->email, '--enable-settings' => true])
                ->expectsConfirmation($phrase, 'yes')->assertSuccessful();
        }

        $this->assertTrue($admin->hasPermission(ContributionPolicyController::PERMISSION));
        $this->assertTrue($admin->hasPermission(RegistrationReviewController::PERMISSION));
        $this->assertTrue($admin->hasPermission(SocietyProfileController::PERMISSION));
        $this->assertDatabaseCount('role_access_events', 3);
    }

    private function administrator(): User
    {
        $role = Role::query()->where('code', 'super-admin')->firstOrFail();
        $role->permissions()->attach(Permission::query()->whereIn('code', [
            ManageRoleAccess::PERMISSION, ManageMemberAccount::PERMISSION,
        ])->pluck('id'));
        $actor = User::factory()->create();
        $actor->roles()->attach($role);

        return $actor;
    }
}
