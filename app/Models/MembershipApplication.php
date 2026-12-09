<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Hidden(['national_id', 'national_id_digest'])]
class MembershipApplication extends Model
{
    protected function casts(): array
    {
        return ['national_id' => 'encrypted', 'date_of_birth' => 'immutable_date'];
    }
}
