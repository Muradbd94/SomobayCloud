<?php

namespace Tests\Feature;

use App\Actions\Dividends;
use App\Actions\FinancialPosition;
use App\Actions\PostJournal;
use App\Actions\ProfitAppropriation;
use App\Actions\SocietyProfitLoss;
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
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DividendTest extends TestCase
{
    use RefreshDatabase;

    public function test_declared_dividend_converted_to_shares_creates_no_cash_or_profit(): void
    {
        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $society = Society::query()->sole();
        [$treasurer, $president] = [User::factory()->create(), User::factory()->create()];
        $grants = Permission::query()->whereIn('code', [Dividends::REQUEST, Dividends::REVIEW, PostJournal::PERMISSION])->pluck('id');
        foreach ([[$treasurer, 'treasurer'], [$president, 'president']] as [$user, $code]) {
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
        }
        DB::table('accounting_periods')->insert(['society_id' => $society->id, 'month_start' => '2026-12-01']);
        $account = fn (string $code, string $type, bool $cash = false): int => DB::table('ledger_accounts')->insertGetId(
            ['society_id' => $society->id, 'code' => $code, 'name' => $code, 'type' => $type, 'enforce_nonnegative_balance' => $cash]);
        [$cash, $shares, $retained, $payable] = [$account('1100', 'asset', true), $account('3100', 'equity'), $account('3300', 'equity'), $account('2500', 'liability')];
        $poster = app(PostJournal::class);
        $opening = $poster->handle($society, $treasurer, CarbonImmutable::parse('2026-12-01'), 'opening:shares', [
            ['ledger_account_id' => $cash, 'side' => 'debit', 'amount_paisa' => 3_000_000],
            ['ledger_account_id' => $shares, 'side' => 'credit', 'amount_paisa' => 3_000_000],
        ]);
        $poster->handle($society, $treasurer, CarbonImmutable::parse('2026-12-01'), 'opening:retained', [
            ['ledger_account_id' => $cash, 'side' => 'debit', 'amount_paisa' => 1_000_000],
            ['ledger_account_id' => $retained, 'side' => 'credit', 'amount_paisa' => 1_000_000],
        ]);
        $members = [];
        foreach ([1_000_000, 2_000_000] as $i => $amount) {
            $application = DB::table('membership_applications')->insertGetId([
                'society_id' => $society->id, 'submitted_by' => $president->id, 'name_bn' => 'সদস্য '.$i, 'mobile' => '0171100000'.$i,
                'date_of_birth' => '1990-01-01', 'national_id' => 'x', 'national_id_digest' => hash('sha256', (string) $i), 'status' => 'approved',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $members[$i] = Member::query()->forceCreate(['society_id' => $society->id, 'membership_application_id' => $application, 'member_number' => 'KPS-'.$application, 'status' => 'active']);
            DB::table('share_transactions')->insert(['society_id' => $society->id, 'member_id' => $members[$i]->id, 'kind' => 'subscription',
                'units' => null, 'unit_paisa' => null, 'amount_paisa' => $amount, 'ledger_account_id' => $shares, 'journal_entry_id' => $opening,
                'effective_on' => '2026-12-01', 'created_at' => now()]);
        }
        $dividends = app(Dividends::class);
        $balance = fn (int $id): int => (int) DB::table('journal_lines')->where('ledger_account_id', $id)
            ->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net');

        $tooLarge = $dividends->declare($society, $treasurer, CarbonImmutable::parse('2026-12-15'), 1_000_001, $retained, $payable, 'AGM 2026');
        $this->assertThrows(fn () => $dividends->reviewDeclaration($society, $president, $tooLarge, true, 'Approve'), DomainException::class);
        $dividends->reviewDeclaration($society, $president, $tooLarge, false, 'Exceeds retained earnings');

        // Acceptance scenario 11: a 10,000 dividend declared and then converted to shares.
        $declaration = $dividends->declare($society, $treasurer, CarbonImmutable::parse('2026-12-15'), 1_000_000, $retained, $payable, 'AGM 2026 resolution 4');
        $this->assertThrows(fn () => $dividends->reviewDeclaration($society, $treasurer, $declaration, true, 'Self'), AuthorizationException::class);
        $dividends->reviewDeclaration($society, $president, $declaration, true, 'Approved');
        $this->assertSame([333_333, 666_667], DB::table('dividend_allocations')->orderBy('member_id')->pluck('amount_paisa')->map(fn ($v): int => (int) $v)->all());
        $this->assertSame(0, $balance($retained));
        $this->assertSame(-1_000_000, $balance($payable));

        $settlement = $dividends->requestSettlement($society, $treasurer, $declaration, 'convert', $shares, 'Members consented at AGM');
        $this->assertThrows(fn () => $dividends->requestSettlement($society, $treasurer, $declaration, 'pay', $cash, 'Duplicate'), DomainException::class);
        $dividends->reviewSettlement($society, $president, $settlement, true, 'Converted');

        $this->assertSame(0, $balance($payable));
        $this->assertSame(-4_000_000, $balance($shares));
        $this->assertSame(4_000_000, $balance($cash));
        $this->assertSame('0', app(SocietyProfitLoss::class)->calculate($society, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-20'))['net']);
        $this->assertSame(-$balance($shares), (int) DB::table('share_transactions')->whereNull('reversal_journal_entry_id')->sum('amount_paisa'));
        $this->assertSame(666_667, (int) DB::table('share_transactions')->where('member_id', $members[1]->id)->where('kind', 'dividend_conversion')->value('amount_paisa'));
        $this->assertThrows(fn () => $dividends->requestSettlement($society, $treasurer, $declaration, 'pay', $cash, 'Again')
            && $dividends->reviewSettlement($society, $president, (int) DB::table('dividend_settlements')->max('id'), true, 'Again'), DomainException::class);

        $this->actingAs($treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])->get(route('dividends.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('finance/dividends')
                ->where('declarations.0.unsettled', '0')->where('declarations.0.settlements.0.kind', 'convert')->where('declarations.0.members', 2));
        $this->actingAs(User::factory()->create())->get(route('dividends.index'))->assertForbidden();
    }

    public function test_appropriation_moves_retained_earnings_to_a_reserve_without_changing_equity(): void
    {
        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $society = Society::query()->sole();
        [$treasurer, $president] = [User::factory()->create(), User::factory()->create()];
        $grants = Permission::query()->whereIn('code', [ProfitAppropriation::REQUEST, ProfitAppropriation::REVIEW, PostJournal::PERMISSION])->pluck('id');
        foreach ([[$treasurer, 'treasurer'], [$president, 'president']] as [$user, $code]) {
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
        }
        DB::table('accounting_periods')->insert(['society_id' => $society->id, 'month_start' => '2026-12-01']);
        $account = fn (string $code, string $type, bool $cash = false): int => DB::table('ledger_accounts')->insertGetId(
            ['society_id' => $society->id, 'code' => $code, 'name' => $code, 'type' => $type, 'enforce_nonnegative_balance' => $cash]);
        [$cash, $retained, $reserve, $income] = [$account('1100', 'asset', true), $account('3300', 'equity'), $account('3400', 'equity'), $account('4200', 'income')];
        app(PostJournal::class)->handle($society, $treasurer, CarbonImmutable::parse('2026-12-01'), 'opening:retained', [
            ['ledger_account_id' => $cash, 'side' => 'debit', 'amount_paisa' => 1_000_000],
            ['ledger_account_id' => $retained, 'side' => 'credit', 'amount_paisa' => 1_000_000],
        ]);
        $appropriations = app(ProfitAppropriation::class);
        $date = CarbonImmutable::parse('2026-12-20');
        $this->assertThrows(fn () => $appropriations->request($society, $treasurer, $date, $retained, $income, 100, '15%', 'AGM'), DomainException::class);
        $tooLarge = $appropriations->request($society, $treasurer, $date, $retained, $reserve, 1_000_001, '100%', 'AGM');
        $this->assertThrows(fn () => $appropriations->review($society, $president, $tooLarge, true, 'Approve'), DomainException::class);
        $id = $appropriations->request($society, $treasurer, $date, $retained, $reserve, 200_000, 'Statutory reserve at the approved 20%', 'AGM 2026 resolution 3');
        $this->assertThrows(fn () => $appropriations->review($society, $treasurer, $id, true, 'Self'), AuthorizationException::class);
        $appropriations->review($society, $president, $id, true, 'Approved');

        $sheet = app(FinancialPosition::class)->balanceSheet($society, $date);
        $this->assertSame(1_000_000, $sheet['totals']['equity']);
        $this->assertTrue($sheet['balanced']);
        $this->assertSame([800_000, 200_000], [collect($sheet['equity'])->firstWhere('code', '3300')['amount'], collect($sheet['equity'])->firstWhere('code', '3400')['amount']]);
        $this->actingAs($treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])->get(route('dividends.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('appropriations.0.approved', true)->where('appropriations.1.approved', null));
    }
}
