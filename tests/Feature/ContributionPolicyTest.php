<?php

namespace Tests\Feature;

use App\Enums\LiveActivity;
use App\Http\Controllers\Settings\ContributionPolicyController;
use App\Models\ContributionPolicyVersion;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContributionPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_submissions_require_independent_approval(): void
    {
        $this->seed();
        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', ContributionPolicyController::PERMISSION)->firstOrFail());
        $maker = User::factory()->create();
        $reviewer = User::factory()->create();
        $maker->roles()->attach($role);
        $reviewer->roles()->attach($role);
        $period = now()->startOfMonth();
        $payload = [
            'effective_from' => $period->toDateString(),
            'monthly_amount_paisa' => '১০০০০০',
            'due_day' => '১০',
            'share_basis_points' => '১০০০০',
            'share_unit_paisa' => '৩০০০০',
            'approval_reference' => 'Test resolution 42',
        ];
        $this->actingAs($maker)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->post(route('contribution-policy.store'), $payload)->assertSessionHasErrors('share_unit_paisa');
        $payload['share_unit_paisa'] = '২৫০০০';
        $this->post(route('contribution-policy.store'), $payload)->assertRedirect(route('contribution-policy.index'));
        $this->post(route('contribution-policy.store'), $payload)->assertSessionHasErrors('effective_from');

        $policy = ContributionPolicyVersion::query()->sole();
        $society = Society::query()->sole();
        $this->assertNull($society->effectiveContributionPolicy($period));
        $url = route('contribution-policy.approve', $policy);
        $this->post($url)->assertForbidden();
        $reject = route('contribution-policy.reject', $policy);
        $this->post($reject, ['rejection_reason' => 'Invalid reference'])->assertForbidden();
        $this->actingAs($reviewer)->post($reject)->assertSessionHasErrors('rejection_reason');
        $this->post($reject, ['rejection_reason' => 'Invalid reference'])->assertRedirect(route('contribution-policy.index'));
        $this->post($url)->assertConflict();
        $this->assertNull($society->effectiveContributionPolicy($period));
        $this->assertDatabaseHas('contribution_policy_versions', [
            'id' => $policy->id, 'rejected_by' => $reviewer->id, 'rejection_reason' => 'Invalid reference',
        ]);
        unset($payload['monthly_amount_paisa'], $payload['share_unit_paisa']);
        $payload['taka'] = ['monthly_amount_paisa' => '১,০০০.০০', 'share_unit_paisa' => '২৫০.০০'];
        $this->actingAs($maker)->post(route('contribution-policy.store'), [
            ...$payload, 'approval_reference' => 'Corrected resolution 43',
        ])->assertRedirect(route('contribution-policy.index'));
        $replacement = ContributionPolicyVersion::query()->whereNull('rejected_at')->sole();
        $this->assertSame(100_000, (int) $replacement->monthly_amount_paisa);
        $this->assertSame(25_000, (int) $replacement->share_unit_paisa);
        $this->actingAs($reviewer)->post(route('contribution-policy.approve', $replacement))->assertRedirect();
        $this->post(route('contribution-policy.reject', $replacement), ['rejection_reason' => 'Too late'])->assertConflict();
        $this->post(route('contribution-policy.store'), $payload)->assertSessionHasErrors('effective_from');
        $this->assertSame($replacement->id, $society->effectiveContributionPolicy($period)?->id);
        $this->assertFalse($society->canAcceptLiveContributions($period));
    }

    public function test_it_selects_the_approved_classification_effective_for_the_requested_period(): void
    {
        $this->seed();
        $society = Society::query()->sole();
        $reviewer = User::factory()->create();
        $approval = [
            'approval_reference' => 'Test resolution',
            'approved_by' => $reviewer->getKey(),
            'approved_at' => '2026-01-15 12:00:00',
        ];
        $older = $society->contributionPolicies()->forceCreate([
            ...$approval,
            'effective_from' => '2026-02-01',
            'share_basis_points' => 10000,
        ]);
        $newer = $society->contributionPolicies()->forceCreate([
            ...$approval,
            'effective_from' => '2026-04-01',
            'approved_at' => '2026-03-15 12:00:00',
            'monthly_amount_paisa' => 125000,
            'share_basis_points' => 4000,
        ]);
        $society->contributionPolicies()->forceCreate([
            'effective_from' => '2026-05-01',
        ]);
        $society->contributionPolicies()->forceCreate([
            ...$approval,
            'effective_from' => '2026-06-01',
        ]);

        $february = CarbonImmutable::parse('2026-02-01');
        $may = CarbonImmutable::parse('2026-05-01');
        $june = CarbonImmutable::parse('2026-06-01');
        $knownAt = CarbonImmutable::parse('2026-07-01');

        $this->assertNull($society->effectiveContributionPolicy($february->subMonth(), $knownAt));
        $this->assertTrue($older->is($society->effectiveContributionPolicy($february, $knownAt)));
        $this->assertTrue($older->is($society->effectiveContributionPolicy($may, $february)));
        $this->assertTrue($newer->is($society->effectiveContributionPolicy($may, $knownAt)));
        $this->assertTrue($newer->is($society->effectiveContributionPolicy($june, $knownAt)));
        $this->assertFalse($society->canAcceptLiveContributions($may));
    }

    public function test_verified_collection_authorization_still_requires_an_approved_policy(): void
    {
        $this->seed();
        $society = Society::query()->sole();
        $reviewer = User::factory()->create();
        $period = now()->startOfMonth();
        $society->forceFill([
            'registration_number' => 'TEST-REGISTRATION',
            'registration_evidence_path' => 'registration/certificate.pdf',
            'registration_verified_by' => $reviewer->getKey(),
            'registration_verified_at' => now(),
        ])->save();
        $society->authorizations()->forceCreate([
            'activity' => LiveActivity::Collection->value,
            'evidence_path' => 'registration/collection-authority.pdf',
            'verified_by' => $reviewer->getKey(),
            'verified_at' => now(),
        ]);

        $this->assertFalse($society->canAcceptLiveContributions($period));

        $society->contributionPolicies()->forceCreate([
            'effective_from' => $period->toDateString(),
            'share_basis_points' => 0,
            'approval_reference' => 'Test resolution',
            'approved_by' => $reviewer->getKey(),
            'approved_at' => now(),
        ]);

        $this->assertTrue($society->canAcceptLiveContributions($period));
    }
}
