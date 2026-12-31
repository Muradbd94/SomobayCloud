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

/**
 * Reverses a receipt through maker-checker review. The original receipt, journal and subledger rows are kept
 * and marked; a linked opposite journal is posted. Obligations become outstanding again automatically.
 */
class ReverseReceipt
{
    public const REQUEST = 'receipts.reverse.request';

    public const REVIEW = 'receipts.reverse.review';

    private const SUBLEDGERS = ['contribution_allocations', 'share_transactions', 'savings_transactions', 'member_advance_movements'];

    public function __construct(private PostJournal $journal) {}

    public function request(Society $society, User $actor, int $receiptId, CarbonImmutable $date, string $reason): int
    {
        $this->authorize($actor, self::REQUEST);
        $reason = $this->text($reason);
        if ($date->greaterThan(now()->startOfDay())) {
            throw new DomainException('A reversal cannot be dated in the future.');
        }

        return DB::transaction(function () use ($society, $actor, $receiptId, $date, $reason): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $receipt = $this->receipt($society, $receiptId);
            if ($date->toDateString() < $receipt->effective_on) {
                throw new DomainException('A reversal cannot be dated before the receipt.');
            }
            if (DB::table('receipt_reversal_requests')->where('receipt_id', $receiptId)->whereNull('reviewed_at')->exists()) {
                throw new DomainException('A reversal request for this receipt is already pending.');
            }
            $this->checkDependents($receipt);

            return DB::table('receipt_reversal_requests')->insertGetId([
                'society_id' => $society->id, 'receipt_id' => $receiptId, 'effective_on' => $date->toDateString(),
                'reason' => $reason, 'requested_by' => $actor->id, 'requested_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function review(Society $society, User $actor, int $requestId, bool $approved, string $decision): ?int
    {
        $this->authorize($actor, self::REVIEW);
        if ($approved && ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
        $decision = $this->text($decision);

        return DB::transaction(function () use ($society, $actor, $requestId, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $request = DB::table('receipt_reversal_requests')->where('society_id', $society->id)->where('id', $requestId)->lockForUpdate()->first();
            if ($request === null || $request->reviewed_at !== null) {
                throw new DomainException('This reversal request has already been decided.');
            }
            if ((int) $request->requested_by === $actor->id) {
                throw new AuthorizationException;
            }

            $entry = null;
            if ($approved) {
                $receipt = $this->receipt($society, (int) $request->receipt_id);
                DB::table('members')->where('id', $receipt->member_id)->lockForUpdate()->first(['id']);
                $this->checkDependents($receipt);
                $entry = $this->postReversal($society, $actor, $receipt, CarbonImmutable::parse($request->effective_on));
                DB::table('receipts')->where('id', $receipt->id)->update(['reversal_journal_entry_id' => $entry, 'reversed_at' => now()]);
                foreach (self::SUBLEDGERS as $table) {
                    DB::table($table)->where('journal_entry_id', $receipt->journal_entry_id)->update(['reversal_journal_entry_id' => $entry]);
                }
                if ($receipt->category === 'admission') {
                    DB::table('members')->where('id', $receipt->member_id)->update(['status' => 'approved', 'admission_receipt_id' => null, 'updated_at' => now()]);
                    DB::table('member_status_events')->insert([
                        'member_id' => $receipt->member_id, 'from_status' => 'active', 'to_status' => 'approved',
                        'actor_id' => $actor->id, 'reason' => 'reversal:'.$receipt->receipt_number, 'created_at' => now(),
                    ]);
                }
            }
            DB::table('receipt_reversal_requests')->where('id', $requestId)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(),
            ]);

            return $entry;
        }, attempts: 3);
    }

    private function postReversal(Society $society, User $actor, stdClass $receipt, CarbonImmutable $date): int
    {
        $lines = [];
        foreach (DB::table('journal_lines')->where('journal_entry_id', $receipt->journal_entry_id)->get() as $line) {
            $lines[] = ['ledger_account_id' => (int) $line->ledger_account_id, 'side' => $line->side === 'debit' ? 'credit' : 'debit', 'amount_paisa' => (int) $line->amount_paisa];
        }

        return $this->journal->handle($society, $actor, $date, 'reversal:'.$receipt->journal_entry_id, $lines, null, (int) $receipt->journal_entry_id);
    }

    /** Rejects reversals that would leave dependent records inconsistent. */
    private function checkDependents(stdClass $receipt): void
    {
        if ($receipt->category === 'admission'
            && DB::table('contribution_obligations')->where('member_id', $receipt->member_id)->exists()) {
            throw new DomainException('Monthly dues already exist for this member, so the admission cannot be reversed.');
        }
        // Removing this receipt's movements must not leave the member's advance below zero.
        $advance = (int) DB::table('member_advance_movements')->where('member_id', $receipt->member_id)
            ->whereNull('reversal_journal_entry_id')->sum('amount_paisa');
        $fromReceipt = (int) DB::table('member_advance_movements')->where('journal_entry_id', $receipt->journal_entry_id)
            ->whereNull('reversal_journal_entry_id')->sum('amount_paisa');
        if ($advance - $fromReceipt < 0) {
            throw new DomainException('The advance from this receipt has already been used. Reverse the later allocation first.');
        }
    }

    private function receipt(Society $society, int $receiptId): stdClass
    {
        $receipt = DB::table('receipts')->where('society_id', $society->id)->where('id', $receiptId)->lockForUpdate()->first();
        if ($receipt === null) {
            throw new DomainException('The receipt was not found.');
        }
        if ($receipt->reversal_journal_entry_id !== null) {
            throw new DomainException('This receipt has already been reversed.');
        }

        return $receipt;
    }

    private function text(string $value): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 255) {
            throw new InvalidArgumentException('A reason of up to 255 characters is required.');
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
