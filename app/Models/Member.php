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

    /** @return HasMany<NomineeProposal, $this> */
    public function nomineeProposals(): HasMany
    {
        return $this->hasMany(NomineeProposal::class);
    }
}
