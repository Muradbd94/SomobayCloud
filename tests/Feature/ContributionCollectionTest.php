<?php

namespace Tests\Feature;

use App\Actions\CollectContribution;
use App\Actions\ContributionAccounts;
use App\Actions\GenerateContributionObligations;
use App\Actions\PostJournal;
use App\Enums\LiveActivity;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ContributionCollectionTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $treasurer;

    private User $president;

    private CollectContribution $collector;

    /** @var array<string, int> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $this->society = Society::query()->sole();
        $this->collector = app(CollectContribution::class);
        $grants = Permission::query()->whereIn('code', [
            CollectContribution::PERMISSION, PostJournal::PERMISSION, ContributionAccounts::PROPOSE, ContributionAccounts::REVIEW,
            MembershipReviewController::PERMISSION,
        ])->pluck('id');
        foreach (['treasurer', 'president'] as $code) {
            $user = User::factory()->create();
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
            $this->{$code} = $user;
        }
        foreach (['2026-07-01', '2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01'] as $month) {
            DB::table('accounting_periods')->insert(['society_id' => $this->society->id, 'month_start' => $month]);
        }
        foreach ([['1100', 'asset', true], ['3100', 'equity', false], ['2100', 'liability', false], ['2200', 'liability', false]] as [$code, $type, $cash]) {
            $this->accounts[(string) $code] = DB::table('ledger_accounts')->insertGetId([
                'society_id' => $this->society->id, 'code' => $code, 'name' => (string) $code, 'type' => $type, 'enforce_nonnegative_balance' => $cash,
            ]);
        }
        $this->society->forceFill([
            'registration_number' => 'TEST-REG', 'registration_evidence_path' => 'registration/certificate.pdf',
            'registration_verified_by' => $this->president->id, 'registration_verified_at' => now(),
        ])->save();
        $this->society->authorizations()->forceCreate([
            'activity' => LiveActivity::Collection, 'evidence_path' => 'registration/collection.pdf', 'verified_at' => now(), 'verified_by' => $this->president->id,
        ]);
        $settings = app(ContributionAccounts::class);
        $id = $settings->propose($this->society, $this->treasurer, CarbonImmutable::parse('2026-01-01'), $this->accounts['3100'], $this->accounts['2100'], $this->accounts['2200'], 'Policy');
        $settings->decide($this->society, $this->president, $id, true, 'Approved');
    }

    public function test_thirty_members_six_months_of_share_contributions_reconcile(): void
    {
        $this->policy(10_000);
        $members = array_map(fn (int $i): Member => $this->member($i, '2026-07-01'), range(1, 30));
        $this->generate(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12']);
        $this->assertDatabaseCount('contribution_obligations', 180);

        foreach ($members as $member) {
            $result = $this->collect($member, 600_000);
            $this->assertSame(600_000, $result['allocated_paisa']);
            $this->assertSame(0, $result['advance_paisa']);
        }

        // Acceptance scenario 1: 30 × 1,000 × 6 months = 180,000 in cash and share capital, with no revenue.
        $this->assertSame(18_000_000, $this->balance('1100'));
        $this->assertSame(-18_000_000, $this->balance('3100'));
        $this->assertSame(0, $this->balance('2100'));
        $this->assertDatabaseCount('receipts', 30);
        $this->assertSame(0, DB::table('contribution_obligations as o')->whereRaw('o.amount_paisa > (SELECT COALESCE(SUM(a.amount_paisa), 0) FROM contribution_allocations a WHERE a.contribution_obligation_id = o.id)')->count());
        $this->assertReconciled();
    }

    public function test_savings_partial_payments_advance_and_later_allocation(): void
    {
        $this->policy(0);
        $member = $this->member(1, '2026-11-01');
        $this->generate(['2026-11']);

        // Acceptance scenario 2: savings deposits increase cash and the savings liability only.
        $this->collect($member, 60_000);
        $this->assertSame(60_000, $this->balance('1100'));
        $this->assertSame(-60_000, $this->balance('2100'));
        $this->assertSame(0, $this->balance('3100'));
        $this->assertSame(['pending', 40_000], $this->due($member, '2026-11-01', '2026-11-05'));
        $this->assertSame(['overdue', 40_000], $this->due($member, '2026-11-01', '2026-12-20'));

        // Acceptance scenario 12: 400 completes November and 1,100 waits as an advance liability.
        $key = (string) Str::uuid();
        $result = $this->collect($member, 150_000, $key);
        $this->assertSame(['allocated_paisa' => 40_000, 'advance_paisa' => 110_000], array_intersect_key($result, ['allocated_paisa' => 0, 'advance_paisa' => 0]));
        $this->assertSame($result, $this->collect($member, 150_000, $key));
        $this->assertDatabaseCount('receipts', 2);
        $this->assertSame(['paid', 0], $this->due($member, '2026-11-01', '2026-12-20'));
        $this->assertSame(-110_000, $this->balance('2200'));
        $this->assertSame(-100_000, $this->balance('2100'));

        $this->generate(['2026-12']);
        $this->assertSame(100_000, $this->collector->applyAdvance($this->society, $this->treasurer, $member, CarbonImmutable::parse('2026-12-20'), $applyKey = (string) Str::uuid()));
        $this->assertSame(100_000, $this->collector->applyAdvance($this->society, $this->treasurer, $member, CarbonImmutable::parse('2026-12-20'), $applyKey));
        $this->assertSame(['paid', 0], $this->due($member, '2026-12-01', '2026-12-20'));
        $this->assertSame(-10_000, $this->balance('2200'));
        $this->assertSame(-200_000, $this->balance('2100'));
        $this->assertSame(210_000, $this->balance('1100'));
        $this->assertDomainError('There is no advance to apply or nothing is outstanding.',
            fn () => $this->collector->applyAdvance($this->society, $this->treasurer, $member, CarbonImmutable::parse('2026-12-20'), (string) Str::uuid()));
        $this->assertReconciled();
    }

    public function test_split_rounding_is_cumulative_and_overpayment_never_overallocates(): void
    {
        $this->policy(3_333);
        $member = $this->member(1, '2026-12-01');
        $this->generate(['2026-12']);

        $this->collect($member, 60_000);
        $this->collect($member, 40_000);
        $this->assertSame(33_330, (int) DB::table('contribution_allocations')->sum('share_paisa'));
        $this->assertSame(66_670, (int) DB::table('contribution_allocations')->sum('savings_paisa'));

        // Acceptance scenario 8: a later payment for a fully paid month becomes an advance, not a second allocation.
        $this->collect($member, 100_000);
        $this->assertSame(100_000, (int) DB::table('contribution_allocations')->sum('amount_paisa'));
        $this->assertSame(-100_000, $this->balance('2200'));
        $this->assertDomainError('This request key was already used for a different payment.', function () use ($member): void {
            $key = (string) Str::uuid();
            $this->collect($member, 100, $key);
            $this->collect($member, 200, $key);
        });
        $this->assertReconciled();
    }

    public function test_collection_is_gated_and_the_staff_page_previews_dues(): void
    {
        $this->policy(10_000);
        $member = $this->member(1, '2026-12-01');
        $inactive = $this->member(2, '2026-12-01', 'approved');
        $this->generate(['2026-12']);
        $this->assertDomainError('Contributions can be collected only from active members.', fn () => $this->collect($inactive, 100_000));
        DB::table('accounting_periods')->where('month_start', '2026-12-01')->update(['status' => 'closed']);
        $this->assertDomainError('An open accounting period is required.', fn () => $this->collect($member, 100_000));
        $this->assertDatabaseCount('receipts', 0);
        DB::table('accounting_periods')->update(['status' => 'open']);

        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->get(route('member-register.show', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('contributionsLabel', __('member-contributions.title')));
        $this->get(route('member-register.contributions', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/contributions')->where('blockers', [])->where('dues.0.status', 'overdue')->where('dues.0.amount', '100000'));
        $this->post(route('member-register.contributions-store', $member), [
            'date' => '2026-12-20', 'amount' => '১,০০০', 'account' => $this->accounts['1100'], 'method' => 'cash', 'request_key' => (string) Str::uuid(),
        ])->assertRedirect(route('member-register.contributions', $member));
        $this->get(route('member-register.contributions', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('dues.0.status', 'paid')->where('receipts.0.amount', '100000'));
        $this->post(route('member-register.contributions-store', $member), [
            'date' => '2026-12-20', 'amount' => 'abc', 'account' => $this->accounts['1100'], 'method' => 'cash', 'request_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors(['amount' => __('member-contributions.errors.amount')]);
        Role::query()->where('code', 'treasurer')->firstOrFail()->permissions()->attach(Permission::query()->where('code', 'receipts.print')->firstOrFail());
        $receipt = (int) DB::table('receipts')->value('id');
        $this->get(route('receipts.print', $receipt))->assertOk()->assertSee('ডিসেম্বর ২০২৬ মাসের চাঁদা')->assertSee('মাসিক চাঁদা')->assertSee('এক হাজার টাকা মাত্র');
        $this->actingAs(User::factory()->create())->get(route('member-register.contributions', $member))->assertForbidden();
    }

    /** @return array{receipt_id: int, receipt_number: string, allocated_paisa: int, advance_paisa: int} */
    private function collect(Member $member, int $amount, ?string $key = null): array
    {
        return $this->collector->collect($this->society, $this->treasurer, $member, CarbonImmutable::parse('2026-12-20'),
            $this->accounts['1100'], 'cash', null, $amount, $key ?? (string) Str::uuid());
    }

    /** @return array{0: string, 1: int} */
    private function due(Member $member, string $period, string $today): array
    {
        $row = collect(CollectContribution::obligations((int) $member->id))->firstWhere('period', $period);

        return [GenerateContributionObligations::status($row['period'], $row['due_on'], $row['amount'], $row['paid'], CarbonImmutable::parse($today)), $row['amount'] - $row['paid']];
    }

    private function assertReconciled(): void
    {
        $this->assertSame(0, (int) DB::table('journal_lines')->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net'));
        $this->assertSame(-$this->balance('3100'), (int) DB::table('share_transactions')->sum('amount_paisa'));
        $this->assertSame(-$this->balance('2100'), (int) DB::table('savings_transactions')->sum('amount_paisa'));
        $this->assertSame(-$this->balance('2200'), (int) DB::table('member_advance_movements')->sum('amount_paisa'));
        $this->assertSame($this->balance('1100'), (int) DB::table('receipts')->sum('amount_paisa'));
    }

    private function generate(array $months): void
    {
        foreach ($months as $month) {
            app(GenerateContributionObligations::class)->forMonth($this->society, CarbonImmutable::parse($month.'-01'));
        }
    }

    private function policy(int $shareBasisPoints): void
    {
        $this->society->contributionPolicies()->forceCreate([
            'effective_from' => '2026-01-01', 'monthly_amount_paisa' => 100_000, 'due_day' => 10, 'share_basis_points' => $shareBasisPoints,
            'share_unit_paisa' => $shareBasisPoints === 0 ? null : 10_000, 'approval_reference' => 'AGM', 'submitted_by' => $this->treasurer->id,
            'approved_by' => $this->president->id, 'approved_at' => now(),
        ]);
    }

    private function member(int $sequence, string $startMonth, string $status = 'active'): Member
    {
        $application = DB::table('membership_applications')->insertGetId([
            'society_id' => $this->society->id, 'submitted_by' => $this->president->id, 'name_bn' => 'সদস্য '.$sequence,
            'mobile' => sprintf('0171100%04d', $sequence), 'date_of_birth' => '1990-01-01', 'national_id' => 'encrypted',
            'national_id_digest' => hash('sha256', 'member-'.$sequence), 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Member::query()->forceCreate([
            'society_id' => $this->society->id, 'membership_application_id' => $application, 'member_number' => 'KPS-'.$application,
            'status' => $status, 'contribution_start_month' => $startMonth,
        ]);
    }

    private function balance(string $code): int
    {
        return (int) DB::table('journal_lines')->where('ledger_account_id', $this->accounts[$code])
            ->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net');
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
