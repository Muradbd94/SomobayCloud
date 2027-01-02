<?php

namespace Tests\Feature\Auth;

use App\Actions\ManageMemberAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MemberAccountAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_recovery_requires_permission_recent_confirmation_and_identity_verification(): void
    {
        $member = $this->member();
        $url = route('member-account-access.update', $member);
        $this->actingAs(User::factory()->create())
            ->postJson($url, ['action' => 'recover', 'identity_verified' => true])
            ->assertForbidden();

        $operator = $this->operator();
        $this->actingAs($operator)->postJson($url, ['action' => 'recover', 'identity_verified' => true])
            ->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->postJson($url, ['action' => 'recover'])
            ->assertUnprocessable();

        $response = $this->postJson($url, ['action' => 'recover', 'identity_verified' => true])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $temporary = $response->json('temporaryPassword');
        $this->assertIsString($temporary);
        $this->assertTrue(Hash::check($temporary, $member->refresh()->password));
        $this->assertTrue($member->must_change_password);
        $this->assertNull($member->two_factor_secret);
        $this->assertDatabaseHas('account_access_events', [
            'actor_id' => $operator->id,
            'subject_id' => $member->id,
            'action' => 'recover',
        ]);
    }

    public function test_suspension_and_reactivation_require_valid_transitions(): void
    {
        $member = $this->member();
        $this->actingAs($this->operator())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $url = route('member-account-access.update', $member);

        $this->postJson($url, ['action' => 'reactivate', 'identity_verified' => true])->assertUnprocessable();
        $this->postJson($url, ['action' => 'suspend'])->assertOk()->assertJsonPath('temporaryPassword', null);
        $this->assertTrue($member->refresh()->isSuspended());
        $this->postJson($url, ['action' => 'recover', 'identity_verified' => true])->assertUnprocessable();
        $this->postJson($url, ['action' => 'reactivate', 'identity_verified' => true])->assertOk();
        $this->assertFalse($member->refresh()->isSuspended());
        $this->assertTrue($member->must_change_password);
        $this->assertDatabaseCount('account_access_events', 2);
    }

    public function test_staff_cannot_manage_privileged_accounts_or_themselves(): void
    {
        $operator = $this->operator();
        $member = $this->member();
        $privileged = $this->member();
        $privileged->roles()->attach(Role::query()->create(['code' => 'treasurer', 'name' => 'Treasurer']));
        $this->actingAs($operator)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

        $this->get(route('member-account-access.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('member-account-access/index')
                ->has('accounts.data', 1)
                ->where('accounts.data.0.id', $member->id));
        $this->get(route('member-account-access.index', ['q' => $member->name, 'status' => 'active']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts.data', 1)->where('accounts.data.0.id', $member->id));
        $this->get(route('member-account-access.index', ['q' => '%', 'status' => 'active']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts.data', 0));
        $this->get(route('member-account-access.index', ['status' => 'suspended']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts.data', 0));
        foreach ([$privileged, $operator] as $protected) {
            $this->postJson(route('member-account-access.update', $protected), ['action' => 'suspend'])->assertForbidden();
        }
    }

    private function member(): User
    {
        $role = Role::query()->firstOrCreate(['code' => 'member'], ['name' => 'Member']);
        $member = User::factory()->withTwoFactor()->create();
        $member->roles()->attach($role);

        return $member;
    }

    private function operator(): User
    {
        $role = Role::query()->create(['code' => 'account-operator', 'name' => 'Account Operator']);
        $role->permissions()->attach(Permission::query()->create(['code' => ManageMemberAccount::PERMISSION]));
        $operator = User::factory()->create();
        $operator->roles()->attach($role);

        return $operator;
    }
}
