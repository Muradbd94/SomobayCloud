<?php

namespace Tests\Feature;

use App\Actions\FinanceVouchers;
use App\Actions\ViewAs;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ViewAsTest extends TestCase
{
    use RefreshDatabase;

    public function test_view_as_acts_with_the_target_permissions_and_audits_every_change(): void
    {
        $this->seed();
        $admin = User::factory()->create(['name' => 'Admin']);
        $adminRole = Role::query()->where('code', 'super-admin')->firstOrFail();
        $adminRole->permissions()->attach(Permission::query()->whereIn('code', [ViewAs::PERMISSION, FinanceVouchers::SUBMIT])->pluck('id'));
        $admin->roles()->attach($adminRole);
        $treasurer = User::factory()->create(['name' => 'Karim']);
        $treasurerRole = Role::query()->where('code', 'treasurer')->firstOrFail();
        $treasurerRole->permissions()->attach(Permission::query()->where('code', FinanceVouchers::SUBMIT)->firstOrFail());
        $treasurer->roles()->attach($treasurerRole);
        $member = User::factory()->create(['name' => 'Rahima']);
        $peer = User::factory()->create();
        $peer->roles()->attach($adminRole);
        $suspended = User::factory()->create(['suspended_at' => now()]);

        $this->actingAs($member)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('view-as.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('view-as.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('view-as/index')->has('users.data', 5));
        foreach ([$admin, $peer, $suspended] as $ineligible) {
            $this->post(route('view-as.start', $ineligible), ['reason' => 'Support'])->assertSessionHasErrors('reason');
        }

        // Acting as a member: the member's permissions apply, not the administrator's.
        $this->post(route('view-as.start', $member), ['reason' => 'Member reported a missing receipt'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.id', $member->id)->where('viewAs.banner', __('view-as.banner', ['name' => 'Rahima', 'actor' => 'Admin'])));
        $this->get(route('finance-vouchers.index'))->assertForbidden();
        $this->post(route('finance-vouchers.store'), ['kind' => 'payment'])->assertForbidden();
        $this->put(route('user-password.update'), ['password' => 'x'])->assertForbidden();
        $this->post(route('view-as.stop'))->assertRedirect(route('view-as.index'));

        // Acting as a treasurer: the treasurer's permissions apply and the change is attributed to them and audited.
        $this->post(route('view-as.start', $treasurer), ['reason' => 'Entering a bill for the treasurer'])->assertRedirect();
        $this->get(route('finance-vouchers.index'))->assertOk();
        $this->post(route('finance-vouchers.store'), ['kind' => 'payment'])->assertSessionHasErrors();
        $this->assertDatabaseHas('view_as_actions', ['method' => 'POST', 'route' => 'finance-vouchers.store', 'status' => 302]);
        $this->post(route('view-as.stop'));

        $this->assertSame(2, DB::table('view_as_sessions')->whereNotNull('ended_at')->count());
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $admin->id)->where('viewAs', null));
        $this->get(route('view-as.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('actions.0.route', 'finance-vouchers.store')->where('actions.0.target', 'Karim')->has('history', 2));

        // Losing the permission ends an active view on the next request.
        $this->post(route('view-as.start', $member), ['reason' => 'Second check'])->assertRedirect();
        $adminRole->permissions()->detach(Permission::query()->where('code', ViewAs::PERMISSION)->value('id'));
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $admin->id)->where('viewAs', null));
        $this->assertSame(0, DB::table('view_as_sessions')->whereNull('ended_at')->count());
    }
}
