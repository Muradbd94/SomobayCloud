<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Settings\MembershipApplicationController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('password.confirm'));

        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('auth/confirm-password'),
        );
    }

    public function test_recent_password_sign_in_counts_until_confirmation_expires(): void
    {
        $this->freezeTime();
        $this->seed();
        $user = User::factory()->create();
        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', MembershipApplicationController::PERMISSION)->firstOrFail());
        $user->roles()->attach($role);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHas('auth.password_confirmed_at', now()->timestamp);

        $this->get(route('member-register.index'))->assertOk();
        $this->get(route('membership-applications.index'))->assertOk();

        $this->travel(11)->minutes();
        $this->get(route('member-register.index'))->assertRedirect(route('password.confirm'));
    }

    public function test_account_can_require_separate_confirmation_on_password_sign_in(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->patch(route('account-preferences.password-confirmation'), ['require_reconfirmation' => true])
            ->assertRedirect(route('account-preferences.edit'))
            ->assertSessionMissing('auth.password_confirmed_at');
        $this->assertTrue($user->fresh()->require_password_reconfirmation);
        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionMissing('auth.password_confirmed_at');
        $this->patch(route('account-preferences.password-confirmation'), ['require_reconfirmation' => false])
            ->assertRedirect(route('account-preferences.edit'))
            ->assertSessionMissing('auth.password_confirmed_at');
        $this->assertFalse($user->fresh()->require_password_reconfirmation);
    }

    public function test_remember_cookie_does_not_count_as_recent_password_confirmation(): void
    {
        $user = User::factory()->create(['remember_token' => 'remembered-test-token']);
        $guard = Auth::guard('web');
        $this->assertInstanceOf(SessionGuard::class, $guard);
        $cookie = implode('|', [$user->id, $user->remember_token, $guard->hashPasswordForCookie($user->password)]);
        $this->withCookie($guard->getRecallerName(), $cookie)
            ->post(route('login.store'))
            ->assertRedirect()
            ->assertSessionMissing('auth.password_confirmed_at');
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_confirmation_requires_authentication()
    {
        $response = $this->get(route('password.confirm'));

        $response->assertRedirect(route('login'));
    }
}
