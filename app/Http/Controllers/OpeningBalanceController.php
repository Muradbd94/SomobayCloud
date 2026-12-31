<?php

namespace App\Http\Controllers;

use App\Actions\OpeningBalances;
use App\Actions\PostJournal;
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

class OpeningBalanceController extends Controller
{
    private const ERRORS = [
        'Opening balances cannot be dated in the future.' => 'future',
        'Another opening balance submission is waiting for review.' => 'pending',
        'Opening balances are already posted. Reverse them before posting a replacement.' => 'posted',
        'Opening balances require active asset, liability or equity accounts.' => 'accounts',
        'Opening balances must be dated on or before the earliest posted entry.' => 'earlier_activity',
        'An open accounting period is required.' => 'period',
    ];

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canSubmit = $actor->hasPermission(OpeningBalances::SUBMIT);
        $canReview = $actor->hasPermission(OpeningBalances::REVIEW);
        abort_unless($canSubmit || $canReview, 403);
        $society = $this->society();
        $english = app()->isLocale('en');
        $label = fn (stdClass $account): string => $account->code.' · '.($english ? ($account->name_en ?? $account->name) : $account->name);

        $batches = DB::table('opening_balance_batches as batch')
            ->join('users as submitter', 'submitter.id', '=', 'batch.submitted_by')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'batch.reviewed_by')
            ->leftJoin('journal_entries as reversal', 'reversal.reverses_journal_entry_id', '=', 'batch.journal_entry_id')
            ->where('batch.society_id', $society->id)->latest('batch.id')
            ->paginate(10, ['batch.*', 'submitter.name as submitter_name', 'reviewer.name as reviewer_name', 'reversal.id as reversal_id']);
        $lines = DB::table('opening_balance_lines as line')
            ->join('ledger_accounts as account', 'account.id', '=', 'line.ledger_account_id')
            ->whereIn('line.opening_balance_batch_id', $batches->pluck('id'))
            ->orderByRaw("line.side = 'credit'")->orderBy('account.code')
            ->get(['line.opening_balance_batch_id', 'line.side', 'line.amount_paisa', 'account.code', 'account.name', 'account.name_en'])
            ->groupBy('opening_balance_batch_id');

        return Inertia::render('accounting/opening-balances', [
            'copy' => __('opening-balances'),
            'canSubmit' => $canSubmit,
            'today' => now()->toDateString(),
            'accounts' => $canSubmit ? DB::table('ledger_accounts')->where('society_id', $society->id)->where('is_active', true)
                ->whereIn('type', ['asset', 'liability', 'equity'])->orderBy('code')->get()
                ->map(fn (stdClass $account): array => ['id' => $account->id, 'name' => $label($account)]) : [],
            'batches' => $batches->through(fn (stdClass $batch): array => [
                'id' => $batch->id,
                'date' => $batch->effective_on,
                'evidence' => $batch->evidence_reference,
                'submitter' => $batch->submitter_name,
                'reviewer' => $batch->reviewer_name,
                'decision' => $batch->decision_reference,
                'status' => $batch->reviewed_at === null ? 'pending' : (! $batch->approved ? 'rejected' : ($batch->reversal_id === null ? 'posted' : 'reversed')),
                'canReview' => $canReview && $batch->reviewed_at === null && (int) $batch->submitted_by !== $actor->id,
                'canApprove' => $actor->hasPermission(PostJournal::PERMISSION),
                'lines' => $lines->get($batch->id, collect())->map(fn (stdClass $line): array => [
                    'account' => $label($line), 'side' => (string) $line->side, 'amount' => (string) $line->amount_paisa,
                ])->values(),
            ]),
        ]);
    }

    public function store(Request $request, OpeningBalances $openings): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'evidence' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:1000'],
            'lines.*.account' => ['nullable', 'integer', 'min:1'],
            'lines.*.debit' => ['nullable', 'string', 'max:20'],
            'lines.*.credit' => ['nullable', 'string', 'max:20'],
        ]);

        $lines = [];
        $errors = [];
        foreach ($data['lines'] as $index => $line) {
            $debit = trim((string) ($line['debit'] ?? ''));
            $credit = trim((string) ($line['credit'] ?? ''));
            if (($line['account'] ?? null) === null && $debit === '' && $credit === '') {
                continue;
            }
            $amount = Money::parseTaka($debit !== '' ? $debit : $credit);
            if (($line['account'] ?? null) === null || ($debit !== '') === ($credit !== '') || $amount === null || $amount === 0) {
                $errors["lines.{$index}"] = __('opening-balances.errors.line');

                continue;
            }
            $lines[] = ['ledger_account_id' => (int) $line['account'], 'side' => $debit !== '' ? 'debit' : 'credit', 'amount_paisa' => $amount];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $openings->submit($this->society(), $request->user(), CarbonImmutable::parse($data['date']), $lines, $data['evidence']);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['lines' => __(str_contains($error->getMessage(), 'balance')
                ? 'opening-balances.errors.unbalanced' : 'opening-balances.errors.lines')]);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['lines' => __('opening-balances.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }

        return to_route('opening-balances.index');
    }

    public function review(Request $request, int $batch, OpeningBalances $openings): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        try {
            $openings->review($this->society(), $request->user(), $batch, (bool) $data['approved'], $data['decision']);
        } catch (DomainException $error) {
            $key = self::ERRORS[$error->getMessage()] ?? ($error->getMessage() === 'The posting would create a negative cash balance.' ? 'negative_cash' : 'stale');

            throw ValidationException::withMessages(['approved' => __('opening-balances.errors.'.$key)]);
        }

        return to_route('opening-balances.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
