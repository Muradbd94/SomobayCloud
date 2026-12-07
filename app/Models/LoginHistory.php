<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonImmutable $occurred_at
 * @property string|null $network
 * @property bool $via_remember
 */
#[Fillable(['occurred_at', 'network', 'via_remember'])]
class LoginHistory extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'via_remember' => 'boolean'];
    }
}
