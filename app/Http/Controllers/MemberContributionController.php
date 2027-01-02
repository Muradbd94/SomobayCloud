<?php

namespace App\Http\Controllers;

use App\Actions\CollectAdmission;
use App\Actions\CollectContribution;
use App\Actions\ContributionAccounts;
use App\Actions\GenerateContributionObligations;
use App\Actions\PostJournal;
use App\Actions\ReverseReceipt;
use App\Enums\LiveActivity;
use App\Models\Member;
use App\Models\Society;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class MemberContributionController extends Controller
{
    private const ERRORS = [
        'Live collection is not authorized for this society.' => 'not_authorized',
        'Contributions can be collected only from active members.' => 'not_active',
        'No approved contribution accounts are in effect on this date.' => 'accounts',
        'Choose an active cash, bank or wallet account.' => 'cash_account',
        'A receipt cannot be dated in the future.' => 'future',
        'An open accounting period is required.' => 'period',
        'There is no advance to apply or nothing is outstanding.' => 'nothing_to_apply',
    ];

    public function show(Request $request, Member $member, CollectContribution $collector, ContributionAccounts $accounts): Response
    {
        $society = $this->society($member);
        $today = now()->toImmutable();
        $english = app()->isLocale('en');
        $application = $member->application;
        $canPrint = $request->user()->hasPermission(ReceiptPrintController::PERMISSION);
        $canReverse = $request->user()->hasPermission(ReverseReceipt::REQUEST);
        $posted = $request->session()->get('posted_contribution');

        return Inertia::render('membership/contributions', [
            'copy' => [...__('member-contributions'), 'methods' => __('member-admission.methods'), 'print' => __('receipt.print'),
                'reversed' => __('receipt-reversals.approved'), 'request_reversal' => __('receipt-reversals.submit')],
            'member' => [
                'id' => $member->getKey(),
                'number' => $member->member_number,
                'name' => $english ? ($application->name_en ?? $application->name_bn) : $application->name_bn,
            ],
            'dues' => array_map(fn (array $row): array => [
                'id' => $row['id'], 'period' => substr($row['period'], 0, 7), 'dueOn' => $row['due_on'],
                'amount' => (string) $row['amount'], 'paid' => (string) $row['paid'],
                'status' => GenerateContributionObligations::status($row['period'], $row['due_on'], $row['amount'], $row['paid'], $today),
            ], CollectContribution::obligations((int) $member->getKey())),
            'advance' => (string) $collector->advanceBalance($member),
            'blockers' => array_keys(array_filter([
                'not_authorized' => ! $society->hasVerifiedAuthorization(LiveActivity::Collection),
                'not_active' => $member->status !== 'active',
                'accounts' => $accounts->effectiveAt($society, $today) === null,
                'posting' => ! $request->user()->hasPermission(PostJournal::PERMISSION),
            ])),
            'accounts' => DB::table('ledger_accounts')->where('society_id', $society->id)->where('type', 'asset')
                ->where('is_active', true)->where('enforce_nonnegative_balance', true)->orderBy('code')->get()
                ->map(fn (stdClass $account): array => ['id' => $account->id, 'name' => $account->code.' · '.($english ? ($account->name_en ?? $account->name) : $account->name)]),
            'methods' => CollectAdmission::METHODS,
            'receipts' => DB::table('receipts')->where('member_id', $member->getKey())->where('category', 'contribution')
                ->orderByDesc('id')->limit(10)->get()->map(fn (stdClass $receipt): array => [
                    'id' => $receipt->id, 'number' => $receipt->receipt_number, 'date' => $receipt->effective_on,
                    'amount' => (string) $receipt->amount_paisa, 'printUrl' => $canPrint ? route('receipts.print', $receipt->id) : null,
                    'viewUrl' => $canPrint ? route('receipts.show', $receipt->id) : null,
                    'reversed' => $receipt->reversed_at !== null,
                    'reverseUrl' => $canReverse && $receipt->reversed_at === null ? route('receipt-reversals.index', ['receipt' => $receipt->receipt_number]) : null,
                ]),
            'today' => $today->toDateString(),
            'postedReceipt' => is_array($posted) && $posted['member'] === $member->getKey()
                ? ['number' => $posted['number'], 'amount' => $posted['amount'],
                    'printUrl' => $canPrint ? route('receipts.print', $posted['id']) : null] : null,
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, Member $member, CollectContribution $collector): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'string', 'max:20'],
            'account' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(CollectAdmission::METHODS)],
            'reference' => ['nullable', 'required_unless:method,cash', 'string', 'max:255'],
            'request_key' => ['required', 'string', 'regex:/\A[A-Za-z0-9-]{16,64}\z/'],
        ], [
            'date.required' => __('member-contributions.errors.date'),
            'date.date_format' => __('member-contributions.errors.date'),
            'date.before_or_equal' => __('member-contributions.errors.future'),
            'amount.*' => __('member-contributions.errors.amount'),
            'account.*' => __('member-contributions.errors.cash_account'),
            'method.*' => __('member-contributions.errors.method'),
            'reference.required_unless' => __('member-contributions.errors.reference'),
            'reference.max' => __('member-contributions.errors.reference_length'),
            'request_key.*' => __('member-contributions.errors.stale'),
        ]);
        $amount = Money::parseTaka($data['amount']);
        if ($amount === null || $amount === 0) {
            throw ValidationException::withMessages(['amount' => __('member-contributions.errors.amount')]);
        }
        $receipt = $this->attempt(fn () => $collector->collect($this->society($member), $request->user(), $member, CarbonImmutable::parse($data['date']),
            (int) $data['account'], $data['method'], $data['reference'] ?? null, $amount, $data['request_key']));

        return to_route('member-register.contributions', $member)->with('posted_contribution', [
            'member' => $member->getKey(), 'number' => $receipt['receipt_number'],
            'id' => $receipt['receipt_id'], 'amount' => (string) $amount,
        ]);
    }

    public function applyAdvance(Request $request, Member $member, CollectContribution $collector): RedirectResponse
    {
        $data = $request->validate(['request_key' => ['required', 'string', 'regex:/\A[A-Za-z0-9-]{16,64}\z/']]);
        $this->attempt(fn () => $collector->applyAdvance($this->society($member), $request->user(), $member, now()->toImmutable(), $data['request_key']));

        return to_route('member-register.contributions', $member);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function attempt(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['collection' => __('member-contributions.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }
    }

    private function society(Member $member): Society
    {
        return Society::query()->where('code', 'kalinagar')->whereKey($member->society_id)->firstOrFail();
    }
}
