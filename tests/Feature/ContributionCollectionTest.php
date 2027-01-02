<?php

namespace Tests\Feature;

use App\Actions\CollectContribution;
use App\Actions\CollectorCash;
use App\Actions\ContributionAccounts;
use App\Actions\GenerateContributionObligations;
use App\Actions\MemberPassbook;
use App\Actions\PostJournal;
use App\Actions\ReverseJournal;
use App\Actions\ReverseReceipt;
use App\Actions\SocietyProfitLoss;
use App\Enums\LiveActivity;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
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
            MembershipReviewController::PERMISSION, ReverseReceipt::REQUEST, ReverseReceipt::REVIEW, 'receipts.print', ReverseJournal::REQUEST,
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

    public function test_payment_dates_and_installment_due_dates_are_independent(): void
    {
        $this->policy(10_000);
        $member = $this->member(1, '2026-12-01');
        $this->generate(['2026-12']);
        $this->assertSame(['pending', 100_000], $this->due($member, '2026-12-01', '2026-12-10'));
        $this->assertSame(['overdue', 100_000], $this->due($member, '2026-12-01', '2026-12-11'));

        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->get(route('collect-payment'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/register')->where('collecting', true)->where('status', 'active'));
        $url = route('member-register.contributions-store', $member);
        $payment = ['account' => $this->accounts['1100'], 'method' => 'cash', 'amount' => '500'];
        $this->post($url, $payment + ['date' => '2026-12-21', 'request_key' => (string) Str::uuid()])
            ->assertSessionHasErrors(['date' => __('member-contributions.errors.future')]);
        $this->post($url, [...$payment, 'method' => 'bkash', 'date' => '2026-12-05', 'request_key' => (string) Str::uuid()])
            ->assertSessionHasErrors(['reference' => __('member-contributions.errors.reference')]);
        $this->assertDatabaseCount('receipts', 0);

        foreach (['2026-12-05', '2026-12-20'] as $date) {
            $this->post($url, $payment + ['date' => $date, 'request_key' => (string) Str::uuid()])->assertRedirect();
            $this->assertDatabaseHas('receipts', ['member_id' => $member->id, 'effective_on' => $date, 'amount_paisa' => 50_000]);
        }
        $this->assertSame(['paid', 0], $this->due($member, '2026-12-01', '2026-12-20'));
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('postedReceipt.amount', '50000')->has('postedReceipt.printUrl'));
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
            ->where('dues.0.status', 'paid')->where('receipts.0.amount', '100000')
            ->where('receipts.0.viewUrl', route('receipts.show', DB::table('receipts')->value('id'))));
        $this->get(route('member-register.show', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('collectionSummary.received', '100000')
            ->where('collectionSummary.paidInstallments', 1)
            ->where('collectionSummary.latest.date', '2026-12-20'));
        $this->post(route('member-register.contributions-store', $member), [
            'date' => '2026-12-20', 'amount' => 'abc', 'account' => $this->accounts['1100'], 'method' => 'cash', 'request_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors(['amount' => __('member-contributions.errors.amount')]);
        $receipt = (int) DB::table('receipts')->value('id');
        $this->get(route('receipts.show', $receipt))->assertOk()->assertSee(__('receipt.preview'));
        $this->assertDatabaseMissing('receipt_prints', ['receipt_id' => $receipt]);
        $this->get(route('receipts.print', $receipt))->assertOk()->assertSee('ডিসেম্বর ২০২৬ মাসের চাঁদা')->assertSee('মাসিক চাঁদা')->assertSee('এক হাজার টাকা মাত্র');
        $this->actingAs(User::factory()->create())->get(route('member-register.contributions', $member))->assertForbidden();
    }

    public function test_reversal_preserves_the_receipt_and_reopens_the_obligation(): void
    {
        $this->policy(5_000);
        $member = $this->member(1, '2026-11-01');
        $this->generate(['2026-11']);
        $this->collect($member, 60_000);
        $second = $this->collect($member, 40_000);
        $reversals = app(ReverseReceipt::class);

        $request = $reversals->request($this->society, $this->treasurer, $second['receipt_id'], CarbonImmutable::parse('2026-12-20'), 'Counted twice');
        $this->assertDomainError('A reversal request for this receipt is already pending.',
            fn () => $reversals->request($this->society, $this->treasurer, $second['receipt_id'], CarbonImmutable::parse('2026-12-20'), 'Again'));
        $this->assertThrows(fn () => $reversals->review($this->society, $this->treasurer, $request, true, 'Self'), AuthorizationException::class);

        // Acceptance scenario 9: the original stays, a balanced linked reversal is posted and the obligation reopens.
        $entry = $reversals->review($this->society, $this->president, $request, true, 'Verified duplicate');
        $original = (int) DB::table('receipts')->where('id', $second['receipt_id'])->value('journal_entry_id');
        $this->assertDatabaseHas('journal_entries', ['id' => $entry, 'reverses_journal_entry_id' => $original]);
        $this->assertDatabaseHas('receipts', ['id' => $second['receipt_id'], 'amount_paisa' => 40_000, 'reversal_journal_entry_id' => $entry]);
        $this->assertSame(['overdue', 40_000], $this->due($member, '2026-11-01', '2026-12-20'));
        $this->assertSame(60_000, $this->balance('1100'));
        $this->assertSame(-30_000, $this->balance('3100'));
        $this->assertSame(-30_000, $this->balance('2100'));
        $this->assertDomainError('This receipt has already been reversed.',
            fn () => $reversals->request($this->society, $this->treasurer, $second['receipt_id'], CarbonImmutable::parse('2026-12-20'), 'Again'));

        // Paying again allocates fresh money to the reopened obligation.
        $this->collect($member, 40_000);
        $this->assertSame(['paid', 0], $this->due($member, '2026-11-01', '2026-12-20'));
        $this->assertSame(-50_000, $this->balance('3100'));
        $this->assertReconciled();
    }

    public function test_reversal_is_blocked_when_its_advance_was_used_and_the_page_flow_works(): void
    {
        $this->policy(0);
        $member = $this->member(1, '2026-11-01');
        $this->generate(['2026-11']);
        $receipt = $this->collect($member, 150_000);
        $this->generate(['2026-12']);
        $this->collector->applyAdvance($this->society, $this->treasurer, $member, CarbonImmutable::parse('2026-12-20'), (string) Str::uuid());
        $this->assertDomainError('The advance from this receipt has already been used. Reverse the later allocation first.',
            fn () => app(ReverseReceipt::class)->request($this->society, $this->treasurer, $receipt['receipt_id'], CarbonImmutable::parse('2026-12-20'), 'Wrong member'));
        $this->assertDomainError('This entry belongs to a workflow record and must be corrected there.',
            fn () => app(ReverseJournal::class)->request($this->society, $this->treasurer,
                (string) DB::table('journal_entries')->where('source_reference', 'like', 'advance:%')->value('source_reference'), CarbonImmutable::parse('2026-12-20'), 'Undo'));

        $plain = $this->member(2, '2026-12-01');
        $this->generate(['2026-12']);
        $other = $this->collect($plain, 100_000);
        $number = (string) DB::table('receipts')->where('id', $other['receipt_id'])->value('receipt_number');
        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->get(route('member-register.contributions', $plain))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipts.0.reversed', false)->where('receipts.0.reverseUrl', route('receipt-reversals.index', ['receipt' => $number])));
        $this->post(route('receipt-reversals.store'), ['receipt' => 'RC-0000-000000', 'date' => '2026-12-20', 'reason' => 'x'])
            ->assertSessionHasErrors(['receipt' => __('receipt-reversals.errors.not_found')]);
        $this->post(route('receipt-reversals.store'), ['receipt' => strtolower($number), 'date' => '2026-12-20', 'reason' => 'Wrong member'])
            ->assertRedirect(route('receipt-reversals.index'));
        $id = (int) DB::table('receipt_reversal_requests')->value('id');
        $this->post(route('receipt-reversals.review', $id), ['approved' => '1', 'decision' => 'Self'])->assertForbidden();
        $this->actingAs($this->president)->post(route('receipt-reversals.review', $id), ['approved' => '1', 'decision' => 'Approved'])
            ->assertRedirect(route('receipt-reversals.index'));
        $this->get(route('receipts.print', $other['receipt_id']))->assertOk()->assertSee(__('receipt.reversed'));
        $this->get(route('member-register.contributions', $plain))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipts.0.reversed', true)->where('receipts.0.reverseUrl', null)->where('dues.0.status', 'overdue'));
        $this->assertReconciled();
    }

    public function test_passbook_rows_and_balances_derive_from_posted_records(): void
    {
        $this->policy(5_000);
        $member = $this->member(1, '2026-11-01');
        $this->generate(['2026-11']);
        $first = $this->collect($member, 60_000);
        $this->collect($member, 150_000);
        $this->generate(['2026-12']);
        $this->collector->applyAdvance($this->society, $this->treasurer, $member, CarbonImmutable::parse('2026-12-20'), (string) Str::uuid());
        $reversals = app(ReverseReceipt::class);
        $reversals->review($this->society, $this->president,
            $reversals->request($this->society, $this->treasurer, $first['receipt_id'], CarbonImmutable::parse('2026-12-20'), 'Wrong amount'), true, 'Approved');

        $book = app(MemberPassbook::class)->build($member);
        $this->assertSame(['contribution', 'contribution', 'advance_applied', 'reversal'], array_column($book['rows'], 'kind'));
        $this->assertSame([60_000, 150_000, 0, -60_000], array_column($book['rows'], 'deposit'));
        $this->assertSame(['2026-11'], $book['rows'][0]['periods']);
        $this->assertSame(['2026-12'], $book['rows'][2]['periods']);
        $this->assertSame(['deposits' => 150_000, 'share' => 70_000, 'savings' => 70_000, 'advance' => 10_000], $book['closing']);
        $this->assertSame(-$this->balance('3100'), $book['closing']['share']);
        $this->assertSame(-$this->balance('2100'), $book['closing']['savings']);
        $this->assertSame(-$this->balance('2200'), $book['closing']['advance']);
        $this->assertSame([2026], $book['years']);
        $earlier = app(MemberPassbook::class)->build($member, 2025);
        $this->assertSame([], $earlier['rows']);
        $this->assertSame(0, $earlier['closing']['share']);

        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('member-register.passbook', $member))->assertForbidden();
        Role::query()->where('code', 'treasurer')->firstOrFail()->permissions()->attach(Permission::query()->where('code', 'members.passbook.view')->firstOrFail());
        $this->get(route('member-register.passbook', ['member' => $member, 'year' => 2026]))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/passbook')->where('closing.share', '70000')->where('rows.3.kind', 'reversal')->where('rows.3.deposit', '-60000'));
        $this->get(route('member-register.passbook-print', ['member' => $member, 'year' => 2026]))->assertOk()
            ->assertSee('১,৫০০.০০')->assertSee('−৬০০.০০')->assertSee(__('member-passbook.kinds.reversal'));
        $this->assertReconciled();
    }

    public function test_collector_register_and_confirmed_handover_move_cash_without_income(): void
    {
        $this->policy(10_000);
        $member = $this->member(1, '2026-11-01');
        $this->generate(['2026-11', '2026-12']);
        $main = DB::table('ledger_accounts')->insertGetId(['society_id' => $this->society->id, 'code' => '1000', 'name' => 'Main', 'type' => 'asset', 'enforce_nonnegative_balance' => true]);
        foreach ([['treasurer', CollectorCash::SUBMIT], ['president', CollectorCash::CONFIRM]] as [$code, $permission]) {
            Role::query()->where('code', $code)->firstOrFail()->permissions()->attach(Permission::query()->where('code', $permission)->firstOrFail());
        }
        $cash = app(CollectorCash::class);
        $this->collect($member, 100_000);
        $this->collect($member, 100_000);
        $this->collector->collect($this->society, $this->treasurer, $member, CarbonImmutable::parse('2026-12-20'), $this->accounts['1100'], 'bkash', 'TRX-1', 50_000, (string) Str::uuid());
        $date = CarbonImmutable::parse('2026-12-20');

        $this->assertDomainError('The handover exceeds the cash this collector holds.',
            fn () => $cash->submit($this->society, $this->treasurer, $this->accounts['1100'], $main, 200_001, $date, null));
        $handover = $cash->submit($this->society, $this->treasurer, $this->accounts['1100'], $main, 150_000, $date, 'Evening handover');
        $this->assertDomainError('The handover exceeds the cash this collector holds.',
            fn () => $cash->submit($this->society, $this->treasurer, $this->accounts['1100'], $main, 50_001, $date, null));
        $this->assertThrows(fn () => $cash->confirm($this->society, $this->treasurer, $handover, true, 'Self'), AuthorizationException::class);
        $entry = $cash->confirm($this->society, $this->president, $handover, true, 'Counted');

        $this->assertDatabaseHas('journal_entries', ['id' => $entry, 'source_reference' => 'handover:'.$handover]);
        $this->assertSame(1_500_00, (int) DB::table('journal_lines')->where('ledger_account_id', $main)->where('side', 'debit')->sum('amount_paisa'));
        $this->assertSame(100_000, $this->balance('1100'));
        $this->assertSame('0', app(SocietyProfitLoss::class)->calculate($this->society, $date->startOfYear(), $date)['net']);
        $this->assertSame(
            ['opening' => 0, 'cash' => 200_000, 'cash_count' => 2, 'noncash' => 50_000, 'noncash_count' => 1, 'reversals' => 0, 'handed_over' => 150_000, 'pending' => 0, 'closing' => 50_000],
            $cash->register($this->society, $this->treasurer->id, $this->accounts['1100'], $date),
        );
        $this->assertSame(50_000, $cash->register($this->society, $this->treasurer->id, $this->accounts['1100'], $date->addDay())['opening']);

        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('collector-register.index', ['date' => '2026-12-20', 'account' => $this->accounts['1100'], 'collector' => $this->president->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('collections/register')
                ->where('filters.collector', $this->treasurer->id)->where('summary.closing', '50000')->where('canHandOver', true)
                ->has('receipts.data', 3)->where('receipts.data.0.date', '2026-12-20'));
        $this->post(route('collector-register.store'), ['from' => $this->accounts['1100'], 'to' => $main, 'amount' => '৫০০', 'date' => '2026-12-20'])
            ->assertRedirect();
        $this->actingAs($this->president)->get(route('collector-register.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('pending.0.amount', '50000')->where('pending.0.canConfirm', true));
        $this->actingAs(User::factory()->create())->get(route('collector-register.index'))->assertForbidden();
    }

    public function test_members_see_only_their_own_portal_records(): void
    {
        $this->policy(10_000);
        $alice = $this->member(1, '2026-12-01');
        $bob = $this->member(2, '2026-12-01');
        $this->generate(['2026-12']);
        $aliceReceipt = $this->collect($alice, 100_000);
        $bobReceipt = $this->collect($bob, 50_000);
        $aliceUser = User::factory()->create(['member_number' => $alice->member_number]);
        $bobUser = User::factory()->create(['member_number' => $bob->member_number]);

        // Acceptance scenario 10: member A cannot reach member B's receipts, passbook or statements.
        $this->actingAs($aliceUser)->get(route('portal.home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('portal/home')->where('member.number', $alice->member_number)->where('balances.share', '100000')
            ->where('outstanding', '0')->has('receipts', 1)->where('receipts.0.id', $aliceReceipt['receipt_id']));
        $this->get(route('portal.section', 'receipts'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('section', 'receipts')->has('receipts', 1)->where('receipts.0.id', $aliceReceipt['receipt_id']));
        $this->get(route('portal.receipt', $aliceReceipt['receipt_id']))->assertOk()->assertSee($alice->member_number);
        $this->get(route('portal.receipt', $bobReceipt['receipt_id']))->assertNotFound();
        $this->get(route('portal.passbook'))->assertOk()->assertSee($alice->member_number)->assertDontSee($bob->member_number);
        $this->get(route('member-register.passbook', $bob))->assertForbidden();
        $this->get(route('receipts.print', $bobReceipt['receipt_id']))->assertForbidden();
        $this->get(route('member-register.contributions', $bob))->assertForbidden();

        $this->actingAs($bobUser)->get(route('portal.home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('outstanding', '50000')->where('dues.0.status', 'overdue')->has('receipts', 1));
        $this->get(route('portal.receipt', $aliceReceipt['receipt_id']))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('portal.home'))->assertForbidden();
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
        $this->assertSame(-$this->balance('3100'), (int) DB::table('share_transactions')->whereNull('reversal_journal_entry_id')->sum('amount_paisa'));
        $this->assertSame(-$this->balance('2100'), (int) DB::table('savings_transactions')->whereNull('reversal_journal_entry_id')->sum('amount_paisa'));
        $this->assertSame(-$this->balance('2200'), (int) DB::table('member_advance_movements')->whereNull('reversal_journal_entry_id')->sum('amount_paisa'));
        $this->assertSame($this->balance('1100'), (int) DB::table('receipts')->whereNull('reversal_journal_entry_id')->sum('amount_paisa'));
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
