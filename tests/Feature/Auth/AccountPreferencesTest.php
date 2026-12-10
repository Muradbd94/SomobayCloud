<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AccountPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_language_overrides_a_different_browser_language(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->post(route('account-preferences.locale', ['locale' => 'en']))
            ->assertRedirect(route('account-preferences.edit'))
            ->assertCookie('locale', 'en');
        $this->assertSame('en', $user->refresh()->locale);

        $this->withCookie('locale', 'bn')->get(route('account-preferences.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('settings/account-preferences')
                ->where('locale', 'en')
                ->where('appLocale', 'en'));

        $this->post(route('locale.update', ['locale' => 'bn']))->assertRedirect(route('home'));
        $this->assertSame('bn', $user->refresh()->locale);

        $this->from(route('dashboard'))
            ->post(route('account-preferences.locale', ['locale' => 'en']), ['stay_on_page' => '1'])
            ->assertRedirect(route('dashboard'));
        $this->assertSame('en', $user->refresh()->locale);

        $this->from('https://example.com/dashboard')
            ->post(route('account-preferences.locale', ['locale' => 'bn']), ['stay_on_page' => '1'])
            ->assertRedirect(route('account-preferences.edit'));
    }

    public function test_sign_in_history_records_only_successes_and_exposes_only_the_current_account(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $other->loginHistory()->create(['occurred_at' => now(), 'network' => '198.51.100.0/24']);
        $this->get(route('account-preferences.edit'))->assertRedirect(route('login'));

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.42']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('login_histories', ['user_id' => $user->id]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->assertRedirect(route('account-preferences.edit'));
        $this->get(route('dashboard'))->assertOk();
        $this->assertDatabaseCount('login_histories', 2);
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id, 'network' => '192.0.2.0/24', 'via_remember' => false,
        ]);

        $this->get(route('account-preferences.edit'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/account-preferences')
            ->has('history.data', 1)
            ->where('history.data.0.network', '192.0.2.0/24'));
    }

    public function test_ipv6_addresses_are_also_masked(): void
    {
        $user = User::factory()->create();
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:4567:aaaa::1234'])
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'network' => '2001:db8:4567::/48']);
    }
}
