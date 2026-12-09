<?php

namespace App\Models;

use App\Enums\LiveActivity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;

#[Fillable(['code', 'name_bn', 'name_en'])]
class Society extends Model
{
    /** @return HasMany<SocietyAuthorization, $this> */
    public function authorizations(): HasMany
    {
        return $this->hasMany(SocietyAuthorization::class);
    }

    /** @return HasMany<ContributionPolicyVersion, $this> */
    public function contributionPolicies(): HasMany
    {
        return $this->hasMany(ContributionPolicyVersion::class);
    }

    public function effectiveContributionPolicy(CarbonInterface $period, ?CarbonInterface $knownAt = null): ?ContributionPolicyVersion
    {
        return $this->contributionPolicies()
            ->where('effective_from', '<', $period->toImmutable()->addDay()->toDateString())
            ->where('approved_at', '<=', $knownAt ?? Date::now())
            ->whereNotNull('approved_by')
            ->whereNull('rejected_at')
            ->where('approval_reference', '<>', '')
            ->where('monthly_amount_paisa', '>', 0)
            ->whereBetween('due_day', [1, 31])
            ->whereBetween('share_basis_points', [0, 10000])
            ->orderByDesc('effective_from')
            ->first();
    }

    public function canAcceptLiveContributions(CarbonInterface $period): bool
    {
        return $this->hasVerifiedAuthorization(LiveActivity::Collection)
            && $this->effectiveContributionPolicy($period)?->hasValidShareUnits() === true;
    }

    public function hasVerifiedAuthorization(LiveActivity $activity): bool
    {
        $now = Date::now();

        return $this->newQuery()->whereKey($this->getKey())
            ->where('registration_number', '<>', '')
            ->where('registration_evidence_path', '<>', '')
            ->whereNotNull('registration_verified_by')
            ->where('registration_verified_at', '<=', $now)
            ->whereHas('authorizations', fn ($query) => $query
                ->where('activity', $activity->value)
                ->where('evidence_path', '<>', '')
                ->where('verified_at', '<=', $now)
                ->whereNull('revoked_at'))
            ->exists();
    }
}
