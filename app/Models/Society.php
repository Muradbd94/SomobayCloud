<?php

namespace App\Models;

use App\Enums\LiveActivity;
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
