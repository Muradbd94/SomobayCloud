<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** @property list<array{name: string, relationship: string, share: int}> $nominees */
class NomineeProposal extends Model
{
    protected function casts(): array
    {
        return ['nominees' => 'array', 'approved' => 'boolean'];
    }
}
