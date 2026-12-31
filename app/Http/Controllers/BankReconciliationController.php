<?php

namespace App\Http\Controllers;

use App\Actions\BankReconciliation;
use App\Models\Society;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use stdClass;

class BankReconciliationController extends Controller
{
    private const DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    public function index(Request $request): Response
    {
        $this->allowed($request);
        $society = $this->society();
        $english = app()->isLocale('en');

        return Inertia::render('finance/reconciliation/index', [
            'copy' => __('bank-reconciliation'),
            'canSubmit' => $request->user()->hasPermission(BankReconciliation::SUBMIT),
            'today' => now()->toDateString(),
            'accounts' => DB::table('ledger_accounts')->where('society_id', $society->id)->where('type', 'asset')->where('enforce_nonnegative_balance', true)
                ->orderBy('code')->get()->map(fn (stdClass $a): array => ['id' => (int) $a->id, 'name' => $a->code.' · '.($english ? ($a->name_en ?? $a->name) : $a->name)]),
            'statements' => DB::table('bank_statements as statement')->join('ledger_accounts as account', 'account.id', '=', 'statement.ledger_account_id')
                ->where('statement.society_id', $society->id)->latest('statement.id')->limit(30)
                ->get(['statement.*', 'account.code'])->map(fn (stdClass $row): array => [
                    'id' => (int) $row->id, 'account' => $row->code, 'date' => $row->statement_on, 'reference' => $row->reference,
                    'closing' => (string) $row->closing_balance_paisa, 'approved' => $row->approved === null ? null : (bool) $row->approved,
                    'url' => route('bank-reconciliation.show', $row->id),
                ]),
        ]);
    }

    public function show(Request $request, int $statement, BankReconciliation $reconciliation): Response
    {
        $this->allowed($request);
        $row = DB::table('bank_statements')->where('society_id', $this->society()->id)->where('id', $statement)->first();
        abort_if($row === null, 404);
        $lines = DB::table('bank_statement_lines as line')
            ->leftJoin('journal_lines as ledger', 'ledger.id', '=', 'line.journal_line_id')
            ->leftJoin('journal_entries as entry', 'entry.id', '=', 'ledger.journal_entry_id')
            ->where('line.bank_statement_id', $statement)->orderBy('line.line_on')->orderBy('line.id')
            ->get(['line.*', 'entry.source_reference', 'entry.effective_on as ledger_on']);
        $open = $row->reviewed_at === null;

        return Inertia::render('finance/reconciliation/show', [
            'copy' => __('bank-reconciliation'),
            'statement' => ['id' => (int) $row->id, 'date' => $row->statement_on, 'reference' => $row->reference,
                'closing' => (string) $row->closing_balance_paisa, 'ledger' => (string) $reconciliation->ledgerBalance($row),
                'approved' => $row->approved === null ? null : (bool) $row->approved, 'open' => $open],
            'canSubmit' => $open && $request->user()->hasPermission(BankReconciliation::SUBMIT),
            'canReview' => $open && $request->user()->hasPermission(BankReconciliation::REVIEW) && (int) $row->submitted_by !== $request->user()->id,
            'lines' => $lines->map(fn (stdClass $line): array => [
                'id' => (int) $line->id, 'date' => $line->line_on, 'description' => $line->description, 'amount' => (string) $line->amount_paisa,
                'matched' => $line->source_reference === null ? null : $line->source_reference.' · '.$line->ledger_on, 'note' => $line->note,
                'candidates' => $open && $line->journal_line_id === null ? $reconciliation->candidates($row, (int) $line->amount_paisa)
                    ->orderBy('entry.effective_on')->limit(10)->get(['line.id', 'entry.source_reference', 'entry.effective_on'])
                    ->map(fn (stdClass $c): array => ['id' => (int) $c->id, 'label' => $c->source_reference.' · '.$c->effective_on]) : [],
            ]),
        ]);
    }

    public function store(Request $request, BankReconciliation $reconciliation): RedirectResponse
    {
        $data = $request->validate([
            'account' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'closing' => ['required', 'string', 'max:21'],
            'reference' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'string', 'max:50000'],
        ]);
        $closing = $this->signed($data['closing']);
        $lines = [];
        foreach (preg_split('/\R/', strtr($data['lines'], self::DIGITS)) ?: [] as $number => $raw) {
            if (trim($raw) === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $raw));
            $amount = count($parts) === 3 ? $this->signed($parts[2]) : null;
            $date = count($parts) === 3 ? CarbonImmutable::createFromFormat('!Y-m-d', $parts[0]) : false;
            if ($amount === null || $amount === 0 || $date === false || $parts[1] === '') {
                throw ValidationException::withMessages(['lines' => __('bank-reconciliation.errors.line', ['line' => $number + 1])]);
            }
            $lines[] = ['date' => $date, 'description' => $parts[1], 'amount' => $amount];
        }
        if ($closing === null) {
            throw ValidationException::withMessages(['closing' => __('bank-reconciliation.errors.amount')]);
        }
        try {
            $id = $reconciliation->create($this->society(), $request->user(), (int) $data['account'], CarbonImmutable::parse($data['date']), $closing, $data['reference'], $lines);
        } catch (InvalidArgumentException|DomainException) {
            throw ValidationException::withMessages(['lines' => __('bank-reconciliation.errors.statement')]);
        }

        return to_route('bank-reconciliation.show', $id);
    }

    public function autoMatch(Request $request, int $statement, BankReconciliation $reconciliation): RedirectResponse
    {
        $this->attempt(fn () => $reconciliation->autoMatch($this->society(), $request->user(), $statement));

        return to_route('bank-reconciliation.show', $statement);
    }

    public function match(Request $request, int $line, BankReconciliation $reconciliation): RedirectResponse
    {
        $data = $request->validate(['journal_line' => ['nullable', 'integer', 'min:1'], 'note' => ['nullable', 'string', 'max:255']]);
        $this->attempt(fn () => $reconciliation->match($this->society(), $request->user(), $line,
            isset($data['journal_line']) ? (int) $data['journal_line'] : null, $data['note'] ?? null));

        return back();
    }

    public function review(Request $request, int $statement, BankReconciliation $reconciliation): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $reconciliation->review($this->society(), $request->user(), $statement, (bool) $data['approved'], $data['decision']));

        return to_route('bank-reconciliation.show', $statement);
    }

    private function signed(string $value): ?int
    {
        $value = trim(strtr($value, self::DIGITS));
        $negative = str_starts_with($value, '-') || str_starts_with($value, '−');
        $paisa = Money::parseTaka(ltrim($value, '-−'));

        return $paisa === null ? null : ($negative ? -$paisa : $paisa);
    }

    private function attempt(callable $callback): void
    {
        try {
            $callback();
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['reconciliation' => __('bank-reconciliation.errors.'.match ($error->getMessage()) {
                'Every statement line must be matched or explained.' => 'unmatched',
                'The ledger balance does not equal the statement closing balance.' => 'balance',
                'The ledger line does not match this statement line.' => 'mismatch',
                default => 'stale',
            })]);
        }
    }

    private function allowed(Request $request): void
    {
        abort_unless($request->user()->hasPermission(BankReconciliation::SUBMIT) || $request->user()->hasPermission(BankReconciliation::REVIEW), 403);
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
