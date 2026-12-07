<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateLocalAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_provisioned_local_account_can_sign_in(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $password = 'A private local passphrase';

        $this->artisan('somobay:local-account', [
            'name' => 'Local Operator',
            'email' => 'OPERATOR@example.test',
            '--mobile' => '+৮৮০১৭০০০০০০০০',
            '--member-id' => 'kps-১২',
        ])
            ->expectsQuestion('Password (at least 12 characters)', $password)
            ->expectsQuestion('Confirm password', $password)
            ->assertSuccessful();

        $user = User::query()->sole();
        $this->assertSame('operator@example.test', $user->email);
        $this->assertSame('01700000000', $user->getAttribute('mobile'));
        $this->assertSame('KPS-12', $user->getAttribute('member_number'));
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check($password, $user->password));

        $this->app->detectEnvironment(fn () => 'testing');
        $this->post(route('login.store'), ['email' => $user->email, 'password' => $password])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_command_rejects_nonlocal_environments(): void
    {
        $this->artisan('somobay:local-account', ['name' => 'Local Operator', 'email' => 'operator@example.test'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_local_provisioning_accepts_a_member_id_in_place_of_email(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $password = 'A private local passphrase';

        $this->artisan('somobay:local-account', ['name' => 'Local Member', '--member-id' => 'KPS-42'])
            ->expectsQuestion('Password (at least 12 characters)', $password)
            ->expectsQuestion('Confirm password', $password)
            ->assertSuccessful();

        $user = User::query()->sole();
        $this->assertNull($user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame('KPS-42', $user->member_number);
    }

    public function test_mismatched_passwords_do_not_create_an_account(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->artisan('somobay:local-account', ['name' => 'Local Operator', 'email' => 'operator@example.test'])
            ->expectsQuestion('Password (at least 12 characters)', 'A private local passphrase')
            ->expectsQuestion('Confirm password', 'A different passphrase')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
