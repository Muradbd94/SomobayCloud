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
use stdClass;

/**
 * Payment, receipt and contra vouchers posted only after independent approval.
 * Member equity, savings and advance accounts are excluded so member subledgers cannot be bypassed.
 */
class FinanceVouchers
{
    public const SUBMIT = 'finance.vouchers.submit';

    public const REVIEW = 'finance.vouchers.review';

    public const KINDS = ['payment', 'receipt', 'contra'];

    public function __construct(private PostJournal $journal) {}

    public function submit(Society $society, User $actor, string $kind, CarbonImmutable $date, int $counterAccount, int $cashAccount,
        int $amount, string $description, ?string $party = null, ?string $document = null, ?int $project = null): int
    {
        $this->authorize($actor, self::SUBMIT);
        $description = $this->text($description, true);
        $party = $this->text($party ?? '', false);
        $document = $this->text($document ?? '', false);
        if (! in_array($kind, self::KINDS, true) || $amount < 1 || $amount > Money::MAX_PAISA || $counterAccount === $cashAccount
            || ($kind === 'contra' && $project !== null)) {
            throw new InvalidArgumentException('A valid voucher type, amount and two different accounts are required.');
        }
        if ($date->greaterThan(now()->startOfDay())) {
            throw new DomainException('A voucher cannot be dated in the future.');
        }

        return DB::transaction(function () use ($society, $actor, $kind, $date, $counterAccount, $cashAccount, $amount, $description, $party, $document, $project): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->checkAccounts($society, $kind, $counterAccount, $cashAccount, $project);

            return DB::table('vouchers')->insertGetId([
                'society_id' => $society->id, 'kind' => $kind, 'effective_on' => $date->toDateString(),
                'counter_account_id' => $counterAccount, 'cash_account_id' => $cashAccount, 'amount_paisa' => $amount,
                'investment_project_id' => $project, 'party' => $party, 'description' => $description, 'document_reference' => $document,
                'submitted_by' => $actor->id, 'submitted_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function review(Society $society, User $actor, int $voucherId, bool $approved, string $decision): ?int
    {
        $this->authorize($actor, self::REVIEW);
        if ($approved && ! $actor->hasPermission(PostJournal::PERMISSION)) {
            throw new AuthorizationException;
        }
        $decision = (string) $this->text($decision, true);

        return DB::transaction(function () use ($society, $actor, $voucherId, $approved, $decision): ?int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $voucher = DB::table('vouchers')->where('society_id', $society->id)->where('id', $voucherId)->lockForUpdate()->first();
            if ($voucher === null || $voucher->reviewed_at !== null) {
                throw new DomainException('This voucher has already been decided.');
            }
            if ((int) $voucher->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }

            $entry = null;
            $number = null;
            if ($approved) {
                $project = $voucher->investment_project_id === null ? null : (int) $voucher->investment_project_id;
                $this->checkAccounts($society, $voucher->kind, (int) $voucher->counter_account_id, (int) $voucher->cash_account_id, $project);
                $entry = $this->journal->handle($society, $actor, CarbonImmutable::parse($voucher->effective_on), 'voucher:'.$voucher->id,
                    $this->lines($voucher), $project);
                $number = $this->nextNumber($society, CarbonImmutable::parse($voucher->effective_on));
            }
            DB::table('vouchers')->where('id', $voucherId)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(),
                'journal_entry_id' => $entry, 'voucher_number' => $number,
            ]);

            return $entry;
        }, attempts: 3);
    }

    /** @return list<array{ledger_account_id: int, side: string, amount_paisa: int}> */
    private function lines(stdClass $voucher): array
    {
        $amount = (int) $voucher->amount_paisa;
        $counter = (int) $voucher->counter_account_id;
        $cash = (int) $voucher->cash_account_id;

        return $voucher->kind === 'receipt'
            ? [['ledger_account_id' => $cash, 'side' => 'debit', 'amount_paisa' => $amount], ['ledger_account_id' => $counter, 'side' => 'credit', 'amount_paisa' => $amount]]
            : [['ledger_account_id' => $counter, 'side' => 'debit', 'amount_paisa' => $amount], ['ledger_account_id' => $cash, 'side' => 'credit', 'amount_paisa' => $amount]];
    }

    private function checkAccounts(Society $society, string $kind, int $counterAccount, int $cashAccount, ?int $project): void
    {
        $accounts = DB::table('ledger_accounts')->where('society_id', $society->id)->where('is_active', true)
            ->whereIn('id', [$counterAccount, $cashAccount])->get()->keyBy('id');
        $cash = $accounts->get($cashAccount);
        $counter = $accounts->get($counterAccount);
        if ($cash === null || $cash->type !== 'asset' || ! $cash->enforce_nonnegative_balance || $counter === null) {
            throw new DomainException('Choose valid accounts for this voucher.');
        }
        $allowed = match ($kind) {
            'payment' => in_array($counter->type, ['expense', 'liability', 'asset'], true),
            'receipt' => in_array($counter->type, ['income', 'liability', 'asset'], true),
            'contra' => $counter->type === 'asset' && (bool) $counter->enforce_nonnegative_balance,
            default => false,
        };
        // Outside contra vouchers, the counter account must not be another cash account.
        if ($kind !== 'contra' && $counter->type === 'asset' && $counter->enforce_nonnegative_balance) {
            $allowed = false;
        }
        $memberAccounts = DB::table('contribution_account_settings')->where('society_id', $society->id)->where('approved', true)
            ->get(['share_account_id', 'savings_account_id', 'advance_account_id'])
            ->flatMap(fn (stdClass $row): array => [(int) $row->share_account_id, (int) $row->savings_account_id, (int) $row->advance_account_id])->all();
        // Investment principal moves only through the reviewed disbursement and recovery workflows.
        $investmentAccounts = DB::table('investment_disbursements')->distinct()->pluck('investment_account_id')
            ->merge(DB::table('dividend_declarations')->where('society_id', $society->id)->distinct()->pluck('payable_account_id'))
            ->map(fn ($id): int => (int) $id)->all();
        if (! $allowed || in_array($counterAccount, $memberAccounts, true) || in_array($counterAccount, $investmentAccounts, true)) {
            throw new DomainException('Choose valid accounts for this voucher.');
        }
        if ($project !== null && ! DB::table('investment_projects')->where('society_id', $society->id)->where('id', $project)->exists()) {
            throw new DomainException('Choose valid accounts for this voucher.');
        }
    }

    private function nextNumber(Society $society, CarbonImmutable $date): string
    {
        $year = (int) $date->format('Y');
        $counter = DB::table('voucher_counters')->where('society_id', $society->id)->where('year', $year)->lockForUpdate()->first();
        $next = $counter === null ? 1 : (int) $counter->last_number + 1;
        $counter === null
            ? DB::table('voucher_counters')->insert(['society_id' => $society->id, 'year' => $year, 'last_number' => 1])
            : DB::table('voucher_counters')->where('id', $counter->id)->update(['last_number' => $next]);

        return sprintf('V-%d-%06d', $year, $next);
    }

    private function text(string $value, bool $required): ?string
    {
        $value = trim($value);
        if (mb_strlen($value) > 255 || ($required && $value === '')) {
            throw new InvalidArgumentException('A valid description or reference is required.');
        }

        return $value === '' ? null : $value;
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
