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
 * Effective-dated admission fee and initial share subscription rules, approved by a second person.
 * The amounts are society decisions under its bylaws, not statutory values.
 */
class AdmissionPolicy
{
    public const PROPOSE = 'membership.admission-policy.propose';

    public const REVIEW = 'membership.admission-policy.review';

    public function propose(
        Society $society, User $actor, CarbonImmutable $effectiveOn, int $feePaisa, ?int $feeAccount,
        int $shareUnits, ?int $unitPaisa, ?int $shareAccount, string $resolution,
    ): int {
        $this->authorize($actor, self::PROPOSE);
        $resolution = $this->text($resolution);
        if ($feePaisa < 0 || $feePaisa > Money::MAX_PAISA || $shareUnits < 0 || $shareUnits > 100_000
            || ($feePaisa > 0) !== ($feeAccount !== null)
            || ($shareUnits > 0) !== ($unitPaisa !== null && $shareAccount !== null)
            || ($unitPaisa !== null && ($unitPaisa < 1 || $unitPaisa * $shareUnits > Money::MAX_PAISA))) {
            throw new InvalidArgumentException('The admission fee and share subscription settings are inconsistent.');
        }

        return DB::transaction(function () use ($society, $actor, $effectiveOn, $feePaisa, $feeAccount, $shareUnits, $unitPaisa, $shareAccount, $resolution): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->checkAccounts($society, $feeAccount, $shareAccount);

            return DB::table('admission_policies')->insertGetId([
                'society_id' => $society->id,
                'effective_on' => $effectiveOn->toDateString(),
                'admission_fee_paisa' => $feePaisa,
                'fee_income_account_id' => $feeAccount,
                'initial_share_units' => $shareUnits,
                'share_unit_paisa' => $shareUnits > 0 ? $unitPaisa : null,
                'share_capital_account_id' => $shareUnits > 0 ? $shareAccount : null,
                'resolution_reference' => $resolution,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function decide(Society $society, User $actor, int $policyId, bool $approved, string $decision): void
    {
        $this->authorize($actor, self::REVIEW);
        $decision = $this->text($decision);

        DB::transaction(function () use ($society, $actor, $policyId, $approved, $decision): void {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $policy = DB::table('admission_policies')->where('society_id', $society->id)->where('id', $policyId)->lockForUpdate()->first();
            if ($policy === null || $policy->reviewed_at !== null) {
                throw new DomainException('This admission policy has already been decided.');
            }
            if ((int) $policy->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }
            if ($approved) {
                $this->checkAccounts($society, $policy->fee_income_account_id === null ? null : (int) $policy->fee_income_account_id,
                    $policy->share_capital_account_id === null ? null : (int) $policy->share_capital_account_id);
                if (DB::table('admission_policies')->where('society_id', $society->id)->where('approved', true)
                    ->where('effective_on', $policy->effective_on)->exists()) {
                    throw new DomainException('An approved admission policy already exists for this date.');
                }
            }

            DB::table('admission_policies')->where('id', $policyId)->update([
                'approved' => $approved,
                'reviewed_by' => $actor->id,
                'decision_reference' => $decision,
                'reviewed_at' => now(),
            ]);
        }, attempts: 3);
    }

    /** The approved policy in effect on a date, limited to approvals recorded by the evaluation time. */
    public function effectiveAt(Society $society, CarbonImmutable $date, ?CarbonImmutable $knownAt = null): ?stdClass
    {
        return DB::table('admission_policies')->where('society_id', $society->id)->where('approved', true)
            ->where('effective_on', '<=', $date->toDateString())->where('reviewed_at', '<=', $knownAt ?? now())
            ->orderByDesc('effective_on')->first();
    }

    private function checkAccounts(Society $society, ?int $feeAccount, ?int $shareAccount): void
    {
        foreach ([[$feeAccount, 'income'], [$shareAccount, 'equity']] as [$account, $type]) {
            if ($account !== null && ! DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $account)
                ->where('type', $type)->where('is_active', true)->exists()) {
                throw new DomainException('The admission fee needs an active income account and shares need an active equity account.');
            }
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
