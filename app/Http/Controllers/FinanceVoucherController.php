<?php

namespace App\Http\Controllers;

use App\Actions\FinanceVouchers;
use App\Actions\PostJournal;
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

class FinanceVoucherController extends Controller
{
    private const ERRORS = [
        'A voucher cannot be dated in the future.' => 'future',
        'Choose valid accounts for this voucher.' => 'accounts',
        'An open accounting period is required.' => 'period',
        'The posting would create a negative cash balance.' => 'negative_cash',
    ];

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canSubmit = $actor->hasPermission(FinanceVouchers::SUBMIT);
        $canReview = $actor->hasPermission(FinanceVouchers::REVIEW);
        abort_unless($canSubmit || $canReview, 403);
        $society = $this->society();
        $english = app()->isLocale('en');
        $name = fn (?string $code, ?string $bn, ?string $en): string => $code.' · '.($english ? ($en ?? $bn) : $bn);
        $blocked = DB::table('contribution_account_settings')->where('society_id', $society->id)->where('approved', true)
            ->get()->flatMap(fn (stdClass $row): array => [(int) $row->share_account_id, (int) $row->savings_account_id, (int) $row->advance_account_id])
            ->merge(DB::table('investment_disbursements')->distinct()->pluck('investment_account_id')->map(fn ($id): int => (int) $id))
            ->merge(DB::table('dividend_declarations')->where('society_id', $society->id)->distinct()->pluck('payable_account_id')->map(fn ($id): int => (int) $id))->all();

        return Inertia::render('finance/vouchers', [
            'copy' => __('finance-vouchers'),
            'canSubmit' => $canSubmit,
            'canApprove' => $actor->hasPermission(PostJournal::PERMISSION),
            'today' => now()->toDateString(),
            'accounts' => $canSubmit ? DB::table('ledger_accounts')->where('society_id', $society->id)->where('is_active', true)
                ->where('type', '!=', 'equity')->whereNotIn('id', $blocked)->orderBy('code')->get()
                ->map(fn (stdClass $account): array => ['id' => (int) $account->id, 'name' => $name($account->code, $account->name, $account->name_en),
                    'type' => $account->type, 'cash' => (bool) $account->enforce_nonnegative_balance]) : [],
            'projects' => $canSubmit ? DB::table('investment_projects')->where('society_id', $society->id)->orderBy('name')->get(['id', 'name']) : [],
            'vouchers' => DB::table('vouchers as voucher')
                ->join('ledger_accounts as counter', 'counter.id', '=', 'voucher.counter_account_id')
                ->join('ledger_accounts as cash', 'cash.id', '=', 'voucher.cash_account_id')
                ->join('users as submitter', 'submitter.id', '=', 'voucher.submitted_by')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'voucher.reviewed_by')
                ->leftJoin('journal_entries as reversal', 'reversal.reverses_journal_entry_id', '=', 'voucher.journal_entry_id')
                ->where('voucher.society_id', $society->id)->latest('voucher.id')
                ->paginate(15, ['voucher.*', 'counter.code as counter_code', 'counter.name as counter_name', 'counter.name_en as counter_name_en',
                    'cash.code as cash_code', 'cash.name as cash_name', 'cash.name_en as cash_name_en',
                    'submitter.name as submitter_name', 'reviewer.name as reviewer_name', 'reversal.id as reversal_id'])
                ->through(fn (stdClass $row): array => [
                    'id' => (int) $row->id, 'number' => $row->voucher_number, 'kind' => $row->kind, 'date' => $row->effective_on,
                    'amount' => (string) $row->amount_paisa, 'counter' => $name($row->counter_code, $row->counter_name, $row->counter_name_en),
                    'cash' => $name($row->cash_code, $row->cash_name, $row->cash_name_en), 'party' => $row->party,
                    'description' => $row->description, 'document' => $row->document_reference,
                    'submitter' => $row->submitter_name, 'reviewer' => $row->reviewer_name, 'decision' => $row->decision_reference,
                    'status' => $row->reviewed_at === null ? 'pending' : (! $row->approved ? 'rejected' : ($row->reversal_id === null ? 'posted' : 'reversed')),
                    'canReview' => $canReview && $row->reviewed_at === null && (int) $row->submitted_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, FinanceVouchers $vouchers): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(FinanceVouchers::KINDS)],
            'date' => ['required', 'date_format:Y-m-d'],
            'counter' => ['required', 'integer', 'min:1'],
            'cash' => ['required', 'integer', 'min:1', 'different:counter'],
            'amount' => ['required', 'string', 'max:20'],
            'description' => ['required', 'string', 'max:255'],
            'party' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:255'],
            'project' => ['nullable', 'integer', 'min:1'],
        ]);
        $amount = Money::parseTaka($data['amount']);
        if ($amount === null || $amount === 0) {
            throw ValidationException::withMessages(['amount' => __('finance-vouchers.errors.amount')]);
        }
        $this->attempt(fn () => $vouchers->submit($this->society(), $request->user(), $data['kind'], CarbonImmutable::parse($data['date']),
            (int) $data['counter'], (int) $data['cash'], $amount, $data['description'], $data['party'] ?? null, $data['document'] ?? null,
            isset($data['project']) ? (int) $data['project'] : null), 'counter');

        return to_route('finance-vouchers.index');
    }

    public function review(Request $request, int $voucher, FinanceVouchers $vouchers): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $vouchers->review($this->society(), $request->user(), $voucher, (bool) $data['approved'], $data['decision']), 'approved');

        return to_route('finance-vouchers.index');
    }

    private function attempt(callable $callback, string $field): void
    {
        try {
            $callback();
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => __('finance-vouchers.errors.accounts')]);
        } catch (DomainException $error) {
            throw ValidationException::withMessages([$field => __('finance-vouchers.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
