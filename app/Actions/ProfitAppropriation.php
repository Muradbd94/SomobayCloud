<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Appropriates retained earnings to a reserve or fund payable. Amounts and their basis come from an approved
 * resolution; no statutory percentage is assumed or computed here.
 */
class ProfitAppropriation
{
    public const REQUEST = 'appropriations.request';

    public const REVIEW = 'appropriations.review';

    public function __construct(private PostJournal $journal) {}

    public function request(Society $society, User $actor, CarbonImmutable $date, int $retained, int $target, int $amount, string $basis, string $resolution): int
    {
        $this->authorize($actor, self::REQUEST);
        $basis = $this->text($basis);
        $resolution = $this->text($resolution);
        if ($amount < 1 || $amount > Money::MAX_PAISA || $retained === $target || $date->greaterThan(now()->startOfDay())) {
            throw new InvalidArgumentException('A positive amount, a past date and two different accounts are required.');
        }

        return DB::transaction(function () use ($society, $actor, $date, $retained, $target, $amount, $basis, $resolution): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->checkAccounts($society, $retained, $target);

            return DB::table('profit_appropriations')->insertGetId([
                'society_id' => $society->id, 'effective_on' => $date->toDateString(), 'retained_account_id' => $retained,
                'target_account_id' => $target, 'amount_paisa' => $amount, 'basis' => $basis, 'resolution_reference' => $resolution,
                'requested_by' => $actor->id, 'requested_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function review(Society $society, User $actor, int $id, bool $approved, string $decision): ?int
    {
        $this->authorize($actor, self::REVIEW);
        if ($approved && ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
        $decision = $this->text($decision);

        return DB::transaction(function () use ($society, $actor, $id, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $row = DB::table('profit_appropriations')->where('society_id', $society->id)->where('id', $id)->lockForUpdate()->first();
            if ($row === null || $row->reviewed_at !== null) {
                throw new DomainException('This appropriation has already been decided.');
            }
            if ((int) $row->requested_by === $actor->id) {
                throw new AuthorizationException;
            }
            $entry = null;
            if ($approved) {
                $this->checkAccounts($society, (int) $row->retained_account_id, (int) $row->target_account_id);
                $available = -(int) DB::table('journal_lines')->where('ledger_account_id', $row->retained_account_id)
                    ->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net');
                if ((int) $row->amount_paisa > $available) {
                    throw new DomainException('The appropriation exceeds the retained earnings available.');
                }
                $entry = $this->journal->handle($society, $actor, CarbonImmutable::parse($row->effective_on), 'appropriation:'.$row->id, [
                    ['ledger_account_id' => (int) $row->retained_account_id, 'side' => 'debit', 'amount_paisa' => (int) $row->amount_paisa],
                    ['ledger_account_id' => (int) $row->target_account_id, 'side' => 'credit', 'amount_paisa' => (int) $row->amount_paisa],
                ]);
            }
            DB::table('profit_appropriations')->where('id', $id)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(), 'journal_entry_id' => $entry,
            ]);

            return $entry;
        }, attempts: 3);
    }

    private function checkAccounts(Society $society, int $retained, int $target): void
    {
        $accounts = DB::table('ledger_accounts')->where('society_id', $society->id)->where('is_active', true)->whereIn('id', [$retained, $target])->get()->keyBy('id');
        if ($accounts->get($retained)?->type !== 'equity' || ! in_array($accounts->get($target)?->type, ['equity', 'liability'], true)) {
            throw new DomainException('Choose the retained earnings account and a reserve or fund account.');
        }
    }

    private function text(string $value): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 255) {
            throw new InvalidArgumentException('A reference of up to 255 characters is required.');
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
