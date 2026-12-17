<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

class InvestmentPrincipalMovement
{
    public const SUBMIT = 'investment.principal.submit';

    public const POST = 'investment.principal.post';

    public function __construct(private PostJournal $journal) {}

    public function submit(Society $society, User $actor, int $disbursementId, string $kind, int $offsetAccount, CarbonImmutable $date, int $amount, string $evidence): int
    {
        $this->authorize($actor, self::SUBMIT);
        $evidence = $this->reference($evidence);

        if (! in_array($kind, ['recovery', 'impairment'], true) || $amount <= 0
            || $amount > 1_000_000_000_000 || $date->toDateString() > today()->toDateString()) {
            throw new InvalidArgumentException('A valid principal movement kind, amount and date are required.');
        }

        return DB::transaction(function () use ($society, $actor, $disbursementId, $kind, $offsetAccount, $date, $amount, $evidence): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $disbursement = $this->disbursement($society, $disbursementId);
            $existing = DB::table('investment_principal_movements')->where('investment_disbursement_id', $disbursementId)
                ->where('evidence_reference', $evidence)->lockForUpdate()->first();

            if ($existing !== null) {
                if ($existing->kind !== $kind || (int) $existing->offset_account_id !== $offsetAccount
                    || $existing->effective_on !== $date->toDateString() || (int) $existing->amount_paisa !== $amount
                    || (int) $existing->submitted_by !== $actor->id) {
                    throw new DomainException('This evidence reference is already in use.');
                }

                return (int) $existing->id;
            }

            $this->check($society, $disbursement, $kind, $offsetAccount, $date->toDateString(), $amount);

            return DB::table('investment_principal_movements')->insertGetId([
                'investment_disbursement_id' => $disbursementId,
                'offset_account_id' => $offsetAccount,
                'submitted_by' => $actor->id,
                'kind' => $kind,
                'effective_on' => $date->toDateString(),
                'amount_paisa' => $amount,
                'evidence_reference' => $evidence,
                'submitted_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function post(Society $society, User $actor, int $disbursementId, int $id, string $decisionReference): int
    {
        $this->authorize($actor, self::POST);
        $this->authorize($actor, PostJournal::PERMISSION);
        $reference = $this->reference($decisionReference);

        return DB::transaction(function () use ($society, $actor, $disbursementId, $id, $reference): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $disbursement = $this->disbursement($society, $disbursementId);
            $query = DB::table('investment_principal_movements')->where('investment_disbursement_id', $disbursementId)->where('id', $id);
            $movement = (clone $query)->lockForUpdate()->firstOrFail();

            if ((int) $movement->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }

            if ($movement->journal_entry_id !== null) {
                if ($movement->decision_reference !== $reference) {
                    throw new DomainException('This principal movement already has a posting decision.');
                }

                return (int) $movement->journal_entry_id;
            }

            $amount = (int) $movement->amount_paisa;
            $account = (int) $movement->offset_account_id;
            $this->check($society, $disbursement, $movement->kind, $account, $movement->effective_on, $amount);
            $journalId = $this->journal->handle($society, $actor, CarbonImmutable::parse($movement->effective_on), 'investment-principal:'.$id, [
                ['ledger_account_id' => $account, 'side' => 'debit', 'amount_paisa' => $amount],
                ['ledger_account_id' => (int) $disbursement->investment_account_id, 'side' => 'credit', 'amount_paisa' => $amount],
            ], (int) $disbursement->investment_project_id);
            $query->update([
                'journal_entry_id' => $journalId,
                'posted_by' => $actor->id,
                'decision_reference' => $reference,
                'posted_at' => now(),
            ]);

            return $journalId;
        }, attempts: 3);
    }

    private function check(Society $society, stdClass $disbursement, string $kind, int $accountId, string $date, int $amount): void
    {
        if ($date < $disbursement->effective_on || $accountId === (int) $disbursement->investment_account_id) {
            throw new DomainException('The movement date and offset account must be valid for the original disbursement.');
        }

        DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $accountId)
            ->where('is_active', true)->where('type', $kind === 'recovery' ? 'asset' : 'expense')
            ->when($kind === 'recovery', fn ($query) => $query->where('enforce_nonnegative_balance', true))
            ->lockForUpdate()->firstOrFail();

        $remaining = (int) $disbursement->amount_paisa;
        $posted = DB::table('investment_principal_movements')->where('investment_disbursement_id', $disbursement->id)
            ->whereNotNull('journal_entry_id')->lockForUpdate()->pluck('amount_paisa');

        foreach ($posted as $value) {
            $remaining -= min($remaining, (int) $value);
        }

        if ($amount > $remaining) {
            throw new DomainException('The movement exceeds the remaining principal.');
        }
    }

    private function disbursement(Society $society, int $id): stdClass
    {
        return DB::table('investment_disbursements as disbursement')
            ->join('investment_proposals as proposal', 'proposal.id', '=', 'disbursement.investment_proposal_id')
            ->join('investment_projects as project', 'project.id', '=', 'proposal.investment_project_id')
            ->where('project.society_id', $society->id)->where('disbursement.id', $id)
            ->whereNotNull('disbursement.journal_entry_id')->lockForUpdate()
            ->firstOrFail(['disbursement.*', 'project.id as investment_project_id']);
    }

    private function reference(string $reference): string
    {
        $reference = trim($reference);
        if ($reference === '' || mb_strlen($reference) > 255) {
            throw new InvalidArgumentException('A valid evidence or decision reference is required.');
        }

        return $reference;
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
