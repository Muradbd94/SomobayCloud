<?php

namespace Tests\Feature;

use App\Actions\InvestmentFundingPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class InvestmentFundingPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_requires_independent_review_and_applies_only_when_effective_and_known(): void
    {
        $this->seed();
        $this->freezeTime();
        $society = Society::query()->sole();
        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->whereIn('code', [
            InvestmentFundingPolicy::PROPOSE, InvestmentFundingPolicy::REVIEW,
        ])->pluck('id'));
        $maker = User::factory()->create();
        $reviewer = User::factory()->create();
        $maker->roles()->attach($role);
        $reviewer->roles()->attach($role);
        $effectiveOn = CarbonImmutable::parse(today()->addDay()->toDateString());
        $knownAt = CarbonImmutable::parse(now()->toDateTimeString());
        $store = route('investment-funding-policy.store');
        $payload = ['effective_on' => $effectiveOn->toDateString(), 'reserve_paisa' => 101, 'cap_basis_points' => 3200];

        $this->actingAs(User::factory()->create())->post($store, $payload)->assertForbidden();
        $this->actingAs($maker)->post($store, $payload)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->post($store, $payload)->assertRedirect();
        $service = app(InvestmentFundingPolicy::class);
        $this->assertNull($service->effectiveAt($society, $effectiveOn, $knownAt));
        $id = DB::table('investment_funding_policies')->value('id');
        $review = route('investment-funding-policy.decide', $id);
        $decision = ['approved' => '1', 'reference' => 'Finance resolution 15'];

        $this->post($review, $decision)->assertForbidden();
        $this->actingAs($reviewer)->post($review, $decision)->assertRedirect();
        $this->post($review, $decision)->assertConflict();
        $this->assertNull($service->effectiveAt($society, $effectiveOn->subDay(), $knownAt));
        $this->assertNull($service->effectiveAt($society, $effectiveOn, $knownAt->subSecond()));
        $this->assertSame($id, $service->effectiveAt($society, $effectiveOn, $knownAt)?->id);
        $this->get(route('investment-funding-policy.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('projects/funding-policy')->where('policies.data.0.approved', true));

        $this->actingAs($maker)->post($store, $payload)->assertRedirect();
        $duplicate = DB::table('investment_funding_policies')->max('id');
        $this->actingAs($reviewer)->post(route('investment-funding-policy.decide', $duplicate), $decision)->assertConflict();
        $this->assertDatabaseCount('journal_entries', 0);
    }
}
