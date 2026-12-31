<?php

namespace Tests\Feature;

use App\Actions\GenerateContributionObligations;
use App\Enums\LiveActivity;
use App\Models\Member;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContributionObligationTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $officer;

    private GenerateContributionObligations $generator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00:00'));
        $this->society = Society::query()->sole();
        $this->officer = User::factory()->create();
        $this->generator = app(GenerateContributionObligations::class);
    }

    public function test_generation_is_gated_idempotent_and_preserves_historical_amounts(): void
    {
        $active = $this->member('active', '2026-11-01');
        $late = $this->member('active', '2027-01-01');
        $pending = $this->member('approved', null);
        $this->policy('2026-01-01', 100_000, 10);

        $this->assertDomainError('Live contributions need verified authorization and an approved policy for this month.',
            fn () => $this->generator->forMonth($this->society, CarbonImmutable::parse('2026-12-01')));
        $this->authorizeCollections();
        $this->assertDomainError('Obligations cannot be generated for a future month.',
            fn () => $this->generator->forMonth($this->society, CarbonImmutable::parse('2027-01-01')));

        $this->assertSame(['created' => 1, 'existing' => 0], $this->generator->forMonth($this->society, CarbonImmutable::parse('2026-11-01')));
        $this->assertSame(['created' => 1, 'existing' => 0], $this->generator->forMonth($this->society, CarbonImmutable::parse('2026-12-20')));
        $this->assertSame(['created' => 0, 'existing' => 1], $this->generator->forMonth($this->society, CarbonImmutable::parse('2026-12-01')));
        $this->assertDatabaseHas('contribution_obligations', ['member_id' => $active->id, 'period' => '2026-12-01', 'due_on' => '2026-12-10', 'amount_paisa' => 100_000, 'share_basis_points' => 10_000]);
        $this->assertDatabaseMissing('contribution_obligations', ['member_id' => $late->id]);
        $this->assertDatabaseMissing('contribution_obligations', ['member_id' => $pending->id]);
        $this->assertDatabaseCount('journal_entries', 0);

        // A later policy version applies only to later months and never rewrites existing obligations.
        $this->policy('2026-12-01', 150_000, 31);
        $this->assertSame(['created' => 0, 'existing' => 1], $this->generator->forMonth($this->society, CarbonImmutable::parse('2026-12-01')));
        $this->assertDatabaseHas('contribution_obligations', ['member_id' => $active->id, 'period' => '2026-12-01', 'amount_paisa' => 100_000]);
        $this->assertDatabaseHas('contribution_obligations', ['member_id' => $active->id, 'period' => '2026-11-01', 'amount_paisa' => 100_000]);
    }

    public function test_due_date_is_clamped_to_short_months_and_command_reports_results(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-15 09:00:00'));
        $this->authorizeCollections();
        $this->member('active', '2027-01-01');
        $this->policy('2027-01-01', 100_000, 31);

        $this->artisan('contributions:generate', ['--month' => '2027-02'])
            ->expectsOutputToContain('1 created, 0 already present.')->assertSuccessful();
        $this->assertDatabaseHas('contribution_obligations', ['period' => '2027-02-01', 'due_on' => '2027-02-28']);
        $this->artisan('contributions:generate')->expectsOutputToContain('0 created, 1 already present.')->assertSuccessful();
        $this->artisan('contributions:generate', ['--month' => '2027-13'])->assertExitCode(2);
    }

    public function test_status_follows_payments_and_the_due_date(): void
    {
        $today = fn (string $date): CarbonImmutable => CarbonImmutable::parse($date);

        // Acceptance scenario 6: a 1,000 obligation paid 600 then 400.
        $this->assertSame('pending', GenerateContributionObligations::status('2026-12-01', '2026-12-10', 100_000, 0, $today('2026-12-10')));
        $this->assertSame('pending', GenerateContributionObligations::status('2026-12-01', '2026-12-10', 100_000, 60_000, $today('2026-12-05')));
        $this->assertSame('overdue', GenerateContributionObligations::status('2026-12-01', '2026-12-10', 100_000, 60_000, $today('2026-12-11')));
        $this->assertSame('paid', GenerateContributionObligations::status('2026-12-01', '2026-12-10', 100_000, 100_000, $today('2026-12-11')));
        $this->assertSame('upcoming', GenerateContributionObligations::status('2027-01-01', '2027-01-10', 100_000, 0, $today('2026-12-31')));
        $this->assertSame('paid', GenerateContributionObligations::status('2027-01-01', '2027-01-10', 100_000, 100_000, $today('2026-12-31')));
    }

    private function member(string $status, ?string $startMonth): Member
    {
        static $sequence = 0;
        $sequence++;
        $application = DB::table('membership_applications')->insertGetId([
            'society_id' => $this->society->id, 'submitted_by' => $this->officer->id, 'name_bn' => 'সদস্য '.$sequence,
            'mobile' => sprintf('0171100%04d', $sequence), 'date_of_birth' => '1990-01-01', 'national_id' => 'encrypted',
            'national_id_digest' => hash('sha256', 'member-'.$sequence), 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Member::query()->forceCreate([
            'society_id' => $this->society->id, 'membership_application_id' => $application, 'member_number' => 'KPS-'.$application,
            'status' => $status, 'contribution_start_month' => $startMonth,
        ]);
    }

    private function policy(string $from, int $amount, int $dueDay): void
    {
        $this->society->contributionPolicies()->forceCreate([
            'effective_from' => $from, 'monthly_amount_paisa' => $amount, 'due_day' => $dueDay, 'share_basis_points' => 10_000,
            'share_unit_paisa' => 50_000, 'approval_reference' => 'AGM', 'submitted_by' => $this->officer->id,
            'approved_by' => User::factory()->create()->id, 'approved_at' => now(),
        ]);
    }

    private function authorizeCollections(): void
    {
        $this->society->forceFill([
            'registration_number' => 'TEST-REG', 'registration_evidence_path' => 'registration/certificate.pdf',
            'registration_verified_by' => $this->officer->id, 'registration_verified_at' => now(),
        ])->save();
        $this->society->authorizations()->forceCreate([
            'activity' => LiveActivity::Collection, 'evidence_path' => 'registration/collection.pdf',
            'verified_at' => now(), 'verified_by' => $this->officer->id,
        ]);
    }

    private function assertDomainError(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected: {$message}");
        } catch (DomainException $error) {
            $this->assertSame($message, $error->getMessage());
        }
    }
}
