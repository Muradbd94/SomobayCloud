<?php

namespace App\Actions;

use App\Enums\LiveActivity;
use App\Models\Member;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Collects the approved admission fee and initial share subscription, then activates the member.
 * Posting, receipt, share subledger and status change happen in one transaction.
 */
class CollectAdmission
{
    public const PERMISSION = 'membership.admission.collect';

    public const METHODS = ['cash', 'bank', 'bkash', 'nagad', 'other'];

    public function __construct(private AdmissionPolicy $policies, private PostJournal $journal) {}

    /**
     * @return array{receipt_id: int, receipt_number: string, amount_paisa: int}
     */
    public function handle(Society $society, User $actor, Member $member, CarbonImmutable $date, int $cashAccount,
        string $method, ?string $reference, string $idempotencyKey): array
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission(self::PERMISSION)
            || ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
        $reference = $reference === null || trim($reference) === '' ? null : trim($reference);
        if (! in_array($method, self::METHODS, true) || ($method !== 'cash' && $reference === null)
            || ($reference !== null && mb_strlen($reference) > 255) || ! preg_match('/\A[A-Za-z0-9-]{16,64}\z/', $idempotencyKey)) {
            throw new InvalidArgumentException('A valid payment method, reference and request key are required.');
        }
        if ($date->greaterThan(now()->startOfDay())) {
            throw new DomainException('A receipt cannot be dated in the future.');
        }
        $hash = hash('sha256', json_encode([$member->getKey(), $date->toDateString(), $cashAccount, $method, $reference], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($society, $actor, $member, $date, $cashAccount, $method, $reference, $idempotencyKey, $hash): array {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();

            // A retried submission returns the receipt it already produced.
            $existing = DB::table('receipts')->where('society_id', $society->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                if ($existing->payload_hash !== $hash) {
                    throw new DomainException('This request key was already used for a different payment.');
                }

                return ['receipt_id' => (int) $existing->id, 'receipt_number' => $existing->receipt_number, 'amount_paisa' => (int) $existing->amount_paisa];
            }

            if (! $society->hasVerifiedAuthorization(LiveActivity::Collection)) {
                throw new DomainException('Live collection is not authorized for this society.');
            }
            $locked = Member::query()->whereKey($member->getKey())->where('society_id', $society->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== 'approved' || $locked->admission_receipt_id !== null) {
                throw new DomainException('Only an approved member awaiting admission can be admitted.');
            }
            if ($locked->undertakingRevision() === 0) {
                throw new DomainException('An approved signed undertaking is required before admission.');
            }
            if (! DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $cashAccount)->where('type', 'asset')
                ->where('is_active', true)->where('enforce_nonnegative_balance', true)->exists()) {
                throw new DomainException('Choose an active cash, bank or wallet account.');
            }
            $policy = $this->policies->effectiveAt($society, $date);
            if ($policy === null) {
                throw new DomainException('No approved admission policy is in effect on this date.');
            }

            $fee = (int) $policy->admission_fee_paisa;
            $units = (int) $policy->initial_share_units;
            $shares = $units * (int) $policy->share_unit_paisa;
            $total = $fee + $shares;
            if ($total === 0) {
                throw new DomainException('The admission policy requires no payment.');
            }
            $lines = [['ledger_account_id' => $cashAccount, 'side' => 'debit', 'amount_paisa' => $total]];
            if ($fee > 0) {
                $lines[] = ['ledger_account_id' => (int) $policy->fee_income_account_id, 'side' => 'credit', 'amount_paisa' => $fee];
            }
            if ($shares > 0) {
                $lines[] = ['ledger_account_id' => (int) $policy->share_capital_account_id, 'side' => 'credit', 'amount_paisa' => $shares];
            }
            $entry = $this->journal->handle($society, $actor, $date, 'admission:'.$locked->getKey(), $lines);

            $number = $this->nextReceiptNumber($society, $date);
            $receipt = DB::table('receipts')->insertGetId([
                'society_id' => $society->id,
                'receipt_number' => $number,
                'member_id' => $locked->getKey(),
                'category' => 'admission',
                'amount_paisa' => $total,
                'method' => $method,
                'payment_reference' => $reference,
                'cash_account_id' => $cashAccount,
                'journal_entry_id' => $entry,
                'effective_on' => $date->toDateString(),
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $hash,
                'issued_by' => $actor->id,
                'issued_at' => now(),
            ]);
            if ($shares > 0) {
                DB::table('share_transactions')->insert([
                    'society_id' => $society->id, 'member_id' => $locked->getKey(), 'kind' => 'subscription',
                    'units' => $units, 'unit_paisa' => (int) $policy->share_unit_paisa, 'amount_paisa' => $shares,
                    'ledger_account_id' => (int) $policy->share_capital_account_id, 'journal_entry_id' => $entry,
                    'receipt_id' => $receipt, 'effective_on' => $date->toDateString(), 'created_at' => now(),
                ]);
            }
            // Assumption until the society approves otherwise: contributions start in the admission month.
            DB::table('members')->where('id', $locked->getKey())->update([
                'status' => 'active', 'admission_receipt_id' => $receipt,
                'contribution_start_month' => $locked->contribution_start_month ?? $date->startOfMonth()->toDateString(), 'updated_at' => now(),
            ]);
            DB::table('member_status_events')->insert([
                'member_id' => $locked->getKey(), 'from_status' => 'approved', 'to_status' => 'active',
                'actor_id' => $actor->id, 'reason' => 'admission:'.$number, 'created_at' => now(),
            ]);

            return ['receipt_id' => $receipt, 'receipt_number' => $number, 'amount_paisa' => $total];
        }, attempts: 3);
    }

    private function nextReceiptNumber(Society $society, CarbonImmutable $date): string
    {
        $year = (int) $date->format('Y');
        $counter = DB::table('receipt_counters')->where('society_id', $society->id)->where('year', $year)->lockForUpdate()->first();
        if ($counter === null) {
            DB::table('receipt_counters')->insert(['society_id' => $society->id, 'year' => $year, 'last_number' => 1]);
            $next = 1;
        } else {
            $next = (int) $counter->last_number + 1;
            DB::table('receipt_counters')->where('id', $counter->id)->update(['last_number' => $next]);
        }

        return sprintf('RC-%d-%06d', $year, $next);
    }
}
