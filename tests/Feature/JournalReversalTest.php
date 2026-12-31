<?php

namespace Tests\Feature;

use App\Actions\PostJournal;
use App\Actions\ReverseJournal;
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

class JournalReversalTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $treasurer;

    private User $president;

    private ReverseJournal $reversals;

    private PostJournal $poster;

    /** @var array<string, int> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $this->society = Society::query()->sole();
        $this->reversals = app(ReverseJournal::class);
        $this->poster = app(PostJournal::class);
        $grants = Permission::query()->whereIn('code', [ReverseJournal::REQUEST, ReverseJournal::REVIEW, PostJournal::PERMISSION])->pluck('id');
        foreach (['treasurer', 'president'] as $code) {
            $user = User::factory()->create();
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
            $this->{$code} = $user;
        }
        foreach (['2026-11-01', '2026-12-01'] as $month) {
            DB::table('accounting_periods')->insert(['society_id' => $this->society->id, 'month_start' => $month]);
        }
        foreach ([['cash', 'asset', true], ['shares', 'equity', false], ['fees', 'income', false], ['office', 'expense', false]] as [$code, $type, $cash]) {
            $this->accounts[$code] = DB::table('ledger_accounts')->insertGetId([
                'society_id' => $this->society->id, 'code' => $code, 'name' => ucfirst($code), 'type' => $type, 'enforce_nonnegative_balance' => $cash,
            ]);
        }
    }

    public function test_approved_reversal_posts_a_linked_opposite_entry_and_preserves_the_original(): void
    {
        $this->postEntry('2026-12-05', 'shares:001', 'cash', 'shares', 3_000_000);
        $original = $this->postEntry('2026-12-06', 'fees:001', 'cash', 'fees', 50_000);

        $request = $this->reversals->request($this->society, $this->treasurer, ' FEES:001 ', CarbonImmutable::parse('2026-12-20'), 'Fee was not approved');
        $this->assertDomainError('A reversal request for this entry is already pending.',
            fn () => $this->reversals->request($this->society, $this->treasurer, 'fees:001', CarbonImmutable::parse('2026-12-20'), 'Duplicate'));
        $this->assertThrows(fn () => $this->reversals->review($this->society, $this->treasurer, $request, true, 'Self'), AuthorizationException::class);

        $reversal = $this->reversals->review($this->society, $this->president, $request, true, 'Committee decision 4');
        $this->assertNotNull($reversal);
        $this->assertDatabaseHas('journal_entries', ['id' => $reversal, 'reverses_journal_entry_id' => $original, 'source_reference' => 'reversal:'.$original, 'effective_on' => '2026-12-20']);
        $this->assertDatabaseHas('journal_lines', ['journal_entry_id' => $reversal, 'ledger_account_id' => $this->accounts['fees'], 'side' => 'debit', 'amount_paisa' => 50_000]);
        $this->assertDatabaseHas('journal_lines', ['journal_entry_id' => $reversal, 'ledger_account_id' => $this->accounts['cash'], 'side' => 'credit', 'amount_paisa' => 50_000]);
        $this->assertDatabaseHas('journal_lines', ['journal_entry_id' => $original, 'ledger_account_id' => $this->accounts['fees'], 'side' => 'credit', 'amount_paisa' => 50_000]);
        $this->assertDatabaseHas('journal_reversal_requests', ['id' => $request, 'approved' => true, 'reviewed_by' => $this->president->id, 'reversal_entry_id' => $reversal]);

        $this->assertSame('3000000', $this->balance('cash'));
        $this->assertSame('0', $this->balance('fees'));
        $report = app(SocietyProfitLoss::class)->calculate($this->society, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));
        $this->assertSame('0', $report['net']);
        $this->assertSame(0, (int) DB::table('journal_lines')->selectRaw("SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END) as net")->value('net'));

        $this->assertDomainError('This entry has already been reversed.',
            fn () => $this->reversals->request($this->society, $this->treasurer, 'fees:001', CarbonImmutable::parse('2026-12-20'), 'Again'));
        $this->assertDomainError('A reversal entry cannot itself be reversed. Post a new entry instead.',
            fn () => $this->reversals->request($this->society, $this->treasurer, 'reversal:'.$original, CarbonImmutable::parse('2026-12-20'), 'Undo'));
        $this->assertDomainError('A reversal must target an original entry in this society.',
            fn () => $this->poster->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-20'), 'manual:double',
                [['ledger_account_id' => $this->accounts['fees'], 'side' => 'debit', 'amount_paisa' => 1], ['ledger_account_id' => $this->accounts['cash'], 'side' => 'credit', 'amount_paisa' => 1]],
                null, $reversal));
    }

    public function test_reversal_dates_periods_cash_and_reviewer_authority_are_enforced(): void
    {
        $this->postEntry('2026-11-10', 'shares:nov', 'cash', 'shares', 100_000);
        $this->postEntry('2026-12-02', 'office:dec', 'office', 'cash', 80_000);

        $this->assertDomainError('A reversal cannot be dated before the original entry.',
            fn () => $this->reversals->request($this->society, $this->treasurer, 'office:dec', CarbonImmutable::parse('2026-12-01'), 'Early'));
        $this->assertDomainError('A reversal cannot be dated in the future.',
            fn () => $this->reversals->request($this->society, $this->treasurer, 'office:dec', CarbonImmutable::parse('2026-12-21'), 'Late'));
        $this->assertDomainError('The journal entry was not found.',
            fn () => $this->reversals->request($this->society, $this->treasurer, 'missing', CarbonImmutable::parse('2026-12-20'), 'Missing'));

        // Reversing the November share receipt would leave December spending without cash.
        $shares = $this->reversals->request($this->society, $this->treasurer, 'shares:nov', CarbonImmutable::parse('2026-12-20'), 'Duplicate receipt');
        $this->assertDomainError('The posting would create a negative cash balance.',
            fn () => $this->reversals->review($this->society, $this->president, $shares, true, 'Approved'));
        $this->assertDatabaseHas('journal_reversal_requests', ['id' => $shares, 'reviewed_at' => null]);

        $office = $this->reversals->request($this->society, $this->treasurer, 'office:dec', CarbonImmutable::parse('2026-12-20'), 'Wrong account');
        DB::table('accounting_periods')->where('month_start', '2026-12-01')->update(['status' => 'review']);
        $this->assertDomainError('An open accounting period is required.',
            fn () => $this->reversals->review($this->society, $this->president, $office, true, 'Approved'));
        $this->assertDatabaseCount('journal_entries', 2);

        $limited = User::factory()->create();
        $role = Role::query()->create(['code' => 'auditor-test', 'name' => 'Limited reviewer']);
        $role->permissions()->attach(Permission::query()->where('code', ReverseJournal::REVIEW)->firstOrFail());
        $limited->roles()->attach($role);
        $this->assertThrows(fn () => $this->reversals->review($this->society, $limited, $office, true, 'Approve'), AuthorizationException::class);
        $this->assertNull($this->reversals->review($this->society, $limited, $office, false, 'Keep the original'));
        $this->assertDatabaseHas('journal_reversal_requests', ['id' => $office, 'approved' => false, 'reversal_entry_id' => null]);
    }

    public function test_staff_page_shows_entry_lines_and_routes_enforce_permissions(): void
    {
        $this->postEntry('2026-12-05', 'shares:001', 'cash', 'shares', 250_050);
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('journal-reversals.index'))->assertForbidden();

        $this->actingAs($this->treasurer)->get(route('journal-reversals.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('accounting/reversals')->where('recent.0.reference', 'shares:001'));
        $this->post(route('journal-reversals.store'), ['reference' => 'nope', 'date' => '2026-12-20', 'reason' => 'x'])
            ->assertSessionHasErrors(['reference' => __('journal-reversals.errors.not_found')]);
        $this->post(route('journal-reversals.store'), ['reference' => 'shares:001', 'date' => '2026-12-20', 'reason' => 'Entered twice'])
            ->assertRedirect(route('journal-reversals.index'));
        $id = (int) DB::table('journal_reversal_requests')->value('id');
        $this->get(route('journal-reversals.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.data.0.canReview', false)
            ->where('requests.data.0.lines.0.side', 'debit')
            ->where('requests.data.0.lines.0.amount', '250050'));
        $this->post(route('journal-reversals.review', $id), ['approved' => '1', 'decision' => 'Self'])->assertForbidden();

        $this->actingAs($this->president)->post(route('journal-reversals.review', $id), ['approved' => '1', 'decision' => 'Verified'])
            ->assertRedirect(route('journal-reversals.index'));
        $this->assertDatabaseHas('journal_entries', ['reverses_journal_entry_id' => DB::table('journal_entries')->where('source_reference', 'shares:001')->value('id')]);
    }

    private function postEntry(string $date, string $reference, string $debit, string $credit, int $amount): int
    {
        return $this->poster->handle($this->society, $this->treasurer, CarbonImmutable::parse($date), $reference, [
            ['ledger_account_id' => $this->accounts[$debit], 'side' => 'debit', 'amount_paisa' => $amount],
            ['ledger_account_id' => $this->accounts[$credit], 'side' => 'credit', 'amount_paisa' => $amount],
        ]);
    }

    private function balance(string $account): string
    {
        return (string) (int) DB::table('journal_lines')->where('ledger_account_id', $this->accounts[$account])
            ->selectRaw("SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END) as net")->value('net');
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
