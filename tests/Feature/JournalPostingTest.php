<?php

namespace Tests\Feature;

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
use InvalidArgumentException;
use Tests\TestCase;

class JournalPostingTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $treasurer;

    private int $cash;

    private int $equity;

    private CarbonImmutable $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->society = Society::query()->sole();
        $this->treasurer = User::factory()->create();
        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', PostJournal::PERMISSION)->firstOrFail());
        $this->treasurer->roles()->attach($role);
        $this->date = CarbonImmutable::parse('2026-12-10');

        DB::table('accounting_periods')->insert([
            'society_id' => $this->society->id,
            'month_start' => '2026-12-01',
        ]);
        $this->cash = DB::table('ledger_accounts')->insertGetId([
            'society_id' => $this->society->id, 'code' => 'cash', 'name' => 'Cash',
            'type' => 'asset', 'enforce_nonnegative_balance' => true,
        ]);
        $this->equity = DB::table('ledger_accounts')->insertGetId([
            'society_id' => $this->society->id, 'code' => 'shares', 'name' => 'Share capital', 'type' => 'equity',
        ]);
    }

    public function test_balanced_paisa_posting_is_atomic_and_retries_are_idempotent(): void
    {
        $poster = app(PostJournal::class);
        $lines = $this->lines(18_000_000);
        $id = $poster->handle($this->society, $this->treasurer, $this->date, 'opening:001', $lines);
        $this->assertSame($id, $poster->handle($this->society, $this->treasurer, $this->date, 'opening:001', array_reverse($lines)));
        $this->assertDatabaseCount('journal_entries', 1);
        $this->assertDatabaseCount('journal_lines', 2);
        $this->assertDatabaseHas('journal_lines', [
            'ledger_account_id' => $this->cash, 'side' => 'debit', 'amount_paisa' => 18_000_000,
        ]);

        $this->expectException(DomainException::class);
        $poster->handle($this->society, $this->treasurer, $this->date, 'opening:001', $this->lines(100));
    }

    public function test_missing_permission_and_locked_period_prevent_new_postings(): void
    {
        $poster = app(PostJournal::class);
        try {
            $poster->handle($this->society, User::factory()->create(), $this->date, 'unauthorized', $this->lines(100));
            $this->fail('A posting without permission was accepted.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('journal_entries', 0);
        }

        DB::table('accounting_periods')->update(['status' => 'locked']);
        $this->expectException(DomainException::class);
        $poster->handle($this->society, $this->treasurer, $this->date, 'locked', $this->lines(100));
    }

    public function test_backdated_credit_cannot_create_a_negative_cash_balance(): void
    {
        $poster = app(PostJournal::class);
        $poster->handle($this->society, $this->treasurer, $this->date, 'opening', $this->lines(100_000));
        try {
            $poster->handle($this->society, $this->treasurer, $this->date->subDay(), 'outflow', $this->lines(20_000, outflow: true));
            $this->fail('A backdated posting that overdraws cash was accepted.');
        } catch (DomainException) {
            $this->assertDatabaseCount('journal_entries', 1);
            $this->assertDatabaseCount('journal_lines', 2);
        }
        $poster->handle($this->society, $this->treasurer, $this->date->addDay(), 'outflow', $this->lines(20_000, outflow: true));
        $this->assertDatabaseCount('journal_entries', 2);
    }

    public function test_unbalanced_posting_writes_no_entries_or_lines(): void
    {
        $lines = $this->lines(100);
        $lines[1]['amount_paisa'] = 99;
        try {
            app(PostJournal::class)->handle($this->society, $this->treasurer, $this->date, 'unbalanced', $lines);
            $this->fail('An unbalanced entry was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('journal_entries', 0);
            $this->assertDatabaseCount('journal_lines', 0);
        }
    }

    private function lines(int $amount, bool $outflow = false): array
    {
        return [
            ['ledger_account_id' => $this->cash, 'side' => $outflow ? 'credit' : 'debit', 'amount_paisa' => $amount],
            ['ledger_account_id' => $this->equity, 'side' => $outflow ? 'debit' : 'credit', 'amount_paisa' => $amount],
        ];
    }
}
