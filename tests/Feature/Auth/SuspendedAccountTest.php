<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

class SuspendedAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspended_accounts_cannot_sign_in_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'member_number' => 'KPS-12',
            'suspended_at' => now(),
        ]);

        foreach ([$user->email, 'KPS-12'] as $identifier) {
            $this->post(route('login.store'), [
                'email' => $identifier,
                'password' => 'password',
            ])->assertSessionHasErrors('email');

            $this->assertGuest();
        }
    }

    public function test_suspension_denies_existing_sessions_and_remember_tokens(): void
    {
        $user = User::factory()->create([
            'remember_token' => 'existing-remember-token',
            'suspended_at' => now(),
        ]);
        $guard = Auth::guard('web');

        $this->withSession([$guard->getName() => $user->getKey()])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertNull($guard->getProvider()->retrieveByToken($user->getKey(), 'existing-remember-token'));
    }

    public function test_passkey_authorization_checks_suspension(): void
    {
        $user = User::factory()->create();
        $passkey = (new Passkey)->setRelation('user', $user);
        $request = Request::create('/passkeys/login', 'POST');

        $this->assertTrue(Passkeys::allowsLogin($request, $passkey));
        $user->suspended_at = now();
        $this->assertFalse(Passkeys::allowsLogin($request, $passkey));
    }
}
