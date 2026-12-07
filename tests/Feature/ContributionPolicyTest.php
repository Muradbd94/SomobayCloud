<?php

namespace Tests\Feature;

use App\Enums\LiveActivity;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContributionPolicyTest extends TestCase
{
    use RefreshDatabase;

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
