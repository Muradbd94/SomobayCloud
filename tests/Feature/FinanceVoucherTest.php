<?php

namespace Tests\Feature;

use App\Actions\ContributionAccounts;
use App\Actions\FinanceVouchers;
use App\Actions\PostJournal;
use App\Actions\SocietyProfitLoss;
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
