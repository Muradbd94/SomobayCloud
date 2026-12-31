<?php

namespace Tests\Feature;

use App\Actions\OpeningBalances;
use App\Actions\PostJournal;
use App\Actions\ReverseJournal;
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
use InvalidArgumentException;
use Tests\TestCase;

class OpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $treasurer;

    private User $president;

    private OpeningBalances $openings;

    /** @var array<string, int> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $this->society = Society::query()->sole();
        $this->openings = app(OpeningBalances::class);
        $grants = Permission::query()->whereIn('code', [
            OpeningBalances::SUBMIT, OpeningBalances::REVIEW, PostJournal::PERMISSION, ReverseJournal::REQUEST, ReverseJournal::REVIEW,
        ])->pluck('id');
        foreach (['treasurer', 'president'] as $code) {
            $user = User::factory()->create();
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
            $this->{$code} = $user;
        }
        DB::table('accounting_periods')->insert(['society_id' => $this->society->id, 'month_start' => '2026-12-01']);
        foreach ([['1100', 'asset', true], ['1200', 'asset', true], ['1400', 'asset', false], ['3100', 'equity', false], ['3300', 'equity', false], ['4200', 'income', false]] as [$code, $type, $cash]) {
            $this->accounts[$code] = DB::table('ledger_accounts')->insertGetId([
                'society_id' => $this->society->id, 'code' => $code, 'name' => $code, 'type' => $type, 'enforce_nonnegative_balance' => $cash,
            ]);
        }
    }

    public function test_reviewed_opening_balances_post_one_balanced_entry(): void
    {
        $lines = $this->lines(['1100' => 8_000_000, '1200' => 2_000_000, '1400' => 10_000_000], ['3100' => 18_000_000, '3300' => 2_000_000]);
        $this->assertThrows(fn () => $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'),
            $this->lines(['1100' => 100], ['3100' => 99]), 'Unbalanced'), InvalidArgumentException::class);
        $this->assertDomainError('Opening balances require active asset, liability or equity accounts.',
            fn () => $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'), $this->lines(['1100' => 100], ['4200' => 100]), 'Income'));

        $batch = $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'), $lines, 'Audited statement 2025-26');
        $this->assertDomainError('Another opening balance submission is waiting for review.',
            fn () => $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'), $lines, 'Second'));
        $this->assertThrows(fn () => $this->openings->review($this->society, $this->treasurer, $batch, true, 'Self'), AuthorizationException::class);

        $entry = $this->openings->review($this->society, $this->president, $batch, true, 'Matches audited statement');
        $this->assertDatabaseHas('journal_entries', ['id' => $entry, 'source_reference' => 'opening:'.$batch, 'effective_on' => '2026-12-01']);
        $this->assertSame(['1100' => 8_000_000, '1200' => 2_000_000, '1400' => 10_000_000, '3100' => -18_000_000, '3300' => -2_000_000, '4200' => 0], $this->balances());
        $this->assertDomainError('Opening balances are already posted. Reverse them before posting a replacement.',
            fn () => $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'), $lines, 'Duplicate'));

        $reversals = app(ReverseJournal::class);
        $request = $reversals->request($this->society, $this->treasurer, 'opening:'.$batch, CarbonImmutable::parse('2026-12-01'), 'Bank figure was wrong');
        $reversals->review($this->society, $this->president, $request, true, 'Confirmed with bank statement');
        $this->assertSame(array_fill_keys(array_keys($this->accounts), 0), $this->balances());

        $corrected = $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'),
            $this->lines(['1100' => 8_000_000, '1200' => 2_500_000, '1400' => 10_000_000], ['3100' => 18_000_000, '3300' => 2_500_000]), 'Corrected statement');
        $this->openings->review($this->society, $this->president, $corrected, true, 'Approved');
        $this->assertSame(2_500_000, $this->balances()['1200']);
    }

    public function test_opening_must_precede_activity_and_cannot_create_negative_cash(): void
    {
        $this->assertDomainError('Opening balances cannot be dated in the future.',
            fn () => $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-21'), $this->lines(['1100' => 100], ['3100' => 100]), 'Future'));

        $negative = $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'), $this->lines(['3100' => 100], ['1100' => 100]), 'Wrong sides');
        $this->assertDomainError('The posting would create a negative cash balance.',
            fn () => $this->openings->review($this->society, $this->president, $negative, true, 'Approve'));
        $this->openings->review($this->society, $this->president, $negative, false, 'Sides reversed');

        app(PostJournal::class)->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-05'), 'shares:1', $this->lines(['1100' => 500], ['3100' => 500]));
        $late = $this->openings->submit($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-10'), $this->lines(['1200' => 100], ['3300' => 100]), 'Late');
        $this->assertDomainError('Opening balances must be dated on or before the earliest posted entry.',
            fn () => $this->openings->review($this->society, $this->president, $late, true, 'Approve'));

        $limited = User::factory()->create();
        $role = Role::query()->create(['code' => 'opening-reviewer', 'name' => 'Opening reviewer']);
        $role->permissions()->attach(Permission::query()->where('code', OpeningBalances::REVIEW)->firstOrFail());
        $limited->roles()->attach($role);
        $this->assertThrows(fn () => $this->openings->review($this->society, $limited, $late, true, 'Approve'), AuthorizationException::class);
    }

    public function test_staff_form_accepts_bengali_taka_and_reports_line_errors(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('opening-balances.index'))->assertForbidden();

        $this->actingAs($this->treasurer)->get(route('opening-balances.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('accounting/opening-balances')->has('accounts', 5));
        $this->post(route('opening-balances.store'), ['date' => '2026-12-01', 'evidence' => 'Ref', 'lines' => [
            ['account' => $this->accounts['1100'], 'debit' => '১০', 'credit' => '১০'],
            ['account' => $this->accounts['3100'], 'credit' => '10'],
        ]])->assertSessionHasErrors(['lines.0' => __('opening-balances.errors.line')]);
        $this->post(route('opening-balances.store'), ['date' => '2026-12-01', 'evidence' => 'Ref', 'lines' => [
            ['account' => $this->accounts['1100'], 'debit' => '১০'],
            ['account' => $this->accounts['3100'], 'credit' => '9.99'],
        ]])->assertSessionHasErrors(['lines' => __('opening-balances.errors.unbalanced')]);

        $this->post(route('opening-balances.store'), ['date' => '2026-12-01', 'evidence' => 'Audited statement', 'lines' => [
            ['account' => $this->accounts['1100'], 'debit' => '৮০,০০০.৫০', 'credit' => ''],
            ['account' => null, 'debit' => '', 'credit' => ''],
            ['account' => $this->accounts['3100'], 'debit' => '', 'credit' => '80000.5'],
        ]])->assertRedirect(route('opening-balances.index'));
        $this->assertDatabaseHas('opening_balance_lines', ['ledger_account_id' => $this->accounts['1100'], 'side' => 'debit', 'amount_paisa' => 8_000_050]);

        $batch = (int) DB::table('opening_balance_batches')->value('id');
        $this->actingAs($this->president)->post(route('opening-balances.review', $batch), ['approved' => '1', 'decision' => 'Verified'])
            ->assertRedirect(route('opening-balances.index'));
        $this->get(route('opening-balances.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('batches.data.0.status', 'posted')->where('batches.data.0.lines.0.amount', '8000050'));
    }

    /**
     * @param  array<string, int>  $debits
     * @param  array<string, int>  $credits
     * @return list<array{ledger_account_id: int, side: string, amount_paisa: int}>
     */
    private function lines(array $debits, array $credits): array
    {
        $lines = [];
        foreach (['debit' => $debits, 'credit' => $credits] as $side => $amounts) {
            foreach ($amounts as $code => $amount) {
                $lines[] = ['ledger_account_id' => $this->accounts[(string) $code], 'side' => $side, 'amount_paisa' => $amount];
            }
        }

        return $lines;
    }

    /** @return array<string, int> */
    private function balances(): array
    {
        $balances = [];
        foreach ($this->accounts as $code => $id) {
            $balances[(string) $code] = (int) DB::table('journal_lines')->where('ledger_account_id', $id)
                ->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net');
        }

        return $balances;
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
