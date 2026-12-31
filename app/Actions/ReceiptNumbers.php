<?php

namespace App\Actions;

use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issues RC-<year>-<sequence> numbers from a per-society yearly counter. Call inside a transaction.
 */
class ReceiptNumbers
{
    public function next(Society $society, CarbonImmutable $date): string
    {
        $year = (int) $date->format('Y');
        $counter = DB::table('receipt_counters')->where('society_id', $society->id)->where('year', $year)->lockForUpdate()->first();
        if ($counter === null) {
            DB::table('receipt_counters')->insert(['society_id' => $society->id, 'year' => $year, 'last_number' => 1]);
            $next = 1;
        } else {
            $next = (int) $counter->last_number + 1;
            DB::table('receipt_counters')->where('id', $counter->id)->update(['last_number' => $next]);
        }

        return sprintf('RC-%d-%06d', $year, $next);
    }
}
