<?php

namespace App\Http\Controllers;

use App\Actions\ManageAccountingPeriods;
use App\Models\Society;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class AccountingPeriodController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canManage = $actor->hasPermission(ManageAccountingPeriods::MANAGE);
        $canReopen = $actor->hasPermission(ManageAccountingPeriods::REOPEN);
        abort_unless($canManage || $canReopen, 403);
        $society = $this->society();

        $periods = DB::table('accounting_periods')->where('society_id', $society->id)
            ->orderByDesc('month_start')->paginate(24);
        $events = DB::table('accounting_period_events as event')
            ->join('users', 'users.id', '=', 'event.actor_id')
            ->whereIn('event.accounting_period_id', $periods->pluck('id'))
            ->orderBy('event.id')
            ->get(['event.accounting_period_id', 'event.action', 'event.actor_id', 'event.reason', 'event.created_at', 'users.name'])
            ->groupBy('accounting_period_id');

        return Inertia::render('accounting/periods', [
            'copy' => __('accounting-periods'),
            'canManage' => $canManage,
            'currentMonth' => now()->format('Y-m'),
            'periods' => $periods->through(function (stdClass $period) use ($events, $actor, $canManage, $canReopen): array {
                $history = $events->get($period->id, collect());
                $lastBy = fn (string $action): ?int => ($id = $history->where('action', $action)->last()?->actor_id) === null ? null : (int) $id;
                $pending = $period->reopen_requested_at !== null;

                return [
                    'id' => $period->id,
                    'month' => substr($period->month_start, 0, 7),
                    'status' => $period->status,
                    'reopenReason' => $period->reopen_reason,
                    'actions' => array_values(array_filter([
                        $canManage && ! $pending && $period->status === 'open' ? 'review' : null,
                        $canManage && ! $pending && $period->status === 'review' ? 'returned' : null,
                        $canManage && ! $pending && $period->status === 'review' && $lastBy('review') !== $actor->id ? 'closed' : null,
                        $canManage && ! $pending && $period->status === 'closed' && $lastBy('closed') !== $actor->id ? 'locked' : null,
                    ])),
                    'canRequestReopen' => $canReopen && ! $pending && in_array($period->status, ['closed', 'locked'], true),
                    'canDecideReopen' => $canReopen && $pending && (int) $period->reopen_requested_by !== $actor->id,
                    'history' => $history->map(fn (stdClass $event): array => [
                        'action' => $event->action,
                        'actor' => $event->name,
                        'reason' => $event->reason,
                        'at' => CarbonImmutable::parse($event->created_at)->toIso8601String(),
                    ])->values(),
                ];
            }),
        ]);
    }

    public function store(Request $request, ManageAccountingPeriods $periods): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $this->attempt(fn () => $periods->open($this->society(), $request->user(), CarbonImmutable::createFromFormat('!Y-m', $data['month'])), 'month');

        return to_route('accounting-periods.index');
    }

    public function transition(Request $request, int $period, ManageAccountingPeriods $periods): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:review,returned,closed,locked'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $this->attempt(fn () => $periods->transition($this->society(), $request->user(), $period, $data['action'], $data['reason'] ?? null), 'action');

        return to_route('accounting-periods.index');
    }

    public function requestReopen(Request $request, int $period, ManageAccountingPeriods $periods): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $periods->requestReopen($this->society(), $request->user(), $period, $data['reason']), 'reason');

        return to_route('accounting-periods.index');
    }

    public function decideReopen(Request $request, int $period, ManageAccountingPeriods $periods): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $periods->decideReopen($this->society(), $request->user(), $period, (bool) $data['approved'], $data['reason']), 'approved');

        return to_route('accounting-periods.index');
    }

    private function attempt(callable $callback, string $field): void
    {
        try {
            $callback();
        } catch (DomainException $error) {
            $key = [
                'This accounting period already exists.' => 'exists',
                'A period cannot be opened before a closed period.' => 'before_closed',
                'Future accounting periods cannot be opened.' => 'future',
                'A period can be closed only after its last day.' => 'not_ended',
                'Earlier periods must be closed first.' => 'earlier_open',
                'Earlier periods must be locked first.' => 'earlier_unlocked',
                'Later closed periods must be reopened first.' => 'later_closed',
            ][$error->getMessage()] ?? 'stale';

            throw ValidationException::withMessages([$field => __('accounting-periods.errors.'.$key)]);
        }
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
