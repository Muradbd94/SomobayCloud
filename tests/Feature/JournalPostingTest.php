<?php

namespace Tests\Feature;

use App\Actions\FundingReconciliation;
use App\Actions\InvestmentDisbursement;
use App\Actions\InvestmentFundingControls;
use App\Actions\InvestmentFundingPolicy;
use App\Actions\InvestmentPrincipalMovement;
use App\Actions\PostJournal;
use App\Actions\ProjectResults;
use App\Actions\ReverseJournal;
use App\Actions\SocietyProfitLoss;
use App\Enums\LiveActivity;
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

    public function test_society_profit_and_loss_uses_only_posted_income_and_expense_in_the_selected_dates(): void
    {
        $profit = app(SocietyProfitLoss::class);
        $poster = app(PostJournal::class);
        $accounts = [];
        foreach (['income', 'expense', 'asset', 'liability'] as $type) {
            $accounts[$type] = DB::table('ledger_accounts')->insertGetId([
                'society_id' => $this->society->id, 'code' => $type, 'name' => $type, 'type' => $type,
            ]);
        }

        $poster->handle($this->society, $this->treasurer, $this->date, 'opening-shares', $this->lines(18_000_000));
        foreach ([
            ['savings', $this->cash, $accounts['liability'], 100_000],
            ['investment', $accounts['asset'], $this->cash, 10_000_000],
            ['principal-recovery', $this->cash, $accounts['asset'], 4_000_000],
            ['sales', $this->cash, $accounts['income'], 2_000_000],
            ['cost', $accounts['expense'], $this->cash, 500_000],
            ['income-adjustment', $accounts['income'], $this->cash, 1],
        ] as [$reference, $debit, $credit, $amount]) {
            $poster->handle($this->society, $this->treasurer, $this->date, $reference, [
                ['ledger_account_id' => $debit, 'side' => 'debit', 'amount_paisa' => $amount],
                ['ledger_account_id' => $credit, 'side' => 'credit', 'amount_paisa' => $amount],
            ]);
        }

        $poster->handle($this->society, $this->treasurer, $this->date->addDay(), 'impairment', [
            ['ledger_account_id' => $accounts['expense'], 'side' => 'debit', 'amount_paisa' => 1_000_000],
            ['ledger_account_id' => $accounts['asset'], 'side' => 'credit', 'amount_paisa' => 1_000_000],
        ]);
        $this->assertSame(
            ['revenue' => '1999999', 'expenses' => '500000', 'net' => '1499999', 'entries' => 3],
            $profit->calculate($this->society, $this->date, $this->date),
        );
        $this->assertSame('-1000000', $profit->calculate($this->society, $this->date->addDay(), $this->date->addDay())['net']);
        $this->assertSame('0', $profit->calculate($this->society, $this->date->subDay(), $this->date->subDay())['net']);

        $url = route('reports.profit-loss.index', ['from' => '2026-12-10', 'through' => '2026-12-11']);
        $this->actingAs($this->treasurer)->get($url)->assertForbidden();
        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', SocietyProfitLoss::PERMISSION)->firstOrFail());
        $this->get($url)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->get($url)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('reports/profit-loss')
                ->where('totals.net', '499999')
                ->where('totals.entries', 4));
    }

    public function test_project_profit_reconciles_and_project_attribution_cannot_change_on_retry(): void
    {
        $income = DB::table('ledger_accounts')->insertGetId([
            'society_id' => $this->society->id, 'code' => 'sales', 'name' => 'Sales', 'type' => 'income',
        ]);
        $projects = DB::table('investment_projects');
        $alpha = $projects->insertGetId(['society_id' => $this->society->id, 'name' => 'Alpha']);
        $beta = $projects->insertGetId(['society_id' => $this->society->id, 'name' => 'Beta']);
        $foreign = Society::query()->create(['code' => 'foreign-test', 'name_bn' => 'Other', 'name_en' => 'Other']);
        $foreignProject = $projects->insertGetId(['society_id' => $foreign->id, 'name' => 'Other']);
        $poster = app(PostJournal::class);
        foreach ([['alpha', $alpha, 1301], ['beta', $beta, 500], ['general', null, 25]] as [$ref, $project, $amount]) {
            $lines = [
                ['ledger_account_id' => $this->cash, 'side' => 'debit', 'amount_paisa' => $amount],
                ['ledger_account_id' => $income, 'side' => 'credit', 'amount_paisa' => $amount],
            ];
            $id = $poster->handle($this->society, $this->treasurer, $this->date, $ref, $lines, $project);
            $this->assertSame($id, $poster->handle($this->society, $this->treasurer, $this->date, $ref, array_reverse($lines), $project));
        }

        $report = app(SocietyProfitLoss::class);
        $this->assertSame('1301', $report->forProject($this->society, $alpha, $this->date, $this->date)['net']);
        $this->assertSame('500', $report->forProject($this->society, $beta, $this->date, $this->date)['net']);
        $this->assertSame('1826', $report->calculate($this->society, $this->date, $this->date)['net']);

        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', SocietyProfitLoss::PERMISSION)->firstOrFail());
        $url = route('reports.profit-loss.index', ['from' => '2026-12-10', 'through' => '2026-12-10', 'project' => $alpha]);
        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get($url)->assertForbidden();
        $role->permissions()->attach(Permission::query()->where('code', SocietyProfitLoss::PROJECT_PERMISSION)->firstOrFail());
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('projects', 2)->where('totals.net', '1301'));

        foreach ([['foreign', $foreignProject], ['general', $beta]] as [$reference, $projectId]) {
            try {
                $poster->handle($this->society, $this->treasurer, $this->date, $reference, $lines, $projectId);
                $this->fail('Invalid project attribution was accepted.');
            } catch (DomainException) {
                $this->assertDatabaseCount('journal_entries', 3);
            }
        }
    }

    public function test_project_registration_records_the_actor_and_requires_explicit_access(): void
    {
        $url = route('investment-projects.store');
        $this->actingAs($this->treasurer)->post($url, ['name' => 'Pilot project'])->assertForbidden();
        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', 'investment.projects.manage')->firstOrFail());

        $this->post($url, ['name' => 'Pilot project'])->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post($url, ['name' => 'Pilot project'])->assertRedirect(route('investment-projects.index'));
        $this->assertDatabaseHas('investment_projects', [
            'name' => 'Pilot project', 'society_id' => $this->society->id, 'registered_by' => $this->treasurer->id,
        ]);
        $this->post($url, ['name' => 'Pilot project'])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('investment_projects', 1);
        $this->get(route('investment-projects.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('projects/index')->where('projects.data.0.name', 'Pilot project'));
    }

    public function test_project_proposals_require_independent_review_and_do_not_post_money(): void
    {
        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->whereIn('code', [
            'investment.projects.manage', 'investment.projects.review',
        ])->pluck('id'));
        $reviewer = User::factory()->create();
        $reviewer->roles()->attach($role);
        $project = DB::table('investment_projects')->insertGetId(['society_id' => $this->society->id, 'name' => 'Pilot']);
        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $url = route('investment-projects.propose', $project);
        $data = ['taka' => ['budget_paisa' => '১,২৫০.৫০'], 'risk_summary' => 'Counterparty risk'];
        $this->post($url, $data)->assertRedirect();
        $this->post($url, $data)->assertConflict();
        $proposal = DB::table('investment_proposals')->value('id');
        $review = route('investment-projects.review', [$project, $proposal]);
        $decision = ['decision' => 'approved', 'resolution_reference' => 'Board minutes 15'];
        $this->post($review, $decision)->assertForbidden();
        $this->actingAs($reviewer)->post($review, $decision)->assertRedirect();
        $this->post($review, $decision)->assertConflict();
        $this->assertDatabaseHas('investment_proposals', ['id' => $proposal, 'budget_paisa' => 125_050, 'status' => 'approved', 'reviewed_by' => $reviewer->id]);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_statement_balance_requires_independent_reconciliation_and_backdated_activity_invalidates_it(): void
    {
        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->whereIn('code', [
            FundingReconciliation::PROPOSE, FundingReconciliation::REVIEW,
        ])->pluck('id'));
        $reviewer = User::factory()->create();
        $reviewer->roles()->attach($role);
        $reconciliation = app(FundingReconciliation::class);
        $poster = app(PostJournal::class);
        $poster->handle($this->society, $this->treasurer, $this->date, 'cash-opening', $this->lines(100));
        $poster->handle($this->society, $this->treasurer, $this->date->addDay(), 'later-cash', $this->lines(200));

        $this->assertNull($reconciliation->verifiedBalance($this->society, $this->cash, $this->date));
        $wrong = $reconciliation->propose($this->society, $this->treasurer, $this->cash, $this->date, 300, 'Wrong statement');
        try {
            $reconciliation->decide($this->society, $reviewer, $this->cash, $wrong, true, 'Review 1');
            $this->fail('Balance from a later date was accepted.');
        } catch (DomainException) {
            $this->assertNull($reconciliation->verifiedBalance($this->society, $this->cash, $this->date));
        }

        $store = route('funding-reconciliation.store');
        $payload = ['account' => $this->cash, 'date' => $this->date->toDateString(), 'balance' => 100, 'reference' => 'Bank statement 10'];
        $this->actingAs(User::factory()->create())->post($store, $payload)->assertForbidden();
        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post($store, $payload)->assertRedirect(route('funding-reconciliation.index'));
        $id = (int) DB::table('funding_reconciliations')->where('statement_reference', 'Bank statement 10')->value('id');
        try {
            $reconciliation->decide($this->society, $this->treasurer, $this->cash, $id, true, 'Review 2');
            $this->fail('Self-approval was accepted.');
        } catch (AuthorizationException) {
            $this->assertNull($reconciliation->verifiedBalance($this->society, $this->cash, $this->date));
        }

        $decision = ['approved' => '1', 'decision_reference' => 'Review 3'];
        $this->actingAs($reviewer)->post(route('funding-reconciliation.decide', [$this->cash, $wrong]), $decision)
            ->assertSessionHasErrors('approved');
        $this->post(route('funding-reconciliation.decide', [$this->cash, $id]), $decision)
            ->assertRedirect(route('funding-reconciliation.index'));
        $this->get(route('funding-reconciliation.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('projects/funding-reconciliation')->where('records.data.0.approved', true));
        $this->assertSame('100', $reconciliation->verifiedBalance($this->society, $this->cash, $this->date));
        $poster->handle($this->society, $this->treasurer, $this->date->subDay(), 'backdated-cash', $this->lines(50));
        $this->assertNull($reconciliation->verifiedBalance($this->society, $this->cash, $this->date));
    }

    public function test_disbursement_rechecks_funding_and_posts_once_with_independent_authority(): void
    {
        $this->travelTo($this->date->addHours(12));
        $role = Role::query()->where('code', 'treasurer')->firstOrFail();
        $role->permissions()->attach(Permission::query()->whereIn('code', [
            FundingReconciliation::PROPOSE, FundingReconciliation::REVIEW,
            InvestmentFundingPolicy::PROPOSE, InvestmentFundingPolicy::REVIEW,
            InvestmentFundingControls::SUBMIT, InvestmentFundingControls::REVIEW,
            InvestmentDisbursement::SUBMIT, InvestmentDisbursement::POST,
            InvestmentPrincipalMovement::SUBMIT, InvestmentPrincipalMovement::POST,
        ])->pluck('id'));
        $reviewer = User::factory()->create();
        $reviewer->roles()->attach($role);
        $project = DB::table('investment_projects')->insertGetId(['society_id' => $this->society->id, 'name' => 'Project']);
        $proposal = DB::table('investment_proposals')->insertGetId([
            'investment_project_id' => $project, 'submitted_by' => $this->treasurer->id,
            'budget_paisa' => 800, 'risk_summary' => 'Reviewed', 'status' => 'approved',
            'submitted_at' => now(), 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(),
        ]);
        $investment = DB::table('ledger_accounts')->insertGetId([
            'society_id' => $this->society->id, 'code' => 'investment', 'name' => 'Investment', 'type' => 'asset',
        ]);
        $this->society->forceFill([
            'registration_number' => 'TEST-INVESTMENT',
            'registration_evidence_path' => 'registration/certificate.pdf',
            'registration_verified_by' => $reviewer->id,
            'registration_verified_at' => now(),
        ])->save();
        $this->society->authorizations()->forceCreate([
            'activity' => LiveActivity::Investment,
            'evidence_path' => 'registration/investment-authority.pdf',
            'verified_at' => now(), 'verified_by' => $reviewer->id,
        ]);
        $policies = app(InvestmentFundingPolicy::class);
        $policy = $policies->propose($this->society, $this->treasurer, $this->date, 100, 3000);
        $policies->decide($this->society, $reviewer, $policy, true, 'Policy resolution');
        app(PostJournal::class)->handle($this->society, $this->treasurer, $this->date, 'opening', $this->lines(1000));
        $reconciliation = app(FundingReconciliation::class);
        $statement = $reconciliation->propose($this->society, $this->treasurer, $this->cash, $this->date, 1000, 'Statement');
        $reconciliation->decide($this->society, $reviewer, $this->cash, $statement, true, 'Matched statement');

        $service = app(InvestmentDisbursement::class);
        $funding = ['restricted' => 300, 'committed' => 100, 'budget_committed' => 100, 'concentration_base' => 1000, 'exposure' => 50];
        try {
            $service->submit($this->society, $this->treasurer, $proposal, $this->cash, $investment, $this->date, 10, $funding, 'Missing controls');
            $this->fail('A disbursement without approved controls was accepted.');
        } catch (DomainException $error) {
            $this->assertSame('Approved cash restrictions and project budget commitments are required.', $error->getMessage());
        }

        $controls = app(InvestmentFundingControls::class);
        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post(route('investment-funding-controls.store'), [
                'kind' => 'cash', 'scope' => $this->cash, 'date' => $this->date->toDateString(),
                'restricted' => 300, 'committed' => 100, 'evidence' => 'Cash schedule',
            ])->assertRedirect(route('investment-funding-controls.index'));
        $cashControl = (int) DB::table('investment_funding_controls')->where('cash_account_id', $this->cash)->value('id');
        $decision = ['approved' => '1', 'reference' => 'Reviewed funding schedule'];
        $this->post(route('investment-funding-controls.review', $cashControl), $decision)->assertForbidden();
        $this->actingAs($reviewer)->post(route('investment-funding-controls.review', $cashControl), $decision)->assertRedirect();
        $this->get(route('investment-funding-controls.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('projects/funding-controls')->where('records.data.0.approved', true));
        $budgetControl = $controls->submit($this->society, $this->treasurer, null, $proposal, $this->date, 0, 100, 'Budget schedule');
        $controls->review($this->society, $reviewer, $budgetControl, true, 'Reviewed budget schedule');

        $understatedCash = [...$funding, 'restricted' => 0, 'committed' => 0, 'concentration_base' => 5000];
        try {
            $service->submit($this->society, $this->treasurer, $proposal, $this->cash, $investment, $this->date, 501, $understatedCash, 'Understated cash');
            $this->fail('The manually reported amounts bypassed approved cash limits.');
        } catch (DomainException $error) {
            $this->assertSame('The amount exceeds the approved budget, liquidity or concentration limit.', $error->getMessage());
        }
        try {
            $service->submit($this->society, $this->treasurer, $proposal, $this->cash, $investment, $this->date, 251, $funding, 'Funding record');
            $this->fail('The concentration cap was exceeded.');
        } catch (DomainException) {
            $this->assertDatabaseCount('investment_disbursements', 0);
        }

        $id = $service->submit($this->society, $this->treasurer, $proposal, $this->cash, $investment, $this->date, 250, $funding, 'Funding record');
        $stale = $service->submit($this->society, $this->treasurer, $proposal, $this->cash, $investment, $this->date, 250, $funding, 'Other funding record');
        try {
            $service->post($this->society, $this->treasurer, $id, 'Approved', 'Bank transfer 1');
            $this->fail('The submitter posted the disbursement.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('journal_entries', 1);
        }

        $this->actingAs($reviewer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post(route('investment-disbursements.post', $id), [
                'decision_reference' => 'Approved', 'payment_reference' => 'Bank transfer 1',
            ])->assertRedirect(route('investment-disbursements.index'));
        $journal = (int) DB::table('investment_disbursements')->where('id', $id)->value('journal_entry_id');
        $this->get(route('investment-disbursements.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('projects/disbursements')->where('records.data.1.journalId', $journal));
        $this->assertSame($journal, $service->post($this->society, $reviewer, $id, 'Approved', 'Bank transfer 1'));
        $this->assertDatabaseHas('journal_entries', ['id' => $journal, 'investment_project_id' => $project]);
        $this->assertDatabaseHas('journal_lines', ['journal_entry_id' => $journal, 'ledger_account_id' => $investment, 'side' => 'debit', 'amount_paisa' => 250]);
        $this->assertDatabaseHas('journal_lines', ['journal_entry_id' => $journal, 'ledger_account_id' => $this->cash, 'side' => 'credit', 'amount_paisa' => 250]);
        $role->permissions()->attach(Permission::query()->where('code', ReverseJournal::REQUEST)->firstOrFail());
        try {
            app(ReverseJournal::class)->request($this->society, $this->treasurer,
                (string) DB::table('journal_entries')->where('id', $journal)->value('source_reference'), $this->date, 'Ledger-only correction');
            $this->fail('A workflow-owned disbursement journal was reversed outside its workflow.');
        } catch (DomainException $error) {
            $this->assertSame('This entry belongs to a workflow record and must be corrected there.', $error->getMessage());
        }
        try {
            $service->post($this->society, $reviewer, $stale, 'Approved', 'Bank transfer 2');
            $this->fail('A stale funding assessment was posted.');
        } catch (DomainException) {
            $this->assertDatabaseCount('journal_entries', 2);
        }

        $updatedStatement = $reconciliation->propose($this->society, $this->treasurer, $this->cash, $this->date, 750, 'Updated statement');
        $reconciliation->decide($this->society, $reviewer, $this->cash, $updatedStatement, true, 'Matched updated statement');
        $underreported = [...$funding, 'exposure' => 0];

        try {
            $service->submit($this->society, $this->treasurer, $proposal, $this->cash, $investment, $this->date, 51, $underreported, 'Next funding record');
            $this->fail('Underreported exposure bypassed the concentration limit.');
        } catch (DomainException $error) {
            $this->assertSame('The amount exceeds the approved budget, liquidity or concentration limit.', $error->getMessage());
        }

        $next = $service->submit($this->society, $this->treasurer, $proposal, $this->cash, $investment, $this->date, 50, $underreported, 'Next funding record');
        $this->assertDatabaseHas('investment_disbursements', ['id' => $next, 'amount_paisa' => 50]);

        $movement = app(InvestmentPrincipalMovement::class);
        $this->actingAs($this->treasurer)->post(route('investment-principal.store'), [
            'disbursement' => $id, 'kind' => 'recovery', 'account' => $this->cash,
            'date' => $this->date->toDateString(), 'amount' => 50, 'evidence' => 'Bank credit 1',
        ])->assertRedirect(route('investment-principal.index'));
        $recovery = (int) DB::table('investment_principal_movements')->where('evidence_reference', 'Bank credit 1')->value('id');
        try {
            $movement->post($this->society, $this->treasurer, $id, $recovery, 'Reviewed recovery');
            $this->fail('The submitter posted their own recovery.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('journal_entries', 2);
        }
        $this->actingAs($reviewer)->post(route('investment-principal.post', [$id, $recovery]), [
            'decision_reference' => 'Reviewed recovery',
        ])->assertRedirect(route('investment-principal.index'));
        $recoveryJournal = (int) DB::table('investment_principal_movements')->where('id', $recovery)->value('journal_entry_id');
        $this->get(route('investment-principal.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('projects/principal-movements')->where('records.data.0.journalId', $recoveryJournal));
        $this->assertSame($recoveryJournal, $movement->post($this->society, $reviewer, $id, $recovery, 'Reviewed recovery'));
        $this->assertSame('0', app(SocietyProfitLoss::class)->forProject($this->society, $project, $this->date, $this->date)['net']);
        $expense = DB::table('ledger_accounts')->insertGetId([
            'society_id' => $this->society->id, 'code' => 'impairment', 'name' => 'Impairment', 'type' => 'expense',
        ]);
        $impairment = $movement->submit($this->society, $this->treasurer, $id, 'impairment', $expense, $this->date, 25, 'Loss assessment');
        $movement->post($this->society, $reviewer, $id, $impairment, 'Reviewed impairment');
        $this->assertSame('-25', app(SocietyProfitLoss::class)->forProject($this->society, $project, $this->date, $this->date)['net']);

        $latestStatement = $reconciliation->propose($this->society, $this->treasurer, $this->cash, $this->date, 800, 'Statement after recovery');
        $reconciliation->decide($this->society, $reviewer, $this->cash, $latestStatement, true, 'Matched recovery');
        $next = $service->submit($this->society, $this->treasurer, $proposal, $this->cash, $investment, $this->date, 125, $underreported, 'Funding after recovery');
        $this->assertDatabaseHas('investment_disbursements', ['id' => $next, 'amount_paisa' => 125]);
        $revised = $controls->submit($this->society, $this->treasurer, $this->cash, null, $this->date, 700, 100, 'Updated restrictions');
        $controls->review($this->society, $reviewer, $revised, true, 'Reviewed updated restrictions');
        try {
            $service->post($this->society, $reviewer, $next, 'Approved', 'Later bank transfer');
            $this->fail('A pending disbursement bypassed newly approved restrictions.');
        } catch (DomainException $error) {
            $this->assertSame('The amount exceeds the approved budget, liquidity or concentration limit.', $error->getMessage());
        }

        $results = collect(app(ProjectResults::class)->all($this->society, $this->date))->firstWhere('id', $project);
        $this->assertSame((int) DB::table('investment_disbursements')->whereNotNull('journal_entry_id')->sum('amount_paisa'), $results['disbursed']);
        $this->assertSame($results['disbursed'] - $results['recovered'] - $results['impaired'], $results['outstanding']);
        $this->assertGreaterThan(0, $results['impaired']);
        // Impairment is the only project expense here, counted once in net profit.
        $this->assertSame(-$results['impaired'], $results['net']);
        $this->assertSame(intdiv($results['net'] * 10_000, $results['disbursed']), $results['roi_basis_points']);

        $this->expectExceptionMessage('The movement exceeds the remaining principal.');
        $movement->submit($this->society, $this->treasurer, $id, 'recovery', $this->cash, $this->date, 176, 'Excess recovery');
    }

    private function lines(int $amount, bool $outflow = false): array
    {
        return [
            ['ledger_account_id' => $this->cash, 'side' => $outflow ? 'credit' : 'debit', 'amount_paisa' => $amount],
            ['ledger_account_id' => $this->equity, 'side' => $outflow ? 'debit' : 'credit', 'amount_paisa' => $amount],
        ];
    }
}
