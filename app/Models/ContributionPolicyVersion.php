<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContributionPolicyVersion extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'approved_at' => 'immutable_datetime',
            'monthly_amount_paisa' => 'integer',
            'due_day' => 'integer',
            'share_basis_points' => 'integer',
        ];
    }
}
