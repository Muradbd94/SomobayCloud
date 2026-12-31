<?php

namespace Tests\Feature;

use App\Actions\FinancialPosition;
use App\Actions\ProjectResults;
use App\Models\Society;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_balanced_and_reconciles(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $this->seed(DemoSeeder::class);
        $society = Society::query()->sole();
        $today = CarbonImmutable::parse('2026-12-20');

        $this->assertSame(30, DB::table('members')->count());
        $this->assertSame(180, DB::table('contribution_obligations')->count());
        $this->assertSame(3, DB::table('investment_projects')->count());
        $sheet = app(FinancialPosition::class)->balanceSheet($society, $today);
        $this->assertTrue($sheet['balanced']);
        [$debits, $credits] = app(FinancialPosition::class)->postedTotals($society, $today);
        $this->assertSame($debits, $credits);

        $balance = fn (string $code): int => (int) DB::table('journal_lines')->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('ledger_accounts.code', $code)->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net');
        $live = fn (string $table): int => (int) DB::table($table)->whereNull('reversal_journal_entry_id')->sum('amount_paisa');
        $this->assertSame(-$balance('3100'), $live('share_transactions'));
        $this->assertSame(-$balance('2100'), $live('savings_transactions'));
        $this->assertSame(-$balance('2200'), $live('member_advance_movements'));
        $this->assertGreaterThan(0, $live('member_advance_movements'));
        $this->assertSame(0, $balance('1110'));
        $this->assertSame(1, DB::table('receipts')->whereNotNull('reversal_journal_entry_id')->count());

        // Members 27-30 never paid, so every one of their past-due months is overdue.
        $unpaid = DB::table('contribution_obligations as o')->whereNotExists(fn ($q) => $q->from('contribution_allocations as a')
            ->whereColumn('a.contribution_obligation_id', 'o.id')->whereNull('a.reversal_journal_entry_id'))->count();
        $this->assertGreaterThanOrEqual(24, $unpaid);
        $nets = array_column(app(ProjectResults::class)->all($society, $today), 'net');
        sort($nets);
        $this->assertSame([100_000, 200_000, 300_000], $nets);

        $this->expectExceptionMessage('The demo seeder needs an empty society.');
        $this->seed(DemoSeeder::class);
    }
}
