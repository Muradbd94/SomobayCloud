<?php

namespace Tests\Feature\Auth;

use App\Actions\ManageMemberAccount;
use App\Actions\ProvisionAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ProvisionAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_staff_can_provision_a_member_with_a_temporary_password(): void
    {
        $this->seed();
        $actor = $this->operator();
        $memberRole = Role::query()->where('code', 'member')->firstOrFail();
        $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

        $this->get(route('account-provision.create'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('account-provision/create')
            ->has('roles'));

        $payload = [
            'name' => 'Local Member',
            'mobile' => '+৮৮০১৭০০০০০০৪২',
            'member_number' => 'kps-৪২',
            'role_id' => $memberRole->id,
            'identity_verified' => true,
        ];
        $response = $this->postJson(route('account-provision.store'), $payload)
            ->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        $temporary = $response->json('temporaryPassword');
        $this->assertIsString($temporary);

        $account = User::query()->where('member_number', 'KPS-42')->firstOrFail();
        $this->assertTrue($account->isOrdinaryMemberAccount());
        $this->assertNull($account->email);
        $this->assertSame('01700000042', $account->mobile);
        $this->assertTrue($account->must_change_password);
        $this->assertTrue(Hash::check($temporary, $account->password));
        $this->assertDatabaseHas('account_access_events', [
            'actor_id' => $actor->id, 'subject_id' => $account->id, 'action' => 'provision',
        ]);
        $this->assertDatabaseHas('role_access_events', [
            'actor_id' => $actor->id, 'subject_id' => $account->id, 'role_id' => $memberRole->id, 'granted' => true,
        ]);

        $this->postJson(route('account-provision.store'), $payload)->assertUnprocessable();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('account_access_events', 1);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'KPS-42', 'password' => $temporary])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('first-password.edit'));
    }

    public function test_provisioning_requires_recent_confirmation_verified_identity_and_delegable_role(): void
    {
        $this->seed();
        $memberRole = Role::query()->where('code', 'member')->firstOrFail();
        $seniorRole = Role::query()->where('code', 'president')->firstOrFail();
        $seniorRole->permissions()->attach(Permission::query()->where('code', ManageMemberAccount::PERMISSION)->firstOrFail());
        $payload = ['name' => 'Member', 'email' => 'member@example.test', 'role_id' => $memberRole->id];
        $url = route('account-provision.store');

        $this->actingAs(User::factory()->create())->postJson($url, $payload)->assertForbidden();
        $this->actingAs($this->operator())->postJson($url, $payload)->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->postJson($url, $payload)->assertJsonValidationErrors('identity_verified');
        $this->postJson($url, [...$payload, 'role_id' => $seniorRole->id, 'identity_verified' => true])->assertForbidden();
        $this->assertDatabaseCount('account_access_events', 0);
        $this->assertDatabaseCount('role_access_events', 0);

        $this->postJson($url, [...$payload, 'identity_verified' => true])->assertCreated();
        $this->assertFalse(User::query()->where('email', 'member@example.test')->firstOrFail()->hasVerifiedEmail());
    }

    private function operator(): User
    {
        $actor = User::factory()->create();
        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', ProvisionAccount::PERMISSION)->firstOrFail());
        $actor->roles()->attach($role);

        return $actor;
    }
}
