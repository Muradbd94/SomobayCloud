<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** @property array<string, int|string|null> $profile */
class SocietyProfileReview extends Model
{
    protected function casts(): array
    {
        return ['profile' => 'array', 'approved' => 'boolean'];
    }
}
