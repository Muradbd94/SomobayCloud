<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonImmutable $effective_from
 * @property int|null $share_unit_paisa
 */
class ContributionPolicyVersion extends Model
{
    public function hasValidShareUnits(): bool
    {
        if ($this->share_basis_points === 0) {
            return true;
        }

        $unit = $this->share_unit_paisa;

        return $unit !== null && $unit > 0
            && ($this->share_basis_points !== 10000 || $this->monthly_amount_paisa % $unit === 0);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'approved_at' => 'immutable_datetime',
            'monthly_amount_paisa' => 'integer',
            'due_day' => 'integer',
            'share_basis_points' => 'integer',
            'share_unit_paisa' => 'integer',
        ];
    }
}
