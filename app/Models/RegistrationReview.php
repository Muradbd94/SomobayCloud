<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistrationReview extends Model
{
    protected function casts(): array
    {
        return ['approved' => 'boolean'];
    }
}
