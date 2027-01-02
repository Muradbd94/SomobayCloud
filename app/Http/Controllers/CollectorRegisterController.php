<?php

namespace App\Http\Controllers;

use App\Actions\CollectorCash;
use App\Actions\PostJournal;
use App\Actions\ReverseReceipt;
use App\Models\Society;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use stdClass;

class CollectorRegisterController extends Controller
{
    private const ERRORS = [
        'The handover exceeds the cash this collector holds.' => 'exceeds',
        'A handover cannot be dated in the future.' => 'future',
        'Choose active cash, bank or wallet accounts.' => 'accounts',
        'An open accounting period is required.' => 'period',
        'The posting would create a negative cash balance.' => 'exceeds',
    ];

    public function index(Request $request, CollectorCash $cash): Response
    {
        $actor = $request->user();
        $viewAll = $actor->hasPermission(CollectorCash::VIEW_ALL);
        $canSubmit = $actor->hasPermission(CollectorCash::SUBMIT);
        $canConfirm = $actor->hasPermission(CollectorCash::CONFIRM);
        $canViewReceipt = $actor->hasPermission(ReceiptPrintController::PERMISSION);
        $canReverseReceipt = $actor->hasPermission(ReverseReceipt::REQUEST);
        abort_unless($viewAll || $canSubmit || $canConfirm, 403);
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'method' => ['nullable', Rule::in(['cash', 'bank', 'bkash', 'nagad', 'other'])],
        ]);
        $method = $filters['method'] ?? '';
        $society = $this->society();
        $english = app()->isLocale('en');
        $accounts = DB::table('ledger_accounts')->where('society_id', $society->id)->where('type', 'asset')->where('is_active', true)
            ->where('enforce_nonnegative_balance', true)->orderBy('code')->get()
            ->map(fn (stdClass $account): array => ['id' => (int) $account->id, 'name' => $account->code.' · '.($english ? ($account->name_en ?? $account->name) : $account->name)]);

        $date = CarbonImmutable::parse($filters['date'] ?? now()->toDateString());
        $date = $date->greaterThan(now()) ? now()->toImmutable() : $date;
        $collector = $viewAll ? ($request->integer('collector') ?: $actor->id) : $actor->id;
        $account = $request->integer('account') ?: ($accounts->first()['id'] ?? 0);
        $collectors = $viewAll ? DB::table('users')->whereIn('id', DB::table('receipts')->where('society_id', $society->id)->select('issued_by'))
            ->orWhere('id', $actor->id)->orderBy('name')->get(['id', 'name'])->map(fn (stdClass $user): array => ['id' => (int) $user->id, 'name' => $user->name]) : [];

        return Inertia::render('collections/register', [
            'copy' => [...__('collector-register'), 'methods' => __('member-admission.methods'),
                'receipt_correction' => __('member-contributions.receipt_correction')],
            'filters' => ['date' => $date->toDateString(), 'collector' => $collector, 'account' => $account, 'method' => $method],
            'today' => now()->toDateString(),
            'collectors' => $collectors,
            'accounts' => $accounts,
            'summary' => $account === 0 ? null : array_map(fn (int $value): string => (string) $value, $cash->register($society, $collector, $account, $date)),
            'receipts' => DB::table('receipts')->join('members', 'members.id', '=', 'receipts.member_id')
                ->where('receipts.society_id', $society->id)->where('receipts.issued_by', $collector)->where('receipts.effective_on', $date->toDateString())
                ->when($method !== '', fn ($query) => $query->where('receipts.method', $method))
                ->orderBy('receipts.id')->cursorPaginate(20, ['receipts.id', 'receipts.receipt_number', 'receipts.effective_on', 'receipts.amount_paisa', 'receipts.method', 'receipts.reversed_at', 'members.member_number'], 'receipt_cursor')
                ->appends(['date' => $date->toDateString(), 'collector' => $collector, 'account' => $account, 'method' => $method])
                ->through(fn (stdClass $receipt): array => ['id' => (int) $receipt->id, 'number' => $receipt->receipt_number, 'member' => $receipt->member_number,
                    'date' => $receipt->effective_on, 'amount' => (string) $receipt->amount_paisa, 'method' => $receipt->method, 'reversed' => $receipt->reversed_at !== null,
                    'viewUrl' => $canViewReceipt ? route('receipts.show', $receipt->id) : null,
                    'reverseUrl' => $canReverseReceipt && $receipt->reversed_at === null
                        ? route('receipt-reversals.index', ['receipt' => $receipt->receipt_number]) : null]),
            'canHandOver' => $canSubmit && $collector === $actor->id,
            'pending' => $canConfirm ? DB::table('cash_handovers as handover')->join('users', 'users.id', '=', 'handover.collector_id')
                ->join('ledger_accounts as source', 'source.id', '=', 'handover.from_account_id')
                ->join('ledger_accounts as target', 'target.id', '=', 'handover.to_account_id')
                ->where('handover.society_id', $society->id)->whereNull('handover.reviewed_at')->orderBy('handover.id')
                ->get(['handover.*', 'users.name as collector_name', 'source.code as source_code', 'target.code as target_code'])
                ->map(fn (stdClass $row): array => [
                    'id' => (int) $row->id, 'collector' => $row->collector_name, 'amount' => (string) $row->amount_paisa,
                    'date' => $row->handover_on, 'route' => $row->source_code.' → '.$row->target_code, 'note' => $row->note,
                    'canConfirm' => (int) $row->collector_id !== $actor->id && $actor->hasPermission(PostJournal::PERMISSION),
                ]) : [],
        ]);
    }

    public function store(Request $request, CollectorCash $cash): RedirectResponse
    {
        $data = $request->validate([
            'from' => ['required', 'integer', 'min:1'],
            'to' => ['required', 'integer', 'min:1', 'different:from'],
            'amount' => ['required', 'string', 'max:20'],
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $amount = Money::parseTaka($data['amount']);
        if ($amount === null || $amount === 0) {
            throw ValidationException::withMessages(['amount' => __('collector-register.errors.amount')]);
        }
        $this->attempt(fn () => $cash->submit($this->society(), $request->user(), (int) $data['from'], (int) $data['to'], $amount,
            CarbonImmutable::parse($data['date']), $data['note'] ?? null), 'amount');

        return to_route('collector-register.index', ['date' => $data['date'], 'account' => $data['from']]);
    }

    public function confirm(Request $request, int $handover, CollectorCash $cash): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $cash->confirm($this->society(), $request->user(), $handover, (bool) $data['approved'], $data['decision']), 'approved');

        return back();
    }

    private function attempt(callable $callback, string $field): void
    {
        try {
            $callback();
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => __('collector-register.errors.accounts')]);
        } catch (DomainException $error) {
            throw ValidationException::withMessages([$field => __('collector-register.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
