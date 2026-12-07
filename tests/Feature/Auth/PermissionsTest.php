<?php

namespace Tests\Feature\Auth;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_roles_can_be_seeded_without_accounts_or_grants(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('roles', 10);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('permission_role', 0);
    }

    public function test_permissions_depend_on_explicit_role_grants(): void
    {
        $administrator = User::factory()->create();
        $unassigned = User::factory()->create();
        $role = Role::query()->create(['code' => 'super-admin', 'name' => 'Super Admin']);
        $permission = Permission::query()->create(['code' => 'organization.view']);
        $administrator->roles()->attach($role);

        $this->assertFalse($administrator->can('permission', 'organization.view'));
        $role->permissions()->attach($permission);
        $this->assertTrue($administrator->can('permission', 'organization.view'));
        $this->assertFalse($administrator->can('permission', 'accounting.post'));
        $this->assertFalse($unassigned->can('permission', 'organization.view'));

        $role->permissions()->detach($permission);
        $this->assertFalse($administrator->can('permission', 'organization.view'));
    }
}
