<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountWithoutEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_sign_in_and_use_the_dashboard_without_email(): void
    {
        Notification::fake();
        $member = User::factory()->unverified()->create([
            'email' => null,
            'member_number' => 'KPS-42',
            'mobile' => '01700000042',
        ]);

        $this->post(route('login.store'), ['email' => '01700000042', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('verification.notice'))->assertRedirect(route('dashboard'));
        $this->post(route('verification.send'))->assertRedirect();
        Notification::assertNothingSent();
        $this->assertFalse($member->refresh()->hasVerifiedEmail());
    }

    public function test_password_confirmation_is_bound_to_the_authenticated_member(): void
    {
        User::factory()->unverified()->create([
            'email' => null, 'member_number' => 'KPS-41', 'password' => 'other-members-password',
        ]);
        $member = User::factory()->unverified()->create([
            'email' => null, 'member_number' => 'KPS-42', 'password' => 'current-members-password',
        ]);

        $this->actingAs($member)->post(route('password.confirm.store'), ['password' => 'other-members-password'])
            ->assertSessionHasErrors('password')
            ->assertSessionMissing('auth.password_confirmed_at');

        $this->post(route('password.confirm.store'), ['password' => 'current-members-password'])
            ->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_adding_email_requires_verification_and_members_cannot_remove_it_themselves(): void
    {
        $member = User::factory()->unverified()->create(['email' => null, 'member_number' => 'KPS-42']);

        $this->actingAs($member)->patch(route('profile.update'), ['name' => 'Member', 'email' => null])
            ->assertSessionHasNoErrors();
        $this->patch(route('profile.update'), ['name' => 'Member', 'email' => 'member@example.test'])
            ->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));

        $this->patch(route('profile.update'), ['name' => 'Member', 'email' => null])
            ->assertSessionHasErrors('email');
        $this->assertSame('member@example.test', $member->refresh()->email);
    }

    public function test_two_factor_enrollment_can_identify_an_account_without_email(): void
    {
        $member = User::factory()->unverified()->withTwoFactor()->create([
            'email' => null, 'member_number' => 'KPS-42',
        ]);

        $this->assertStringContainsString('KPS-42', $member->twoFactorQrCodeUrl());
    }
}
