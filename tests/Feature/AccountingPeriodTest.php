<?php

namespace Tests\Feature;

use App\Actions\ManageAccountingPeriods;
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
use Tests\TestCase;

class AccountingPeriodTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $treasurer;

    private User $president;

    private ManageAccountingPeriods $periods;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00'));
        $this->society = Society::query()->sole();
        $this->periods = app(ManageAccountingPeriods::class);
        $grants = Permission::query()->whereIn('code', [
            ManageAccountingPeriods::MANAGE, ManageAccountingPeriods::REOPEN, PostJournal::PERMISSION,
        ])->pluck('id');
        foreach (['treasurer', 'president'] as $code) {
            $user = User::factory()->create();
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
            $this->{$code} = $user;
        }
    }

    public function test_periods_close_and_lock_in_order_with_independent_confirmation(): void
    {
        $october = $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-10-01'));
        $november = $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-11-01'));
        $december = $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'));

        $this->assertDomainError('Future accounting periods cannot be opened.',
            fn () => $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2027-01-01')));
        $this->assertDomainError('This accounting period already exists.',
            fn () => $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-20')));

        $this->periods->transition($this->society, $this->treasurer, $november, 'review');
        $this->assertDomainError('Earlier periods must be closed first.',
            fn () => $this->periods->transition($this->society, $this->president, $november, 'closed'));

        $this->periods->transition($this->society, $this->treasurer, $october, 'review');
        try {
            $this->periods->transition($this->society, $this->treasurer, $october, 'closed');
            $this->fail('The reviewer submitter closed the period alone.');
        } catch (AuthorizationException) {
        }
        $this->periods->transition($this->society, $this->president, $october, 'closed', 'Reviewed trial balance');
        $this->periods->transition($this->society, $this->president, $november, 'closed');

        $this->periods->transition($this->society, $this->treasurer, $december, 'review');
        $this->assertDomainError('A period can be closed only after its last day.',
            fn () => $this->periods->transition($this->society, $this->president, $december, 'closed'));
        $this->periods->transition($this->society, $this->treasurer, $december, 'returned');

        $this->assertDomainError('Earlier periods must be locked first.',
            fn () => $this->periods->transition($this->society, $this->treasurer, $november, 'locked'));
        $this->assertThrows(fn () => $this->periods->transition($this->society, $this->president, $october, 'locked'), AuthorizationException::class);
        $this->periods->transition($this->society, $this->treasurer, $october, 'locked');
        $this->assertDomainError('This period cannot make that change from its current status.',
            fn () => $this->periods->transition($this->society, $this->treasurer, $october, 'review'));

        $this->assertDomainError('A period cannot be opened before a closed period.',
            fn () => $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-09-01')));

        $this->assertSame(['locked', 'closed', 'open'], DB::table('accounting_periods')->orderBy('month_start')->pluck('status')->all());
        $this->assertSame(
            ['opened', 'review', 'closed', 'locked'],
            DB::table('accounting_period_events')->where('accounting_period_id', $october)->orderBy('id')->pluck('action')->all(),
        );
        $this->assertDatabaseHas('accounting_period_events', [
            'accounting_period_id' => $october, 'action' => 'closed', 'actor_id' => $this->president->id, 'reason' => 'Reviewed trial balance',
        ]);
    }

    public function test_reopen_requires_an_independent_decision_and_reenables_posting(): void
    {
        $november = $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-11-01'));
        $december = $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-01'));
        $this->periods->transition($this->society, $this->treasurer, $november, 'review');
        $this->periods->transition($this->society, $this->president, $november, 'closed');
        [$cash, $equity] = $this->accounts();
        $poster = app(PostJournal::class);
        $lines = [
            ['ledger_account_id' => $cash, 'side' => 'debit', 'amount_paisa' => 100_000],
            ['ledger_account_id' => $equity, 'side' => 'credit', 'amount_paisa' => 100_000],
        ];
        $this->assertDomainError('An open accounting period is required.',
            fn () => $poster->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-11-20'), 'late:001', $lines));
        $poster->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-12-02'), 'current:001', $lines);

        $this->periods->requestReopen($this->society, $this->treasurer, $november, 'Missed bank deposit');
        $this->assertDomainError('This period cannot make that change from its current status.',
            fn () => $this->periods->transition($this->society, $this->president, $november, 'locked'));
        $this->assertThrows(fn () => $this->periods->decideReopen($this->society, $this->treasurer, $november, true, 'Self approval'), AuthorizationException::class);

        $this->periods->decideReopen($this->society, $this->president, $november, false, 'Use a December adjustment');
        $this->assertDatabaseHas('accounting_periods', ['id' => $november, 'status' => 'closed', 'reopen_requested_at' => null]);

        $this->periods->requestReopen($this->society, $this->treasurer, $november, 'Auditor requested correction');
        $this->periods->decideReopen($this->society, $this->president, $november, true, 'Committee resolution 12');
        $this->assertDatabaseHas('accounting_periods', ['id' => $november, 'status' => 'open']);
        $poster->handle($this->society, $this->treasurer, CarbonImmutable::parse('2026-11-20'), 'late:001', $lines);

        $this->assertSame(
            ['opened', 'review', 'closed', 'reopen_requested', 'reopen_rejected', 'reopen_requested', 'reopen_approved'],
            DB::table('accounting_period_events')->where('accounting_period_id', $november)->orderBy('id')->pluck('action')->all(),
        );
        $this->assertSame('open', DB::table('accounting_periods')->where('id', $december)->value('status'));
    }

    public function test_later_closed_periods_block_reopening_an_earlier_period(): void
    {
        $october = $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-10-01'));
        $november = $this->periods->open($this->society, $this->treasurer, CarbonImmutable::parse('2026-11-01'));
        foreach ([$october, $november] as $period) {
            $this->periods->transition($this->society, $this->treasurer, $period, 'review');
            $this->periods->transition($this->society, $this->president, $period, 'closed');
        }

        $this->assertDomainError('Later closed periods must be reopened first.',
            fn () => $this->periods->requestReopen($this->society, $this->treasurer, $october, 'Correction'));
    }

    public function test_staff_page_and_routes_enforce_permissions_and_bilingual_errors(): void
    {
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('accounting-periods.index'))->assertForbidden();
        $this->post(route('accounting-periods.store'), ['month' => '2026-12'])->assertForbidden();

        $this->actingAs($this->treasurer)->post(route('accounting-periods.store'), ['month' => 'à§¨à§¦à§¨à§¬-à§§à§¨'])
            ->assertSessionHasErrors('month');
        $this->post(route('accounting-periods.store'), ['month' => '2026-11'])->assertRedirect(route('accounting-periods.index'));
        $this->post(route('accounting-periods.store'), ['month' => '2027-01'])
            ->assertSessionHasErrors(['month' => __('accounting-periods.errors.future')]);
        $period = (int) DB::table('accounting_periods')->value('id');

        $this->post(route('accounting-periods.transition', $period), ['action' => 'review'])->assertRedirect();
        $this->get(route('accounting-periods.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('accounting/periods')
            ->where('periods.data.0.status', 'review')
            ->where('periods.data.0.actions', ['returned'])
            ->where('periods.data.0.history.1.action', 'review'));

        $this->actingAs($this->president)->get(route('accounting-periods.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('periods.data.0.actions', ['returned', 'closed']));
        $this->post(route('accounting-periods.transition', $period), ['action' => 'closed'])->assertRedirect();
        $this->post(route('accounting-periods.reopen', $period), ['reason' => 'Correction'])->assertRedirect();
        $this->post(route('accounting-periods.reopen-decision', $period), ['approved' => '1', 'reason' => 'Self'])->assertForbidden();
        $this->assertDatabaseHas('accounting_periods', ['id' => $period, 'status' => 'closed']);
    }

    /** @return array{int, int} */
    private function accounts(): array
    {
        return [
            DB::table('ledger_accounts')->insertGetId([
                'society_id' => $this->society->id, 'code' => 'cash', 'name' => 'Cash', 'type' => 'asset', 'enforce_nonnegative_balance' => true,
            ]),
            DB::table('ledger_accounts')->insertGetId([
                'society_id' => $this->society->id, 'code' => 'shares', 'name' => 'Share capital', 'type' => 'equity',
            ]),
        ];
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
