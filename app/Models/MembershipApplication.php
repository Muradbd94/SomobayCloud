<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Hidden(['national_id', 'national_id_digest'])]
class MembershipApplication extends Model
{
    /** @return HasMany<MembershipApplicationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(MembershipApplicationDocument::class);
    }

    /** @return HasMany<MembershipApplicationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(MembershipApplicationEvent::class);
    }

    protected function casts(): array
    {
        return ['national_id' => 'encrypted', 'date_of_birth' => 'immutable_date'];
    }
}
