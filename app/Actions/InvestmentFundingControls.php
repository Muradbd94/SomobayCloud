<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InvestmentFundingControls
{
    public const SUBMIT = 'investment.funding-controls.submit';

    public const REVIEW = 'investment.funding-controls.review';

    public function submit(Society $society, User $actor, ?int $cash, ?int $proposal, CarbonImmutable $date, int $restricted, int $committed, string $evidence): int
    {
        $this->authorize($actor, self::SUBMIT);
        $evidence = $this->reference($evidence);
        if (($cash === null) === ($proposal === null) || min($restricted, $committed) < 0
            || ($proposal !== null && $restricted !== 0)) {
            throw new InvalidArgumentException('Provide either cash controls or a project budget commitment.');
        }

        return DB::transaction(function () use ($society, $actor, $cash, $proposal, $date, $restricted, $committed, $evidence): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            if ($cash !== null) {
                DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $cash)
                    ->where('type', 'asset')->where('is_active', true)->where('enforce_nonnegative_balance', true)
                    ->lockForUpdate()->firstOrFail();
            } else {
                DB::table('investment_proposals as proposal')->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
                    ->where('project.society_id', $society->id)->where('proposal.id', $proposal)
                    ->where('proposal.status', 'approved')->lockForUpdate()->firstOrFail(['proposal.id']);
            }

            return DB::table('investment_funding_controls')->insertGetId([
                'society_id' => $society->id,
                'cash_account_id' => $cash,
                'proposal_id' => $proposal,
                'effective_on' => $date->toDateString(),
                'restricted_paisa' => $restricted,
                'committed_paisa' => $committed,
                'evidence_reference' => $evidence,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function review(Society $society, User $actor, int $id, bool $approved, string $reference): void
    {
        $this->authorize($actor, self::REVIEW);
        $reference = $this->reference($reference);

        DB::transaction(function () use ($society, $actor, $id, $approved, $reference): void {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $query = DB::table('investment_funding_controls')->where('society_id', $society->id)->where('id', $id);
            $record = (clone $query)->lockForUpdate()->firstOrFail();
            if ((int) $record->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }
            if ($record->reviewed_at !== null) {
                throw new DomainException('This funding control has already been reviewed.');
            }

            // A new approved revision of the same date supersedes its predecessor.
            $query->update([
                'approved' => $approved,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'decision_reference' => $reference,
            ]);
        }, attempts: 3);
    }

    /** @return array{restricted: int, committed: int, budget_committed: int} */
    public function forPosting(Society $society, int $cash, int $proposal, CarbonImmutable $date): array
    {
        $cashControl = $this->effective($society, $date)->where('cash_account_id', $cash)->first();
        $budgetControl = $this->effective($society, $date)->where('proposal_id', $proposal)->first();
        if ($cashControl === null || $budgetControl === null) {
            throw new DomainException('Approved cash restrictions and project budget commitments are required.');
        }

        return [
            'restricted' => (int) $cashControl->restricted_paisa,
            'committed' => (int) $cashControl->committed_paisa,
            'budget_committed' => (int) $budgetControl->committed_paisa,
        ];
    }

    private function effective(Society $society, CarbonImmutable $date): Builder
    {
        return DB::table('investment_funding_controls')->where('society_id', $society->id)
            ->where('approved', true)->where('effective_on', '<=', $date->toDateString())
            ->where('reviewed_at', '<=', now())->latest('effective_on')->latest('reviewed_at')->latest('id')->lockForUpdate();
    }

    private function reference(string $value): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 255) {
            throw new InvalidArgumentException('A valid evidence or decision reference is required.');
        }

        return $value;
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
