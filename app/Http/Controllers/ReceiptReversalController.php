<?php

namespace App\Http\Controllers;

use App\Actions\PostJournal;
use App\Actions\ReverseReceipt;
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

class ReceiptReversalController extends Controller
{
    private const ERRORS = [
        'The receipt was not found.' => 'not_found',
        'This receipt has already been reversed.' => 'reversed',
        'A reversal cannot be dated in the future.' => 'future',
        'A reversal cannot be dated before the receipt.' => 'before_receipt',
        'A reversal request for this receipt is already pending.' => 'pending',
        'Monthly dues already exist for this member, so the admission cannot be reversed.' => 'admission_dues',
        'The advance from this receipt has already been used. Reverse the later allocation first.' => 'advance_used',
        'An open accounting period is required.' => 'period',
        'The posting would create a negative cash balance.' => 'negative_cash',
    ];

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canRequest = $actor->hasPermission(ReverseReceipt::REQUEST);
        $canReview = $actor->hasPermission(ReverseReceipt::REVIEW);
        abort_unless($canRequest || $canReview, 403);
        $society = $this->society();

        return Inertia::render('receipts/reversals', [
            'copy' => __('receipt-reversals'),
            'canRequest' => $canRequest,
            'canApprove' => $actor->hasPermission(PostJournal::PERMISSION),
            'today' => now()->toDateString(),
            'prefill' => is_string($request->query('receipt')) ? substr($request->query('receipt'), 0, 32) : '',
            'requests' => DB::table('receipt_reversal_requests as request')
                ->join('receipts as receipt', 'receipt.id', '=', 'request.receipt_id')
                ->join('members as member', 'member.id', '=', 'receipt.member_id')
                ->join('users as requester', 'requester.id', '=', 'request.requested_by')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'request.reviewed_by')
                ->where('request.society_id', $society->id)->latest('request.id')
                ->paginate(15, ['request.*', 'receipt.receipt_number', 'receipt.amount_paisa', 'receipt.category', 'receipt.effective_on as receipt_on',
                    'member.member_number', 'requester.name as requester_name', 'reviewer.name as reviewer_name'])
                ->through(fn (stdClass $row): array => [
                    'id' => $row->id, 'receipt' => $row->receipt_number, 'member' => $row->member_number,
                    'amount' => (string) $row->amount_paisa, 'category' => $row->category, 'receiptOn' => $row->receipt_on,
                    'date' => $row->effective_on, 'reason' => $row->reason, 'requester' => $row->requester_name,
                    'reviewer' => $row->reviewer_name, 'decision' => $row->decision_reference,
                    'approved' => $row->approved === null ? null : (bool) $row->approved,
                    'canReview' => $canReview && $row->reviewed_at === null && (int) $row->requested_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, ReverseReceipt $reversals): RedirectResponse
    {
        $data = $request->validate([
            'receipt' => ['required', 'string', 'max:32'],
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $society = $this->society();
        $receipt = DB::table('receipts')->where('society_id', $society->id)->where('receipt_number', strtoupper(trim($data['receipt'])))->value('id');
        if ($receipt === null) {
            throw ValidationException::withMessages(['receipt' => __('receipt-reversals.errors.not_found')]);
        }
        $this->attempt(fn () => $reversals->request($society, $request->user(), (int) $receipt, CarbonImmutable::parse($data['date']), $data['reason']), 'receipt');

        return to_route('receipt-reversals.index');
    }

    public function review(Request $request, int $reversal, ReverseReceipt $reversals): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $reversals->review($this->society(), $request->user(), $reversal, (bool) $data['approved'], $data['decision']), 'approved');

        return to_route('receipt-reversals.index');
    }

    private function attempt(callable $callback, string $field): void
    {
        try {
            $callback();
        } catch (DomainException $error) {
            throw ValidationException::withMessages([$field => __('receipt-reversals.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
