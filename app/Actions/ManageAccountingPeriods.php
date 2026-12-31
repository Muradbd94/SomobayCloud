<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

class ManageAccountingPeriods
{
    public const MANAGE = 'accounting.periods.manage';

    public const REOPEN = 'accounting.periods.reopen';

    /** Forward transitions: action => [from, to, action that the actor must not have performed]. */
    private const TRANSITIONS = [
        'review' => ['open', 'review', null],
        'returned' => ['review', 'open', null],
        'closed' => ['review', 'closed', 'review'],
        'locked' => ['closed', 'locked', 'closed'],
    ];

    public function open(Society $society, User $actor, CarbonImmutable $month): int
    {
        $this->authorize($actor, self::MANAGE);
        $month = $month->startOfMonth();
        if ($month->greaterThan(now()->startOfMonth())) {
            throw new DomainException('Future accounting periods cannot be opened.');
        }

        return DB::transaction(function () use ($society, $actor, $month): int {
            $this->lockSociety($society);
            $periods = DB::table('accounting_periods')->where('society_id', $society->id);
            if ((clone $periods)->where('month_start', $month->toDateString())->exists()) {
                throw new DomainException('This accounting period already exists.');
            }
            // An earlier period would allow postings that change balances of a finalized month.
            if ((clone $periods)->whereIn('status', ['closed', 'locked'])->where('month_start', '>', $month->toDateString())->exists()) {
                throw new DomainException('A period cannot be opened before a closed period.');
            }

            $id = DB::table('accounting_periods')->insertGetId([
                'society_id' => $society->id,
                'month_start' => $month->toDateString(),
                'status' => 'open',
            ]);
            $this->record($id, 'opened', null, 'open', $actor, null);

            return $id;
        }, attempts: 3);
    }

    public function transition(Society $society, User $actor, int $periodId, string $action, ?string $reason = null): void
    {
        $this->authorize($actor, self::MANAGE);
        if (! isset(self::TRANSITIONS[$action])) {
            throw new InvalidArgumentException('Unknown period action.');
        }
        [$from, $to, $independentOf] = self::TRANSITIONS[$action];
        $reason = $this->optionalReason($reason);

        DB::transaction(function () use ($society, $actor, $periodId, $action, $from, $to, $independentOf, $reason): void {
            $this->lockSociety($society);
            $period = $this->period($society, $periodId);
            if ($period->status !== $from || $period->reopen_requested_at !== null) {
                throw new DomainException('This period cannot make that change from its current status.');
            }
            if ($independentOf !== null && $this->lastActor($periodId, $independentOf) === $actor->id) {
                throw new AuthorizationException;
            }

            $earlier = DB::table('accounting_periods')->where('society_id', $society->id)
                ->where('month_start', '<', $period->month_start);
            if ($action === 'closed') {
                if (CarbonImmutable::parse($period->month_start)->endOfMonth()->greaterThanOrEqualTo(now()->startOfDay())) {
                    throw new DomainException('A period can be closed only after its last day.');
                }
                if ((clone $earlier)->whereIn('status', ['open', 'review'])->exists()) {
                    throw new DomainException('Earlier periods must be closed first.');
                }
            }
            if ($action === 'locked' && (clone $earlier)->where('status', '!=', 'locked')->exists()) {
                throw new DomainException('Earlier periods must be locked first.');
            }

            DB::table('accounting_periods')->where('id', $periodId)->update(['status' => $to]);
            $this->record($periodId, $action, $from, $to, $actor, $reason);
        }, attempts: 3);
    }

    public function requestReopen(Society $society, User $actor, int $periodId, string $reason): void
    {
        $this->authorize($actor, self::REOPEN);
        $reason = $this->requiredReason($reason);

        DB::transaction(function () use ($society, $actor, $periodId, $reason): void {
            $this->lockSociety($society);
            $period = $this->period($society, $periodId);
            if (! in_array($period->status, ['closed', 'locked'], true) || $period->reopen_requested_at !== null) {
                throw new DomainException('Only a closed or locked period without a pending request can be reopened.');
            }
            if (DB::table('accounting_periods')->where('society_id', $society->id)
                ->where('month_start', '>', $period->month_start)->whereIn('status', ['closed', 'locked'])->exists()) {
                throw new DomainException('Later closed periods must be reopened first.');
            }

            DB::table('accounting_periods')->where('id', $periodId)->update([
                'reopen_requested_by' => $actor->id,
                'reopen_reason' => $reason,
                'reopen_requested_at' => now(),
            ]);
            $this->record($periodId, 'reopen_requested', $period->status, $period->status, $actor, $reason);
        }, attempts: 3);
    }

    public function decideReopen(Society $society, User $actor, int $periodId, bool $approved, string $reason): void
    {
        $this->authorize($actor, self::REOPEN);
        $reason = $this->requiredReason($reason);

        DB::transaction(function () use ($society, $actor, $periodId, $approved, $reason): void {
            $this->lockSociety($society);
            $period = $this->period($society, $periodId);
            if ($period->reopen_requested_at === null) {
                throw new DomainException('This period has no pending reopen request.');
            }
            if ((int) $period->reopen_requested_by === $actor->id) {
                throw new AuthorizationException;
            }
            if ($approved && DB::table('accounting_periods')->where('society_id', $society->id)
                ->where('month_start', '>', $period->month_start)->whereIn('status', ['closed', 'locked'])->exists()) {
                throw new DomainException('Later closed periods must be reopened first.');
            }

            $to = $approved ? 'open' : $period->status;
            DB::table('accounting_periods')->where('id', $periodId)->update([
                'status' => $to,
                'reopen_requested_by' => null,
                'reopen_reason' => null,
                'reopen_requested_at' => null,
            ]);
            $this->record($periodId, $approved ? 'reopen_approved' : 'reopen_rejected', $period->status, $to, $actor, $reason);
        }, attempts: 3);
    }

    private function period(Society $society, int $periodId): stdClass
    {
        $period = DB::table('accounting_periods')->where('society_id', $society->id)
            ->where('id', $periodId)->lockForUpdate()->first();
        if ($period === null) {
            throw new DomainException('The accounting period was not found.');
        }

        return $period;
    }

    private function lastActor(int $periodId, string $action): ?int
    {
        $actor = DB::table('accounting_period_events')->where('accounting_period_id', $periodId)
            ->where('action', $action)->latest('id')->value('actor_id');

        return $actor === null ? null : (int) $actor;
    }

    private function record(int $periodId, string $action, ?string $from, string $to, User $actor, ?string $reason): void
    {
        DB::table('accounting_period_events')->insert([
            'accounting_period_id' => $periodId,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor->id,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    private function lockSociety(Society $society): void
    {
        // Posting holds the same lock, so status changes and postings are serialized.
        Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
    }

    private function optionalReason(?string $reason): ?string
    {
        $reason = $reason === null ? '' : trim($reason);
        if (mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('The reason is too long.');
        }

        return $reason === '' ? null : $reason;
    }

    private function requiredReason(string $reason): string
    {
        $reason = $this->optionalReason($reason);
        if ($reason === null) {
            throw new InvalidArgumentException('A reason is required.');
        }

        return $reason;
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
