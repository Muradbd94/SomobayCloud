<?php

namespace Database\Seeders;

use App\Actions\CollectContribution;
use App\Actions\CollectorCash;
use App\Actions\ContributionAccounts;
use App\Actions\FinanceVouchers;
use App\Actions\GenerateContributionObligations;
use App\Actions\ManageLedgerChart;
use App\Actions\PostJournal;
use App\Actions\ReverseReceipt;
use App\Enums\LiveActivity;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fictional demonstration data: 30 members, six months of contributions (full, partial, advance and overdue),
 * three projects with tagged income and expenses, and a reversal. Everything is posted through the real
 * workflows so every journal balances. Never run in production; run with:
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    /** @var array<string, string> */
    public array $credentials = [];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('The demo seeder requires a local or testing environment.');
        }

        DB::transaction(function (): void {
            $this->seedSociety();
            $this->call(DemoPortalSeeder::class);
        });

        if ($this->command !== null) {
            $this->command->warn('Fictional demo data created. Demo staff passwords (shown once, change after sign-in):');
            foreach ($this->credentials as $email => $password) {
                $this->command->line("  {$email}  {$password}");
            }
        }
    }

    private function seedSociety(): void
    {
        $this->call(DatabaseSeeder::class);
        $society = Society::query()->where('code', 'kalinagar')->lockForUpdate()->firstOrFail();
        if (DB::table('members')->where('society_id', $society->id)->exists() || DB::table('journal_entries')->where('society_id', $society->id)->exists()) {
            throw new RuntimeException('The demo seeder needs an empty society. Use a fresh local database.');
        }

        $today = now()->toImmutable()->startOfDay();
        $first = $today->startOfMonth()->subMonths(5);
        [$treasurer, $president] = [$this->staff('demo.treasurer@example.test', 'ডেমো কোষাধ্যক্ষ', 'treasurer'), $this->staff('demo.president@example.test', 'ডেমো সভাপতি', 'president')];

        $society->forceFill([
            'registration_number' => 'DEMO-ONLY-0000', 'registration_evidence_path' => 'demo/not-a-real-certificate.pdf',
            'registration_verified_by' => $president->id, 'registration_verified_at' => now(),
        ])->save();
        foreach ([LiveActivity::Collection, LiveActivity::Investment] as $activity) {
            $society->authorizations()->forceCreate(['activity' => $activity, 'evidence_path' => 'demo/not-real.pdf', 'verified_at' => now(), 'verified_by' => $president->id]);
        }

        $chart = app(ManageLedgerChart::class);
        $chart->review($society, $president, $chart->propose($society, $treasurer, $chart->starterItems($society), 'Demo starter chart'), true, 'Demo approval');
        $account = fn (string $code): int => (int) DB::table('ledger_accounts')->where('society_id', $society->id)->where('code', $code)->value('id');
        for ($month = $first; $month->lessThanOrEqualTo($today); $month = $month->addMonth()) {
            DB::table('accounting_periods')->insert(['society_id' => $society->id, 'month_start' => $month->toDateString()]);
        }

        $settings = app(ContributionAccounts::class);
        $settings->decide($society, $president, $settings->propose($society, $treasurer, $first, $account('3100'), $account('2100'), $account('2200'), 'Demo policy'), true, 'Demo approval');
        $society->contributionPolicies()->forceCreate([
            'effective_from' => $first->toDateString(), 'monthly_amount_paisa' => 100_000, 'due_day' => 10, 'share_basis_points' => 5_000,
            'share_unit_paisa' => 50_000, 'approval_reference' => 'Demo policy (fictional)', 'submitted_by' => $treasurer->id,
            'approved_by' => $president->id, 'approved_at' => now(),
        ]);

        $members = [];
        $memberRole = Role::query()->where('code', 'member')->firstOrFail();
        foreach (range(1, 30) as $i) {
            $application = DB::table('membership_applications')->insertGetId([
                'society_id' => $society->id, 'submitted_by' => $treasurer->id, 'name_bn' => 'ডেমো সদস্য '.$i, 'name_en' => 'Demo Member '.$i,
                'mobile' => sprintf('0170000%04d', $i), 'date_of_birth' => '1990-01-01', 'national_id' => encrypt('DEMO-'.$i),
                'national_id_digest' => hash('sha256', 'demo-member-'.$i), 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $members[$i] = Member::query()->forceCreate([
                'society_id' => $society->id, 'membership_application_id' => $application, 'member_number' => 'KPS-'.$application,
                'status' => 'active', 'contribution_start_month' => $first->toDateString(),
            ]);
            $user = User::query()->forceCreate([
                'name' => 'Demo Member '.$i,
                'email' => sprintf('demo.member%02d@example.test', $i),
                'email_verified_at' => now(),
                'member_number' => $members[$i]->member_number,
                'password' => Hash::make(Str::password(32)),
            ]);
            $user->roles()->attach($memberRole);
        }

        $generator = app(GenerateContributionObligations::class);
        $collector = app(CollectContribution::class);
        $collect = fn (Member $member, CarbonImmutable $date, int $amount, string $method = 'cash') => $collector->collect(
            $society, $treasurer, $member, $date, $account($method === 'cash' ? '1110' : '1300'), $method, $method === 'cash' ? null : 'DEMO-'.Str::upper(Str::random(8)),
            $amount, (string) Str::uuid());
        for ($month = $first; $month->lessThanOrEqualTo($today); $month = $month->addMonth()) {
            $generator->forMonth($society, $month);
            $payDay = $month->addDays(4)->min($today);
            foreach ($members as $i => $member) {
                match (true) {
                    $i <= 20 => $collect($member, $payDay, 100_000, $i % 4 === 0 ? 'bkash' : 'cash'),
                    $i <= 24 => $collect($member, $payDay, 60_000),
                    $i <= 26 && $month->equalTo($first) => $collect($member, $payDay, 300_000),
                    default => null,
                };
            }
        }

        // A mistaken receipt, then reversed through review.
        $wrong = $collect(reset($members), $today, 50_000);
        $reversals = app(ReverseReceipt::class);
        $reversals->review($society, $president, $reversals->request($society, $treasurer, $wrong['receipt_id'], $today, 'Demo: entered twice'), true, 'Demo approval');

        $cash = app(CollectorCash::class);
        $held = $cash->unsettled($society, $treasurer->id, $account('1110'), $today);
        if ($held > 0) {
            $handover = $cash->submit($society, $treasurer, $account('1110'), $account('1100'), $held, $today, 'Demo handover');
            $cash->confirm($society, $president, $handover, true, 'Demo count');
        }

        $vouchers = app(FinanceVouchers::class);
        $post = function (string $kind, string $counter, string $cashCode, int $amount, string $text, ?int $project, CarbonImmutable $date) use ($vouchers, $society, $treasurer, $president, $account): void {
            $id = $vouchers->submit($society, $treasurer, $kind, $date, $account($counter), $account($cashCode), $amount, $text, null, null, $project);
            $vouchers->review($society, $president, $id, true, 'Demo approval');
        };
        $post('contra', '1200', '1100', 1_000_000, 'Demo: deposit to bank', null, $today);
        $projects = [];
        foreach (['ডেমো মৎস্য খামার', 'ডেমো কৃষি পণ্য ব্যবসা', 'ডেমো যন্ত্রপাতি ভাড়া'] as $name) {
            $projects[] = DB::table('investment_projects')->insertGetId(['society_id' => $society->id, 'name' => $name, 'registered_by' => $president->id, 'registered_at' => now()]);
        }
        foreach ($projects as $index => $project) {
            $post('payment', '5600', '1100', 150_000 * ($index + 1), 'Demo: project operating cost', $project, $today);
            $post('receipt', '4300', '1100', 250_000 * ($index + 1), 'Demo: project sales', $project, $today);
        }
        $post('payment', '5200', '1100', 80_000, 'Demo: office rent', null, $today);
    }

    private function staff(string $email, string $name, string $role): User
    {
        $password = Str::password(16);
        $user = User::query()->forceCreate(['name' => $name, 'email' => $email, 'password' => Hash::make($password), 'email_verified_at' => now()]);
        $this->credentials[$email] = $password;
        $model = Role::query()->where('code', $role)->firstOrFail();
        $model->permissions()->syncWithoutDetaching(Permission::query()->whereIn('code', [
            PostJournal::PERMISSION, ManageLedgerChart::PROPOSE, ManageLedgerChart::REVIEW, ContributionAccounts::PROPOSE, ContributionAccounts::REVIEW,
            CollectContribution::PERMISSION, ReverseReceipt::REQUEST, ReverseReceipt::REVIEW, CollectorCash::SUBMIT, CollectorCash::CONFIRM,
            CollectorCash::VIEW_ALL, FinanceVouchers::SUBMIT, FinanceVouchers::REVIEW,
        ])->pluck('id'));
        $user->roles()->attach($model);

        return $user;
    }
}
