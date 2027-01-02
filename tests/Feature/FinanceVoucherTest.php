<?php

namespace Tests\Feature;

use App\Actions\BankReconciliation;
use App\Actions\ContributionAccounts;
use App\Actions\FinanceVouchers;
use App\Actions\FinancialPosition;
use App\Actions\PostJournal;
use App\Actions\ReverseJournal;
use App\Actions\SocietyProfitLoss;
use App\Actions\YearEndClose;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FinanceVoucherTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $treasurer;

    private User $president;

    private FinanceVouchers $vouchers;

    /** @var array<string, int> */
    private array $accounts = [];

    private CarbonImmutable $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $this->date = CarbonImmutable::parse('2026-12-20');
        $this->society = Society::query()->sole();
        $this->vouchers = app(FinanceVouchers::class);
        $grants = Permission::query()->whereIn('code', [FinanceVouchers::SUBMIT, FinanceVouchers::REVIEW, PostJournal::PERMISSION,
            ContributionAccounts::PROPOSE, ContributionAccounts::REVIEW])->pluck('id');
        foreach (['treasurer', 'president'] as $code) {
            $user = User::factory()->create();
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
            $this->{$code} = $user;
        }
        DB::table('accounting_periods')->insert(['society_id' => $this->society->id, 'month_start' => '2026-12-01']);
        foreach ([['1100', 'asset', true], ['1200', 'asset', true], ['1500', 'asset', false], ['2100', 'liability', false], ['2200', 'liability', false],
            ['2300', 'liability', false], ['3100', 'equity', false], ['4200', 'income', false], ['5200', 'expense', false]] as [$code, $type, $cash]) {
            $this->accounts[(string) $code] = DB::table('ledger_accounts')->insertGetId([
                'society_id' => $this->society->id, 'code' => $code, 'name' => (string) $code, 'type' => $type, 'enforce_nonnegative_balance' => $cash,
            ]);
        }
        app(PostJournal::class)->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'), 'opening:test', [
            ['ledger_account_id' => $this->accounts['1100'], 'side' => 'debit', 'amount_paisa' => 18_000_000],
            ['ledger_account_id' => $this->accounts['3100'], 'side' => 'credit', 'amount_paisa' => 18_000_000],
        ]);
    }

    public function test_income_expense_and_transfer_vouchers_post_after_independent_approval(): void
    {
        $income = $this->submit('receipt', '4200', '1100', 2_000_000, 'Profit received');
        $expense = $this->submit('payment', '5200', '1100', 500_000, 'Office rent');
        $transfer = $this->submit('contra', '1200', '1100', 2_000_000, 'Deposited at bank');
        $this->assertSame(18_000_000, $this->balance('1100'));
        $this->assertThrows(fn () => $this->vouchers->review($this->society, $this->treasurer, $income, true, 'Self'), AuthorizationException::class);

        foreach ([$income, $expense, $transfer] as $voucher) {
            $this->vouchers->review($this->society, $this->president, $voucher, true, 'Checked bill');
        }

        // Acceptance scenarios 1 and 7: profit 20,000 less expense 5,000; a bank deposit only moves cash between accounts.
        $report = app(SocietyProfitLoss::class)->calculate($this->society, CarbonImmutable::parse('2026-12-01'), $this->date);
        $this->assertSame('1500000', $report['net']);
        $this->assertSame(17_500_000, $this->balance('1100'));
        $this->assertSame(2_000_000, $this->balance('1200'));
        $this->assertSame(19_500_000, $this->balance('1100') + $this->balance('1200'));
        $this->assertSame(['V-2026-000001', 'V-2026-000002', 'V-2026-000003'], DB::table('vouchers')->orderBy('id')->pluck('voucher_number')->all());
        $this->assertSame(0, (int) DB::table('journal_lines')->selectRaw("SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END) as net")->value('net'));
    }

    public function test_vouchers_cannot_bypass_member_accounts_cash_limits_or_closed_periods(): void
    {
        $settings = app(ContributionAccounts::class);
        $settings->decide($this->society, $this->president,
            $settings->propose($this->society, $this->treasurer, CarbonImmutable::parse('2026-01-01'), $this->accounts['3100'], $this->accounts['2100'], $this->accounts['2200'], 'Policy'), true, 'OK');

        foreach ([['receipt', '2100'], ['payment', '2200'], ['receipt', '3100'], ['payment', '1200'], ['contra', '5200']] as [$kind, $counter]) {
            $this->assertDomainError('Choose valid accounts for this voucher.', fn () => $this->submit($kind, $counter, '1100', 100, 'Bypass'));
        }
        $this->submit('payment', '2300', '1100', 100, 'Supplier payable');
        $this->submit('receipt', '1500', '1100', 100, 'Receivable collected');

        $tooLarge = $this->submit('payment', '5200', '1100', 18_000_001, 'Too much');
        $this->assertDomainError('The posting would create a negative cash balance.',
            fn () => $this->vouchers->review($this->society, $this->president, $tooLarge, true, 'Approve'));
        $this->assertDatabaseHas('vouchers', ['id' => $tooLarge, 'reviewed_at' => null, 'voucher_number' => null]);

        $late = $this->submit('payment', '5200', '1100', 100, 'Late');
        DB::table('accounting_periods')->update(['status' => 'locked']);
        $this->assertDomainError('An open accounting period is required.',
            fn () => $this->vouchers->review($this->society, $this->president, $late, true, 'Approve'));

        $limited = User::factory()->create();
        $role = Role::query()->create(['code' => 'voucher-reviewer', 'name' => 'Voucher reviewer']);
        $role->permissions()->attach(Permission::query()->where('code', FinanceVouchers::REVIEW)->firstOrFail());
        $limited->roles()->attach($role);
        $this->assertThrows(fn () => $this->vouchers->review($this->society, $limited, $late, true, 'Approve'), AuthorizationException::class);
        $this->assertNull($this->vouchers->review($this->society, $limited, $late, false, 'Missing bill'));
    }

    public function test_staff_page_accepts_bengali_amounts_and_enforces_permissions(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('finance-vouchers.index'))->assertForbidden();
        $this->actingAs($this->treasurer)->get(route('finance-vouchers.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('finance/vouchers')->has('accounts', 8));
        $this->post(route('finance-vouchers.store'), [
            'kind' => 'payment', 'date' => '2026-12-20', 'counter' => $this->accounts['5200'], 'cash' => $this->accounts['1100'],
            'amount' => '১,২৫০.৫০', 'description' => 'চা-নাস্তা', 'party' => 'দোকান',
        ])->assertRedirect(route('finance-vouchers.index'));
        $this->assertDatabaseHas('vouchers', ['amount_paisa' => 125_050, 'kind' => 'payment', 'party' => 'দোকান']);
        $id = (int) DB::table('vouchers')->value('id');
        $this->post(route('finance-vouchers.review', $id), ['approved' => '1', 'decision' => 'Self'])->assertForbidden();
        $this->actingAs($this->president)->post(route('finance-vouchers.review', $id), ['approved' => '1', 'decision' => 'Bill seen'])
            ->assertRedirect(route('finance-vouchers.index'));
        $this->get(route('finance-vouchers.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('vouchers.data.0.status', 'posted')->where('vouchers.data.0.number', 'V-2026-000001'));
    }

    public function test_balance_sheet_balances_with_current_earnings(): void
    {
        foreach ([['receipt', '4200', 2_000_000], ['payment', '5200', 500_000], ['receipt', '2300', 300_000]] as [$kind, $counter, $amount]) {
            $this->vouchers->review($this->society, $this->president, $this->submit($kind, $counter, '1100', $amount, 'Entry'), true, 'OK');
        }
        $report = app(FinancialPosition::class);
        $sheet = $report->balanceSheet($this->society, $this->date);

        // Acceptance scenario 1 (without investments): assets 195,000 = equity 180,000 + earnings 15,000, plus a 3,000 payable.
        $this->assertSame(['assets' => 19_800_000, 'liabilities' => 300_000, 'equity' => 19_500_000, 'current_earnings' => 1_500_000, 'liabilities_and_equity' => 19_800_000], $sheet['totals']);
        $this->assertTrue($sheet['balanced']);
        [$debits, $credits] = $report->postedTotals($this->society, $this->date);
        $this->assertSame($debits, $credits);
        $this->assertSame(array_sum(array_column($report->trialBalance($this->society, $this->date), 'debit')), $debits);
        $this->assertSame(18_000_000, $report->balanceSheet($this->society, CarbonImmutable::parse('2026-12-05'))['totals']['assets']);
        $this->assertSame([], $report->trialBalance($this->society, CarbonImmutable::parse('2026-11-30')));

        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('reports.financial-position.index'))->assertForbidden();
        Role::query()->where('code', 'treasurer')->firstOrFail()->permissions()->attach(Permission::query()->where('code', FinancialPosition::PERMISSION)->firstOrFail());
        $this->get(route('reports.financial-position.index', ['as_of' => '2026-12-20']))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reports/financial-position')->where('sheet.balanced', true)->where('sheet.totals.assets', '19800000')
            ->where('trialTotals.debit', (string) $debits)->has('trial', 5));
    }

    public function test_dashboard_financial_overview_is_ledger_derived_and_permission_gated(): void
    {
        $voucher = $this->submit('payment', '5200', '1100', 500_000, 'Rent');
        $this->actingAs($this->president)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('pendingApprovals', 1)->where('pendingApprovals.0.count', 1));
        $this->vouchers->review($this->society, $this->president, $voucher, true, 'OK');
        $this->actingAs($this->treasurer)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('financialOverview', null));
        Role::query()->where('code', 'treasurer')->firstOrFail()->permissions()->attach(Permission::query()->where('code', FinancialPosition::PERMISSION)->firstOrFail());
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('financialOverview.cash', '17500000')->where('financialOverview.assets', '17500000')
            ->where('financialOverview.equity', '17500000')->where('financialOverview.earnings', '-500000')
            ->where('financialOverview.overdue', '0')->where('financialOverview.monthCollections', '0')
            ->has('collectionTrend', 0));
    }

    public function test_year_end_close_moves_results_to_retained_earnings_once(): void
    {
        $this->society->forceFill(['fiscal_start_month' => 7, 'fiscal_start_day' => 1])->save();
        $retained = DB::table('ledger_accounts')->insertGetId(['society_id' => $this->society->id, 'code' => '3300', 'name' => 'Retained', 'type' => 'equity']);
        DB::table('accounting_periods')->insert([['society_id' => $this->society->id, 'month_start' => '2026-05-01'], ['society_id' => $this->society->id, 'month_start' => '2026-06-01']]);
        app(PostJournal::class)->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-05-01'), 'opening:may', [
            ['ledger_account_id' => $this->accounts['1200'], 'side' => 'debit', 'amount_paisa' => 1_000_000],
            ['ledger_account_id' => $this->accounts['3100'], 'side' => 'credit', 'amount_paisa' => 1_000_000],
        ]);
        foreach ([['receipt', '4200', 2_000_000], ['payment', '5200', 500_000]] as [$kind, $counter, $amount]) {
            $voucher = $this->vouchers->submit($this->society, $this->treasurer, $kind, CarbonImmutable::parse('2026-06-15'), $this->accounts[$counter], $this->accounts['1200'], $amount, 'FY entry');
            $this->vouchers->review($this->society, $this->president, $voucher, true, 'OK');
        }
        foreach (['treasurer' => YearEndClose::REQUEST, 'president' => YearEndClose::REVIEW] as $code => $permission) {
            Role::query()->where('code', $code)->firstOrFail()->permissions()->attach(Permission::query()->where('code', $permission)->firstOrFail());
        }
        $close = app(YearEndClose::class);

        $this->assertDomainError('Choose the last day of a fiscal year.',
            fn () => $close->request($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-31'), $retained, 'Wrong'));
        $this->assertDomainError('A fiscal year can be closed only after it ends.',
            fn () => $close->request($this->society, $this->treasurer, CarbonImmutable::parse('2027-06-30'), $retained, 'Early'));
        $request = $close->request($this->society, $this->treasurer, CarbonImmutable::parse('2026-06-30'), $retained, 'AGM 2026');
        $this->assertDomainError('Close every earlier month of the fiscal year first.',
            fn () => $close->review($this->society, $this->president, $request, true, 'Approve'));
        DB::table('accounting_periods')->where('month_start', '2026-05-01')->update(['status' => 'closed']);
        $this->assertThrows(fn () => $close->review($this->society, $this->treasurer, $request, true, 'Self'), AuthorizationException::class);
        $entry = $close->review($this->society, $this->president, $request, true, 'Approved by committee');

        $this->assertDatabaseHas('journal_entries', ['id' => $entry, 'is_closing' => true, 'effective_on' => '2026-06-30']);
        $this->assertSame(0, $this->balance('4200'));
        $this->assertSame(0, $this->balance('5200'));
        $this->assertSame(-1_500_000, (int) DB::table('journal_lines')->where('ledger_account_id', $retained)
            ->selectRaw("SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END) as net")->value('net'));
        // The income statement still reports the year's profit once; closing entries are excluded.
        $this->assertSame('1500000', app(SocietyProfitLoss::class)->calculate($this->society, CarbonImmutable::parse('2025-07-01'), CarbonImmutable::parse('2026-06-30'))['net']);
        $sheet = app(FinancialPosition::class)->balanceSheet($this->society, $this->date);
        $this->assertTrue($sheet['balanced']);
        $this->assertSame(0, $sheet['totals']['current_earnings']);
        $this->assertDomainError('This fiscal year has already been closed.',
            fn () => $close->request($this->society, $this->treasurer, CarbonImmutable::parse('2026-06-30'), $retained, 'Again'));
        Role::query()->where('code', 'treasurer')->firstOrFail()->permissions()->attach(Permission::query()->where('code', ReverseJournal::REQUEST)->firstOrFail());
        $this->assertDomainError('This entry belongs to a workflow record and must be corrected there.',
            fn () => app(ReverseJournal::class)->request($this->society, $this->treasurer, 'closing:2026-06-30', $this->date, 'Undo'));

        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('year-end.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('accounting/year-end')->where('closings.0.approved', true)->where('years.0.end', '2026-06-30')->where('years.0.net', '1500000'));
    }

    public function test_bank_statement_reconciles_only_when_lines_and_balances_agree(): void
    {
        foreach (['treasurer' => BankReconciliation::SUBMIT, 'president' => BankReconciliation::REVIEW] as $code => $permission) {
            Role::query()->where('code', $code)->firstOrFail()->permissions()->attach(Permission::query()->where('code', $permission)->firstOrFail());
        }
        $this->vouchers->review($this->society, $this->president, $this->submit('contra', '1200', '1100', 2_000_000, 'Deposit'), true, 'OK');

        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->post(route('bank-reconciliation.store'), ['account' => $this->accounts['1200'], 'date' => '2026-12-20', 'closing' => '19950',
            'reference' => 'Dec statement', 'lines' => '2026-12-19 | Cash deposit
', ])->assertSessionHasErrors('lines');
        $this->post(route('bank-reconciliation.store'), ['account' => $this->accounts['1200'], 'date' => '2026-12-20', 'closing' => '১৯,৯৫০',
            'reference' => 'Dec statement', 'lines' => '২০২৬-১২-১৯ | নগদ জমা | ২০,০০০
2026-12-20 | Bank charge | -50', ])->assertRedirect();
        $statement = (int) DB::table('bank_statements')->value('id');
        $this->assertSame([2_000_000, -5_000], DB::table('bank_statement_lines')->orderBy('id')->pluck('amount_paisa')->map(fn ($v): int => (int) $v)->all());

        $reconciliation = app(BankReconciliation::class);
        $this->assertSame(1, $reconciliation->autoMatch($this->society, $this->treasurer, $statement));
        $this->assertThrows(fn () => $reconciliation->review($this->society, $this->treasurer, $statement, true, 'Self'), AuthorizationException::class);
        $this->assertDomainError('Every statement line must be matched or explained.',
            fn () => $reconciliation->review($this->society, $this->president, $statement, true, 'Approve'));

        $charge = (int) DB::table('bank_statement_lines')->where('amount_paisa', -5_000)->value('id');
        $reconciliation->match($this->society, $this->treasurer, $charge, null, 'Bank charge to record');
        $this->assertDomainError('The ledger balance does not equal the statement closing balance.',
            fn () => $reconciliation->review($this->society, $this->president, $statement, true, 'Approve'));

        $this->vouchers->review($this->society, $this->president, $this->submit('payment', '5200', '1200', 5_000, 'Bank charge'), true, 'OK');
        $line = (int) DB::table('journal_lines')->where('ledger_account_id', $this->accounts['1200'])->where('side', 'credit')->where('amount_paisa', 5_000)->value('id');
        $this->assertDomainError('The ledger line does not match this statement line.',
            fn () => $reconciliation->match($this->society, $this->treasurer, $charge, (int) DB::table('journal_lines')->where('ledger_account_id', $this->accounts['1200'])->where('side', 'debit')->value('id'), null));
        $reconciliation->match($this->society, $this->treasurer, $charge, $line, null);
        $this->get(route('bank-reconciliation.show', $statement))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('finance/reconciliation/show')->where('statement.ledger', '1995000')->where('lines.1.note', null));
        $reconciliation->review($this->society, $this->president, $statement, true, 'Matches statement');
        $this->assertDatabaseHas('bank_statements', ['id' => $statement, 'approved' => true]);
        $this->assertDomainError('This statement has already been decided.', fn () => $reconciliation->autoMatch($this->society, $this->treasurer, $statement));
    }

    private function submit(string $kind, string $counter, string $cash, int $amount, string $description): int
    {
        return $this->vouchers->submit($this->society, $this->treasurer, $kind, $this->date, $this->accounts[$counter], $this->accounts[$cash], $amount, $description);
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
