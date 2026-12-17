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

class InvestmentFundingPolicy
{
    public const PROPOSE = 'investment.funding-policy.propose';

    public const REVIEW = 'investment.funding-policy.review';

    public function propose(Society $society, User $actor, CarbonImmutable $effectiveOn, int $reservePaisa, int $basisPoints): int
    {
        $this->authorize($actor, self::PROPOSE);

        if ($reservePaisa < 0 || $basisPoints < 0 || $basisPoints > 10_000) {
            throw new InvalidArgumentException('The funding policy limits are outside their allowed range.');
        }

        return DB::table('investment_funding_policies')->insertGetId([
            'society_id' => $society->id,
            'effective_on' => $effectiveOn->toDateString(),
            'liquidity_reserve_paisa' => $reservePaisa,
            'concentration_basis_points' => $basisPoints,
            'submitted_by' => $actor->id,
            'submitted_at' => now(),
        ]);
    }

    public function decide(Society $society, User $actor, int $policyId, bool $approved, string $reference): void
    {
        $this->authorize($actor, self::REVIEW);
        $reference = trim($reference);
        if ($reference === '' || mb_strlen($reference) > 255) {
            throw new InvalidArgumentException('A decision reference is required.');
        }

        DB::transaction(function () use ($society, $actor, $policyId, $approved, $reference): void {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $versions = DB::table('investment_funding_policies')->where('society_id', $society->id);
            $target = (clone $versions)->where('id', $policyId)->lockForUpdate();
            $policy = $target->firstOrFail();

            if ((int) $policy->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }

            if ($policy->reviewed_at !== null) {
                throw new DomainException('This funding policy already has a decision.');
            }

            if ($approved && (clone $versions)->where('effective_on', $policy->effective_on)
                ->where('approved', true)->lockForUpdate()->first(['id']) !== null) {
                throw new DomainException('An approved funding policy already exists for the effective date.');
            }

            $target->update([
                'approved' => $approved,
                'decision_reference' => $reference,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function effectiveAt(Society $society, CarbonImmutable $effectiveOn, CarbonImmutable $knownAt, bool $lock = false): ?stdClass
    {
        return DB::table('investment_funding_policies')->where('society_id', $society->id)
            ->where('approved', true)->where('effective_on', '<=', $effectiveOn->toDateString())
            ->where('reviewed_at', '<=', $knownAt)->latest('effective_on')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
