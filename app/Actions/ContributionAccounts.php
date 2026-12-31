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
 * Reviewed, effective-dated choice of the ledger accounts that receive member contributions:
 * share capital (equity), savings payable (liability) and unallocated advances (liability).
 */
class ContributionAccounts
{
    public const PROPOSE = 'contributions.accounts.propose';

    public const REVIEW = 'contributions.accounts.review';

    public function propose(Society $society, User $actor, CarbonImmutable $effectiveOn, int $share, int $savings, int $advance, string $resolution): int
    {
        $this->authorize($actor, self::PROPOSE);
        $resolution = $this->text($resolution);
        if (count(array_unique([$share, $savings, $advance])) !== 3) {
            throw new InvalidArgumentException('Share capital, savings and advances need three different accounts.');
        }

        return DB::transaction(function () use ($society, $actor, $effectiveOn, $share, $savings, $advance, $resolution): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $this->checkAccounts($society, $share, $savings, $advance);

            return DB::table('contribution_account_settings')->insertGetId([
                'society_id' => $society->id, 'effective_on' => $effectiveOn->toDateString(),
                'share_account_id' => $share, 'savings_account_id' => $savings, 'advance_account_id' => $advance,
                'resolution_reference' => $resolution, 'submitted_by' => $actor->id, 'submitted_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function decide(Society $society, User $actor, int $id, bool $approved, string $decision): void
    {
        $this->authorize($actor, self::REVIEW);
        $decision = $this->text($decision);

        DB::transaction(function () use ($society, $actor, $id, $approved, $decision): void {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $setting = DB::table('contribution_account_settings')->where('society_id', $society->id)->where('id', $id)->lockForUpdate()->first();
            if ($setting === null || $setting->reviewed_at !== null) {
                throw new DomainException('These contribution accounts have already been decided.');
            }
            if ((int) $setting->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }
            if ($approved) {
                $this->checkAccounts($society, (int) $setting->share_account_id, (int) $setting->savings_account_id, (int) $setting->advance_account_id);
                if (DB::table('contribution_account_settings')->where('society_id', $society->id)->where('approved', true)
                    ->where('effective_on', $setting->effective_on)->exists()) {
                    throw new DomainException('Approved contribution accounts already exist for this date.');
                }
            }
            DB::table('contribution_account_settings')->where('id', $id)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function effectiveAt(Society $society, CarbonImmutable $date, ?CarbonImmutable $knownAt = null): ?stdClass
    {
        return DB::table('contribution_account_settings')->where('society_id', $society->id)->where('approved', true)
            ->where('effective_on', '<=', $date->toDateString())->where('reviewed_at', '<=', $knownAt ?? now())
            ->orderByDesc('effective_on')->first();
    }

    private function checkAccounts(Society $society, int $share, int $savings, int $advance): void
    {
        foreach ([[$share, 'equity'], [$savings, 'liability'], [$advance, 'liability']] as [$account, $type]) {
            if (! DB::table('ledger_accounts')->where('society_id', $society->id)->where('id', $account)->where('type', $type)->where('is_active', true)->exists()) {
                throw new DomainException('Choose an active equity account for shares and active liability accounts for savings and advances.');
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
