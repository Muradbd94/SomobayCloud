<?php

namespace App\Http\Controllers;

use App\Actions\AdmissionPolicy;
use App\Actions\CollectAdmission;
use App\Actions\PostJournal;
use App\Enums\LiveActivity;
use App\Models\Member;
use App\Models\Society;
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

class MemberAdmissionController extends Controller
{
    private const ERRORS = [
        'Live collection is not authorized for this society.' => 'not_authorized',
        'Only an approved member awaiting admission can be admitted.' => 'not_waiting',
        'An approved signed undertaking is required before admission.' => 'undertaking',
        'Choose an active cash, bank or wallet account.' => 'account',
        'No approved admission policy is in effect on this date.' => 'policy',
        'The admission policy requires no payment.' => 'no_payment',
        'A receipt cannot be dated in the future.' => 'future',
        'An open accounting period is required.' => 'period',
        'This request key was already used for a different payment.' => 'stale',
    ];

    public function show(Request $request, Member $member, AdmissionPolicy $policies): Response
    {
        $society = $this->society($member);
        $today = now()->toImmutable();
        $policy = $policies->effectiveAt($society, $today);
        $english = app()->isLocale('en');
        $application = $member->application;
        $receipt = $member->admission_receipt_id === null ? null : DB::table('receipts')->where('id', $member->admission_receipt_id)->first();
        $blockers = array_keys(array_filter([
            'not_authorized' => ! $society->hasVerifiedAuthorization(LiveActivity::Collection),
            'not_waiting' => $receipt === null && $member->status !== 'approved',
            'undertaking' => $member->undertakingRevision() === 0,
            'policy' => $policy === null,
            'posting' => ! $request->user()->hasPermission(PostJournal::PERMISSION),
        ]));
        $shares = $policy === null ? 0 : (int) $policy->initial_share_units * (int) $policy->share_unit_paisa;

        return Inertia::render('membership/admission', [
            'copy' => [...__('member-admission'), 'print' => __('receipt.view')],
            'member' => [
                'id' => $member->getKey(),
                'number' => $member->member_number,
                'name' => $english ? ($application->name_en ?? $application->name_bn) : $application->name_bn,
                'status' => $member->status,
            ],
            'policy' => $policy === null ? null : [
                'fee' => (string) $policy->admission_fee_paisa,
                'units' => (int) $policy->initial_share_units,
                'unit' => $policy->share_unit_paisa === null ? null : (string) $policy->share_unit_paisa,
                'shares' => (string) $shares,
                'total' => (string) ((int) $policy->admission_fee_paisa + $shares),
            ],
            'receipt' => $receipt === null ? null : [
                'number' => $receipt->receipt_number,
                'amount' => (string) $receipt->amount_paisa,
                'date' => $receipt->effective_on,
                'method' => $receipt->method,
                'printUrl' => $request->user()->hasPermission(ReceiptPrintController::PERMISSION) ? route('receipts.print', $receipt->id) : null,
            ],
            'blockers' => $receipt === null ? $blockers : [],
            'accounts' => DB::table('ledger_accounts')->where('society_id', $society->id)->where('type', 'asset')
                ->where('is_active', true)->where('enforce_nonnegative_balance', true)->orderBy('code')->get()
                ->map(fn (stdClass $account): array => ['id' => $account->id, 'name' => $account->code.' · '.($english ? ($account->name_en ?? $account->name) : $account->name)]),
            'methods' => CollectAdmission::METHODS,
            'today' => $today->toDateString(),
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, Member $member, CollectAdmission $admissions): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'account' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(CollectAdmission::METHODS)],
            'reference' => ['nullable', 'required_unless:method,cash', 'string', 'max:255'],
            'request_key' => ['required', 'string', 'regex:/\A[A-Za-z0-9-]{16,64}\z/'],
        ]);

        try {
            $admissions->handle($this->society($member), $request->user(), $member, CarbonImmutable::parse($data['date']),
                (int) $data['account'], $data['method'], $data['reference'] ?? null, $data['request_key']);
        } catch (DomainException $error) {
            $key = self::ERRORS[$error->getMessage()]
                ?? ($error->getMessage() === 'The posting would create a negative cash balance.' ? 'account' : 'stale');

            throw ValidationException::withMessages(['admission' => __('member-admission.errors.'.$key)]);
        }

        return to_route('member-register.admission', $member);
    }

    private function society(Member $member): Society
    {
        return Society::query()->where('code', 'kalinagar')->whereKey($member->society_id)->firstOrFail();
    }
}
