<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AlternateSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_accepts_bangla_digits_and_the_country_code(): void
    {
        $user = User::factory()->create(['mobile' => '01700000000']);

        $this->post(route('login.store'), [
            'email' => '+৮৮০১৭০০০০০০০০',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_member_id_uses_the_same_password_check_as_email(): void
    {
        $user = User::factory()->create(['member_number' => 'KPS-12']);

        $this->post(route('login.store'), [
            'email' => 'kps-১২',
            'password' => 'incorrect-password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'kps-১২',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_mobile_aliases_share_a_rate_limit(): void
    {
        User::factory()->create(['mobile' => '01700000000']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('login.store'), [
                'email' => '01700000000',
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson(route('login.store'), [
            'email' => '+৮৮০১৭০০০০০০০০',
            'password' => 'password',
        ])->assertTooManyRequests();

        $this->assertGuest();
    }

    public function test_an_alternate_identifier_cannot_bypass_two_factor_authentication(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
        $user = User::factory()->withTwoFactor()->create(['member_number' => 'KPS-12']);

        $this->post(route('login.store'), [
            'email' => 'kps-১২',
            'password' => 'password',
        ])->assertRedirect(route('two-factor.login'))
            ->assertSessionHas('login.id', $user->getKey());

        $this->assertGuest();
    }
}
