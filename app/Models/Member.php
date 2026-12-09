<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    /** @return BelongsTo<MembershipApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(MembershipApplication::class, 'membership_application_id');
    }

    /** @return HasMany<MemberUndertaking, $this> */
    public function undertakings(): HasMany
    {
        return $this->hasMany(MemberUndertaking::class);
    }

    public function undertakingRevision(): int
    {
        return (int) $this->undertakings()->max('approved_revision');
    }

    /** @return HasMany<NomineeProposal, $this> */
    public function nomineeProposals(): HasMany
    {
        return $this->hasMany(NomineeProposal::class);
    }
}
