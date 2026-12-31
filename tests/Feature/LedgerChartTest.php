<?php

namespace Tests\Feature;

use App\Actions\ManageLedgerChart;
use App\Actions\PostJournal;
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

class LedgerChartTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $treasurer;

    private User $president;

    private ManageLedgerChart $chart;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->society = Society::query()->sole();
        $this->chart = app(ManageLedgerChart::class);
        $grants = Permission::query()->whereIn('code', [ManageLedgerChart::PROPOSE, ManageLedgerChart::REVIEW, PostJournal::PERMISSION])->pluck('id');
        foreach (['treasurer', 'president'] as $code) {
            $user = User::factory()->create();
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
            $this->{$code} = $user;
        }
    }

    public function test_starter_chart_is_applied_only_after_independent_approval(): void
    {
        $items = $this->chart->starterItems($this->society);
        $this->assertCount(count(ManageLedgerChart::STARTER), $items);
        $proposal = $this->chart->propose($this->society, $this->treasurer, $items, 'Committee resolution 7');
        $this->assertDatabaseCount('ledger_accounts', 0);

        $this->assertThrows(fn () => $this->chart->review($this->society, $this->treasurer, $proposal, true, 'Self'), AuthorizationException::class);
        $this->chart->review($this->society, $this->president, $proposal, true, 'Reviewed against bylaws');

        $this->assertDatabaseCount('ledger_accounts', count(ManageLedgerChart::STARTER));
        $this->assertDatabaseHas('ledger_accounts', ['code' => '1100', 'name' => 'প্রধান নগদ', 'name_en' => 'Main cash', 'type' => 'asset', 'enforce_nonnegative_balance' => true]);
        $this->assertDatabaseHas('ledger_accounts', ['code' => '2200', 'type' => 'liability', 'enforce_nonnegative_balance' => false]);
        $this->assertDatabaseHas('ledger_accounts', ['code' => '3100', 'name_en' => 'Member share capital', 'type' => 'equity']);
        $this->assertSame(4, DB::table('ledger_accounts')->where('enforce_nonnegative_balance', true)->count());
        $this->assertSame([], $this->chart->starterItems($this->society));

        try {
            $this->chart->review($this->society, $this->president, $proposal, false, 'Again');
            $this->fail('A decided proposal was decided twice.');
        } catch (DomainException $error) {
            $this->assertSame('This chart proposal has already been decided.', $error->getMessage());
        }
    }

    public function test_changes_are_rechecked_at_approval_and_balances_protect_deactivation(): void
    {
        $this->assertThrows(fn () => $this->chart->propose($this->society, $this->treasurer, [
            ['action' => 'create', 'code' => '2100', 'type' => 'liability', 'name' => 'সঞ্চয়', 'enforce_nonnegative_balance' => true],
        ], 'Ref'), InvalidArgumentException::class);
        $this->assertThrows(fn () => $this->chart->propose($this->society, $this->treasurer, [
            ['action' => 'create', 'code' => '1100', 'type' => 'asset', 'name' => 'নগদ'],
            ['action' => 'create', 'code' => '1100', 'type' => 'asset', 'name' => 'নগদ ২'],
        ], 'Ref'), InvalidArgumentException::class);

        $first = $this->propose(['action' => 'create', 'code' => '1100', 'type' => 'asset', 'name' => 'নগদ', 'enforce_nonnegative_balance' => true]);
        $competing = $this->propose(['action' => 'create', 'code' => '1100', 'type' => 'asset', 'name' => 'অন্য নগদ']);
        $equity = $this->propose(['action' => 'create', 'code' => '3100', 'type' => 'equity', 'name' => 'শেয়ার মূলধন']);
        $office = $this->propose(['action' => 'create', 'code' => '5200', 'type' => 'expense', 'name' => 'অফিস']);
        foreach ([$first, $equity, $office] as $proposal) {
            $this->chart->review($this->society, $this->president, $proposal, true, 'Approved');
        }
        $this->assertDomainError('An account with this code already exists.',
            fn () => $this->chart->review($this->society, $this->president, $competing, true, 'Approved'));
        $this->assertDatabaseHas('ledger_chart_proposals', ['id' => $competing, 'reviewed_at' => null]);

        [$cash, $shares, $officeId] = array_map(fn (string $code): int => (int) DB::table('ledger_accounts')->where('code', $code)->value('id'), ['1100', '3100', '5200']);
        DB::table('accounting_periods')->insert(['society_id' => $this->society->id, 'month_start' => '2026-12-01']);
        app(PostJournal::class)->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-10'), 'shares:1', [
            ['ledger_account_id' => $cash, 'side' => 'debit', 'amount_paisa' => 100_000],
            ['ledger_account_id' => $shares, 'side' => 'credit', 'amount_paisa' => 100_000],
        ]);

        $this->assertDomainError('Only an account with a zero balance can be deactivated.',
            fn () => $this->propose(['action' => 'deactivate', 'ledger_account_id' => $cash]));
        $deactivate = $this->propose(['action' => 'deactivate', 'ledger_account_id' => $officeId]);
        $rename = $this->propose(['action' => 'rename', 'ledger_account_id' => $shares, 'name' => 'সদস্য শেয়ার মূলধন', 'name_en' => 'Member share capital']);
        $this->chart->review($this->society, $this->president, $deactivate, true, 'Unused');
        $this->chart->review($this->society, $this->president, $rename, true, 'Clearer name');
        $this->assertDatabaseHas('ledger_accounts', ['id' => $officeId, 'is_active' => false]);
        $this->assertDatabaseHas('ledger_accounts', ['id' => $shares, 'name' => 'সদস্য শেয়ার মূলধন', 'name_en' => 'Member share capital', 'type' => 'equity']);

        $this->assertDomainError('Every line requires an active account belonging to this society.',
            fn () => app(PostJournal::class)->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-11'), 'office:1', [
                ['ledger_account_id' => $officeId, 'side' => 'debit', 'amount_paisa' => 100],
                ['ledger_account_id' => $cash, 'side' => 'credit', 'amount_paisa' => 100],
            ]));
        $this->chart->review($this->society, $this->president, $this->propose(['action' => 'reactivate', 'ledger_account_id' => $officeId]), true, 'Needed again');
        $this->assertDatabaseHas('ledger_accounts', ['id' => $officeId, 'is_active' => true]);
    }

    public function test_staff_page_and_routes_enforce_permissions(): void
    {
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('ledger-chart.index'))->assertForbidden();
        $this->post(route('ledger-chart.store'), ['action' => 'starter', 'evidence' => 'Ref'])->assertForbidden();

        $this->actingAs($this->treasurer)->get(route('ledger-chart.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('accounting/chart')->where('starterCount', count(ManageLedgerChart::STARTER)));
        $this->post(route('ledger-chart.store'), ['action' => 'create', 'code' => '2100', 'type' => 'liability', 'nonnegative' => '1', 'name' => 'সঞ্চয়', 'evidence' => 'Ref'])
            ->assertSessionHasErrors(['nonnegative' => __('ledger-chart.errors.nonnegative')]);
        $this->post(route('ledger-chart.store'), ['action' => 'create', 'code' => '1100', 'type' => 'asset', 'nonnegative' => '1', 'name' => 'নগদ', 'evidence' => 'Ref'])
            ->assertRedirect(route('ledger-chart.index'));
        $this->post(route('ledger-chart.store'), ['action' => 'starter', 'evidence' => 'Starter'])->assertRedirect(route('ledger-chart.index'));
        $id = (int) DB::table('ledger_chart_proposals')->orderBy('id')->value('id');

        $this->get(route('ledger-chart.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('proposals.data.1.items.0.code', '1100')
            ->where('proposals.data.1.canReview', false));
        $this->post(route('ledger-chart.review', $id), ['approved' => '1', 'decision' => 'Self'])->assertForbidden();

        $this->actingAs($this->president)->post(route('ledger-chart.review', $id), ['approved' => '1', 'decision' => 'Approved'])
            ->assertRedirect(route('ledger-chart.index'));
        $this->get(route('ledger-chart.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('accounts.0.code', '1100')->where('accounts.0.nonnegative', true)->where('proposals.data.0.canReview', true));
    }

    /** @param array<string, mixed> $item */
    private function propose(array $item): int
    {
        return $this->chart->propose($this->society, $this->treasurer, [$item], 'Evidence');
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
