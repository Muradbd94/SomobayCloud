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
        $this->post($store, [...$fields, 'date_style' => 'long', 'default_locale' => 'en', 'logo' => UploadedFile::fake()->create('logo.png', 20, 'image/png')])->assertRedirect();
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
        $this->post(route('society-profile.decide', $first), ['approved' => true])->assertRedirect();
        $this->post(route('society-profile.decide', $second), ['approved' => true])->assertConflict();
        $this->post(route('society-profile.decide', $second), ['approved' => false])->assertRedirect();
        $this->post($store, $fields)->assertSessionHasErrors('revision');
        $this->assertSame('Test Cooperative', Society::query()->sole()->name_en);
        $this->get(route('society-logo.show'))->assertOk();
        $this->get(route('account-preferences.edit'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('dateStyle', 'long'),
        );
        $this->get(route('home'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('title', 'Test Cooperative')
                ->where('locale', 'en')->where('logoUrl', route('society-logo.show')),
        );
    }
}
