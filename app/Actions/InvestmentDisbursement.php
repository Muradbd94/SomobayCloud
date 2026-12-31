<?php

namespace App\Actions;

use App\Enums\LiveActivity;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

class InvestmentDisbursement
{
    public const SUBMIT = 'investment.disbursement.submit';

    public const POST = 'investment.disbursement.post';

    public function __construct(
        private FundingReconciliation $reconciliation,
        private InvestmentFundingPolicy $policies,
        private InvestmentFundingControls $controls,
        private InvestmentDisbursementLimits $limits,
        private PostJournal $journal,
    ) {}

    /** @param array{restricted: int, committed: int, budget_committed: int, concentration_base: int, exposure: int} $funding */
    public function submit(
        Society $society,
        User $actor,
        int $proposalId,
        int $cashAccountId,
        int $investmentAccountId,
        CarbonImmutable $date,
        int $amount,
        array $funding,
        string $reference,
    ): int {
        $this->authorize($actor, self::SUBMIT);
        $reference = $this->reference($reference);

        if ($amount <= 0 || $amount > 1_000_000_000_000 || $cashAccountId === $investmentAccountId
            || $date->toDateString() > today()->toDateString()) {
            throw new InvalidArgumentException('A valid date, positive amount and distinct ledger accounts are required.');
        }

        return DB::transaction(function () use ($society, $actor, $proposalId, $cashAccountId, $investmentAccountId, $date, $amount, $funding, $reference): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $proposal = $this->proposal($society, $proposalId);
            $policy = $this->checkFunding($society, $proposal, $cashAccountId, $investmentAccountId, $date, $amount, $funding);

            return DB::table('investment_disbursements')->insertGetId([
                'investment_proposal_id' => $proposalId,
                'cash_account_id' => $cashAccountId,
                'investment_account_id' => $investmentAccountId,
                'policy_id' => $policy,
                'submitted_by' => $actor->id,
                'effective_on' => $date->toDateString(),
                'amount_paisa' => $amount,
                'ledger_head_id' => $this->ledgerHead($society),
                'funding' => json_encode($funding, JSON_THROW_ON_ERROR),
                'funding_reference' => $reference,
                'submitted_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function post(Society $society, User $actor, int $id, string $decisionReference, string $paymentReference): int
    {
        $this->authorize($actor, self::POST);
        $reference = $this->reference($decisionReference);
        $paymentReference = $this->reference($paymentReference);

        return DB::transaction(function () use ($society, $actor, $id, $reference, $paymentReference): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $record = DB::table('investment_disbursements as disbursement')
                ->join('investment_proposals as proposal', 'proposal.id', '=', 'disbursement.investment_proposal_id')
                ->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
                ->where('project.society_id', $society->id)->where('disbursement.id', $id)
                ->lockForUpdate()->firstOrFail(['disbursement.*']);

            if ((int) $record->submitted_by === $actor->id || ! $actor->hasPermission(PostJournal::PERMISSION)) {
                throw new AuthorizationException;
            }

            if ($record->journal_entry_id !== null) {
                if ($record->decision_reference !== $reference || $record->payment_reference !== $paymentReference) {
                    throw new DomainException('This disbursement was already posted using another decision reference.');
                }

                return (int) $record->journal_entry_id;
            }

            if (($record->ledger_head_id === null ? null : (int) $record->ledger_head_id) !== $this->ledgerHead($society)) {
                throw new DomainException('Ledger activity has changed. Submit a new funding assessment.');
            }

            $proposal = $this->proposal($society, (int) $record->investment_proposal_id);
            $date = CarbonImmutable::parse($record->effective_on);
            $cash = (int) $record->cash_account_id;
            $investment = (int) $record->investment_account_id;
            $amount = (int) $record->amount_paisa;
            $funding = json_decode($record->funding, true, flags: JSON_THROW_ON_ERROR);
            $policy = $this->checkFunding($society, $proposal, $cash, $investment, $date, $amount, $funding);
            if ($policy !== (int) $record->policy_id) {
                throw new DomainException('The applicable funding policy changed. Submit a new funding assessment.');
            }

            if (DB::table('investment_disbursements')->where('cash_account_id', $cash)
                ->where('payment_reference', $paymentReference)->lockForUpdate()->first(['id']) !== null) {
                throw new DomainException('This payment reference has already been recorded for the funding account.');
            }

            $journalId = $this->journal->handle($society, $actor, $date, 'investment-disbursement:'.$id, [
                ['ledger_account_id' => $investment, 'side' => 'debit', 'amount_paisa' => $amount],
                ['ledger_account_id' => $cash, 'side' => 'credit', 'amount_paisa' => $amount],
            ], (int) $proposal->investment_project_id);

            DB::table('investment_disbursements')->where('id', $id)->update([
                'journal_entry_id' => $journalId,
                'posted_by' => $actor->id,
                'decision_reference' => $reference,
                'payment_reference' => $paymentReference,
                'reviewed_at' => now(),
            ]);

            return $journalId;
        }, attempts: 3);
    }

    /** @param array{restricted: int, committed: int, budget_committed: int, concentration_base: int, exposure: int} $funding */
    private function checkFunding(Society $society, stdClass $proposal, int $cash, int $investment, CarbonImmutable $date, int $amount, array $funding): int
    {
        if ($proposal->reviewed_at === null || $date->toDateString() < CarbonImmutable::parse($proposal->reviewed_at)->toDateString()) {
            throw new DomainException('The disbursement date must be on or after project approval.');
        }

        if (! $society->hasVerifiedAuthorization(LiveActivity::Investment)) {
            throw new DomainException('Verified authority to invest is required.');
        }

        $policy = $this->policies->effectiveAt($society, $date, CarbonImmutable::now(), lock: true);
        if ($policy === null) {
            throw new DomainException('An approved funding policy is required.');
        }

        DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $investment)
            ->where('type', 'asset')->where('is_active', true)
            ->where('enforce_nonnegative_balance', false)->lockForUpdate()->firstOrFail();

        $verifiedBalance = $this->reconciliation->verifiedBalance($society, $cash, $date);
        $cashBalance = filter_var($verifiedBalance, FILTER_VALIDATE_INT);
        if ($verifiedBalance === null || $cashBalance === false) {
            throw new DomainException('A current matched balance for the funding account and effective date is required.');
        }

        $posted = DB::table('investment_disbursements as disbursement')
            ->join('investment_proposals as proposal', 'proposal.id', '=', 'disbursement.investment_proposal_id')
            ->where('proposal.investment_project_id', $proposal->investment_project_id)
            ->whereNotNull('disbursement.journal_entry_id')->lockForUpdate()
            ->get(['disbursement.id', 'disbursement.investment_proposal_id', 'disbursement.amount_paisa']);
        $movements = DB::table('investment_principal_movements')->whereIn('investment_disbursement_id', $posted->pluck('id'))
            ->whereNotNull('journal_entry_id')->where('effective_on', '<=', $date->toDateString())->lockForUpdate()
            ->get(['investment_disbursement_id', 'amount_paisa'])->groupBy('investment_disbursement_id');
        $budget = (int) $proposal->budget_paisa;
        // Stop adding once the approved budget is exhausted.
        if (min($funding['budget_committed'], $funding['exposure']) < 0) {
            throw new InvalidArgumentException('Committed budget and reported exposure must be nonnegative.');
        }
        $verified = $this->controls->forPosting($society, $cash, (int) $proposal->id, $date);
        $used = min($budget, max($funding['budget_committed'], $verified['budget_committed']));
        $postedExposure = 0;
        foreach ($posted as $entry) {
            $postedAmount = (int) $entry->amount_paisa;
            $outstanding = $postedAmount;
            foreach ($movements->get($entry->id, collect()) as $movement) {
                $outstanding -= min($outstanding, (int) $movement->amount_paisa);
            }
            $postedExposure += min(PHP_INT_MAX - $postedExposure, $outstanding);
            if ((int) $entry->investment_proposal_id === (int) $proposal->id) {
                $used += min($budget - $used, $postedAmount);
            }
        }

        $capacity = $this->limits->calculate(
            $budget, $used, $cashBalance, max($funding['restricted'], $verified['restricted']),
            max($funding['committed'], $verified['committed']),
            (int) $policy->liquidity_reserve_paisa, $funding['concentration_base'],
            max($postedExposure, $funding['exposure']), (int) $policy->concentration_basis_points,
        );
        if ($amount > $capacity['maximum']) {
            throw new DomainException('The amount exceeds the approved budget, liquidity or concentration limit.');
        }

        return (int) $policy->id;
    }

    private function proposal(Society $society, int $id): stdClass
    {
        return DB::table('investment_proposals as proposal')
            ->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
            ->where('project.society_id', $society->id)->where('proposal.id', $id)
            ->where('proposal.status', 'approved')->lockForUpdate()->firstOrFail(['proposal.*']);
    }

    private function ledgerHead(Society $society): ?int
    {
        $id = DB::table('journal_entries')->where('society_id', $society->id)->latest('id')->lockForUpdate()->value('id');

        return $id === null ? null : (int) $id;
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }

    private function reference(string $reference): string
    {
        $reference = trim($reference);
        if ($reference === '' || mb_strlen($reference) > 255) {
            throw new InvalidArgumentException('A valid funding or decision reference is required.');
        }

        return $reference;
    }
}
