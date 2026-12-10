<?php

namespace Tests\Feature;

use App\Http\Controllers\Settings\SocietyProfileController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\SocietyProfileReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SocietyProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_independently_approved_current_proposals_update_the_profile(): void
    {
        $this->seed();
        Storage::fake('local');
        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', SocietyProfileController::PERMISSION)->firstOrFail());
        $maker = User::factory()->create();
        $reviewer = User::factory()->create();
        $maker->roles()->attach($role);
        $reviewer->roles()->attach($role);
        $this->actingAs(User::factory()->create())->get(route('society-profile.index'))->assertForbidden();
        $this->actingAs($maker)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

        $fields = [
            'revision' => 0, 'name_bn' => 'পরীক্ষামূলক সমিতি', 'name_en' => 'Test Cooperative',
            'address_bn' => null, 'address_en' => 'Test address', 'contact_email' => null, 'contact_phone' => null,
            'fiscal_start_month' => '৭', 'fiscal_start_day' => '১',
        ];
        $store = route('society-profile.store');
        $this->post($store, [...$fields, 'fiscal_start_month' => 2, 'fiscal_start_day' => 29])
            ->assertSessionHasErrors('fiscal_start_day');
        $this->post($store, [...$fields, 'date_style' => 'custom'])->assertSessionHasErrors('date_style');
        $favicon = route('society-media.show', 'favicon');
        $banner = route('society-media.show', 'landing_image');
        $loader = route('society-media.show', 'loader');
        $this->post($store, [...$fields, 'favicon' => UploadedFile::fake()->create('bad.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('favicon');
        $this->post($store, [
            ...$fields, 'date_style' => 'long', 'default_locale' => 'en',
            'logo' => UploadedFile::fake()->create('logo.png', 20, 'image/png'),
            'favicon' => UploadedFile::fake()->create('tab.png', 20, 'image/png'),
            'landing_image' => UploadedFile::fake()->create('banner.jpg', 20, 'image/jpeg'),
            'loader' => UploadedFile::fake()->create('loader.gif', 20, 'image/gif'),
        ])->assertRedirect();
        $this->get($favicon)->assertRedirect(asset('favicon.ico'));
        $this->get($banner)->assertNotFound();
        $this->get($loader)->assertRedirect(asset('images/cooperative-loader.jpg'));
        $this->post($store, [...$fields, 'name_en' => 'Stale proposal'])->assertRedirect();
        [$first, $second] = SocietyProfileReview::query()->orderBy('id')->get()->all();
        $this->assertSame(0, Society::query()->sole()->profile_revision);
        $this->get(route('account-preferences.edit'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('dateStyle', 'medium'),
        );
        $this->get(route('society-logo.show'))->assertNotFound();
        $this->post(route('society-profile.decide', $first), ['approved' => true])->assertForbidden();

        $this->actingAs($reviewer)->get(route('society-profile.index'))->assertInertia(
            fn (AssertableInertia $page) => $page->component('settings/society-profile')->has('reviews.data', 2),
        );
        $this->get(route('society-profile.logo', $first))->assertOk();
        $previewFavicon = route('society-profile.media', [$first, 'favicon']);
        $this->get($previewFavicon)->assertOk();
        $this->actingAs(User::factory()->create())->get($previewFavicon)->assertForbidden();
        $this->actingAs($reviewer);
        $this->post(route('society-profile.decide', $first), ['approved' => true])->assertRedirect();
        $this->post(route('society-profile.decide', $second), ['approved' => true])->assertConflict();
        $this->post(route('society-profile.decide', $second), ['approved' => false])->assertRedirect();
        $this->post($store, $fields)->assertSessionHasErrors('revision');
        $this->assertSame('Test Cooperative', Society::query()->sole()->name_en);
        $this->get(route('society-logo.show'))->assertOk();
        $this->get($favicon)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($banner)->assertOk();
        $this->get($loader)->assertOk();
        $this->get(route('account-preferences.edit'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('dateStyle', 'long'),
        );
        $this->get(route('home'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('title', 'Test Cooperative')
                ->where('locale', 'en')->where('logoUrl', route('society-logo.show'))
                ->where('landingImageUrl', $banner),
        );

        $this->actingAs($maker)->post($store, [
            ...$fields, 'revision' => 1, 'reset_media' => ['favicon' => true],
        ])->assertRedirect();
        $reset = SocietyProfileReview::query()->latest('id')->firstOrFail();
        $this->get($favicon)->assertOk();
        $this->actingAs($reviewer)->post(route('society-profile.decide', $reset), ['approved' => true])->assertRedirect();
        $this->get($favicon)->assertRedirect(asset('favicon.ico'));
        $this->get($banner)->assertOk();
    }
}
