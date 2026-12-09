<?php

namespace Tests\Feature;

use App\Http\Controllers\Settings\MembershipApplicationController;
use App\Models\MembershipApplication;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MembershipApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_intake_is_authorized_and_keeps_national_id_private(): void
    {
        $this->seed();
        $staff = User::factory()->create();
        $url = route('membership-applications.store');
        $data = [
            'name_bn' => 'পরীক্ষামূলক আবেদনকারী',
            'mobile' => '+৮৮০১৭০০০০০০৪২',
            'date_of_birth' => '1990-01-02',
            'national_id' => '০১২৩৪৫৬৭৮৯',
        ];
        $this->actingAs($staff)->post($url, $data)->assertForbidden();

        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', MembershipApplicationController::PERMISSION)->firstOrFail());
        $staff->roles()->attach($role);
        $this->post($url, $data)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post($url, $data)->assertRedirect(route('membership-applications.index'));

        $application = MembershipApplication::query()->sole();
        $this->assertSame('01700000042', $application->mobile);
        $this->assertSame('0123456789', $application->national_id);
        $this->assertNotSame('0123456789', DB::table('membership_applications')->value('national_id'));
        $this->assertSame('pending', $application->status);
        $this->post($url, [...$data, 'national_id' => '0123456789'])
            ->assertSessionHasErrors('national_id')
            ->assertSessionMissing('_old_input.national_id');
        $this->assertDatabaseCount('membership_applications', 1);
        $this->get(route('membership-applications.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/applications')
            ->where('applications.data.0.status', 'pending')
            ->missing('applications.data.0.national_id')
            ->missing('applications.data.0.national_id_digest'));
    }
}
