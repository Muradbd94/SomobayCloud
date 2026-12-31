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

    public function test_view_as_is_audited_read_only_and_limited_to_eligible_accounts(): void
    {
        $this->seed();
        $admin = User::factory()->create(['name' => 'Admin']);
        $role = Role::query()->where('code', 'super-admin')->firstOrFail();
        $role->permissions()->attach(Permission::query()->whereIn('code', [ViewAs::PERMISSION, FinanceVouchers::SUBMIT])->pluck('id'));
        $admin->roles()->attach($role);
        $member = User::factory()->create(['name' => 'Rahima']);
        $peer = User::factory()->create();
        $peer->roles()->attach($role);
        $suspended = User::factory()->create(['suspended_at' => now()]);

        $this->actingAs($member)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('view-as.index'))->assertForbidden();
        $this->post(route('view-as.start', $peer), ['reason' => 'x'])->assertForbidden();

        $this->actingAs($admin)->get(route('view-as.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('view-as/index')->has('users.data', 4));
        foreach ([$admin, $peer, $suspended] as $ineligible) {
            $this->post(route('view-as.start', $ineligible), ['reason' => 'Support'])->assertSessionHasErrors('reason');
        }
        $this->post(route('view-as.start', $member), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('view-as.start', $member), ['reason' => 'Member reported a missing receipt'])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('view_as_sessions', ['actor_id' => $admin->id, 'target_id' => $member->id, 'ended_at' => null]);

        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.id', $member->id)->where('viewAs.banner', __('view-as.banner', ['name' => 'Rahima', 'actor' => 'Admin']))
            ->where('viewAsLabel', null));
        $this->get(route('view-as.index'))->assertForbidden();
        // Writes are blocked while viewing, including ones the administrator could otherwise make.
        $this->post(route('finance-vouchers.store'), ['kind' => 'payment'])->assertForbidden();
        $this->post(route('view-as.start', $member), ['reason' => 'Again'])->assertForbidden();

        $this->post(route('view-as.stop'))->assertRedirect(route('view-as.index'));
        $this->assertNotNull(DB::table('view_as_sessions')->value('ended_at'));
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $admin->id)->where('viewAs', null));

        // Losing the permission ends an active view on the next request.
        $this->post(route('view-as.start', $member), ['reason' => 'Second check'])->assertRedirect();
        $role->permissions()->detach(Permission::query()->where('code', ViewAs::PERMISSION)->value('id'));
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $admin->id)->where('viewAs', null));
        $this->assertSame(0, DB::table('view_as_sessions')->whereNull('ended_at')->count());
    }
}
