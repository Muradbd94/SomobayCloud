<?php

namespace App\Actions;

use App\Models\Society;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Creates each eligible member's obligation for a month from the approved policy in effect for that month.
 * Safe to run repeatedly: existing obligations are never changed, so historical amounts are preserved.
 */
class GenerateContributionObligations
{
    /** @return array{created: int, existing: int} */
    public function forMonth(Society $society, CarbonImmutable $month): array
    {
        $period = $month->startOfMonth();
        if ($period->greaterThan(now()->startOfMonth())) {
            throw new DomainException('Obligations cannot be generated for a future month.');
        }
        if (! $society->canAcceptLiveContributions($period)) {
            throw new DomainException('Live contributions need verified authorization and an approved policy for this month.');
        }
        $policy = $society->effectiveContributionPolicy($period);
        if ($policy === null) {
            throw new DomainException('Live contributions need verified authorization and an approved policy for this month.');
        }
        $dueOn = $period->setDay(min((int) $policy->due_day, $period->daysInMonth));

        return DB::transaction(function () use ($society, $period, $policy, $dueOn): array {
            $members = DB::table('members')->where('society_id', $society->id)->where('status', 'active')
                ->whereNotNull('contribution_start_month')->where('contribution_start_month', '<=', $period->toDateString())
                ->orderBy('id')->pluck('id');
            $rows = $members->map(fn ($member): array => [
                'society_id' => $society->id,
                'member_id' => (int) $member,
                'period' => $period->toDateString(),
                'due_on' => $dueOn->toDateString(),
                'amount_paisa' => (int) $policy->monthly_amount_paisa,
                'share_basis_points' => (int) $policy->share_basis_points,
                'contribution_policy_version_id' => $policy->getKey(),
                'created_at' => now(),
            ])->all();
            $created = $rows === [] ? 0 : DB::table('contribution_obligations')->insertOrIgnore($rows);

            return ['created' => $created, 'existing' => count($rows) - $created];
        });
    }

    /**
     * Status of an obligation: paid, upcoming (future month), pending (until the due date) or overdue.
     */
    public static function status(string $period, string $dueOn, int $amount, int $paid, CarbonImmutable $today): string
    {
        if ($paid >= $amount) {
            return 'paid';
        }
        if ($period > $today->startOfMonth()->toDateString()) {
            return 'upcoming';
        }

        return $today->toDateString() <= $dueOn ? 'pending' : 'overdue';
    }
}
