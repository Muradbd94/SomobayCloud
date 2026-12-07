<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FirstPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_temporary_password_must_be_replaced_before_using_the_account(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHas('password_hash_web');
        $this->get(route('dashboard'))->assertRedirect(route('first-password.edit'));
        $this->get(route('security.edit'))->assertRedirect(route('first-password.edit'));
        $this->get(route('first-password.edit'))->assertInertia(fn (AssertableInertia $page) => $page->component('auth/first-password'));

        $this->put(route('first-password.update'), [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');
        $this->assertTrue($user->refresh()->must_change_password);

        $this->put(route('first-password.update'), [
            'current_password' => 'password',
            'password' => 'private-new-password',
            'password_confirmation' => 'private-new-password',
        ])->assertRedirect(route('dashboard'));

        $this->assertFalse($user->refresh()->must_change_password);
        $this->assertTrue(Hash::check('private-new-password', $user->password));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_sessions_bound_to_the_previous_password_are_rejected(): void
    {
        $user = User::factory()->create(['remember_token' => 'previous-remember-token']);
        $previousHash = $user->password;
        $guard = Auth::guard('web');
        $user->replacePassword('private-new-password');

        $this->assertNull($guard->getProvider()->retrieveByToken($user->getKey(), 'previous-remember-token'));
        $this->withSession([$guard->getName() => $user->getKey(), 'password_hash_web' => $previousHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
