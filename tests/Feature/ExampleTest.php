<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_a_successful_response()
    {
        $response = $this->get(route('home'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('locale', 'bn'));
    }

    public function test_language_preference_is_persisted(): void
    {
        $response = $this->post(route('locale.update', ['locale' => 'en']));

        $response->assertRedirect(route('home'))->assertCookie('locale', 'en');

        $this->withCookie('locale', 'en')->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('welcome')
                ->where('locale', 'en')
                ->where('signIn', 'Sign in'));

        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('loginCopy.submit', 'Log in'));
    }

    public function test_login_uses_bangla_by_default(): void
    {
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('loginCopy.submit', __('login.submit', [], 'bn')));
    }

    public function test_unsupported_language_is_rejected(): void
    {
        $this->post('/locale/fr')->assertNotFound();
    }
}
