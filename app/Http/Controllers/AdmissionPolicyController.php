<?php

namespace App\Http\Controllers;

use App\Actions\AdmissionPolicy;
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

class AdmissionPolicyController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canPropose = $actor->hasPermission(AdmissionPolicy::PROPOSE);
        $canReview = $actor->hasPermission(AdmissionPolicy::REVIEW);
        abort_unless($canPropose || $canReview, 403);
        $society = $this->society();
        $english = app()->isLocale('en');
        $label = fn (?string $code, ?string $bn, ?string $en): ?string => $code === null ? null : $code.' · '.($english ? ($en ?? $bn) : $bn);
        $accounts = fn (string $type) => DB::table('ledger_accounts')->where('society_id', $society->id)->where('type', $type)
            ->where('is_active', true)->orderBy('code')->get()
            ->map(fn (stdClass $account): array => ['id' => $account->id, 'name' => (string) $label($account->code, $account->name, $account->name_en)]);

        return Inertia::render('settings/admission-policy', [
            'copy' => __('admission-policy'),
            'canPropose' => $canPropose,
            'incomeAccounts' => $canPropose ? $accounts('income') : [],
            'equityAccounts' => $canPropose ? $accounts('equity') : [],
            'current' => app(AdmissionPolicy::class)->effectiveAt($society, now()->toImmutable())?->id,
            'policies' => DB::table('admission_policies as policy')
                ->leftJoin('ledger_accounts as fee', 'fee.id', '=', 'policy.fee_income_account_id')
                ->leftJoin('ledger_accounts as share', 'share.id', '=', 'policy.share_capital_account_id')
                ->join('users as submitter', 'submitter.id', '=', 'policy.submitted_by')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'policy.reviewed_by')
                ->where('policy.society_id', $society->id)->orderByDesc('policy.effective_on')->orderByDesc('policy.id')
                ->paginate(10, ['policy.*', 'fee.code as fee_code', 'fee.name as fee_name', 'fee.name_en as fee_name_en',
                    'share.code as share_code', 'share.name as share_name', 'share.name_en as share_name_en',
                    'submitter.name as submitter_name', 'reviewer.name as reviewer_name'])
                ->through(fn (stdClass $policy): array => [
                    'id' => $policy->id,
                    'date' => $policy->effective_on,
                    'fee' => (string) $policy->admission_fee_paisa,
                    'feeAccount' => $label($policy->fee_code, $policy->fee_name, $policy->fee_name_en),
                    'units' => (int) $policy->initial_share_units,
                    'unit' => $policy->share_unit_paisa === null ? null : (string) $policy->share_unit_paisa,
                    'shareAccount' => $label($policy->share_code, $policy->share_name, $policy->share_name_en),
                    'resolution' => $policy->resolution_reference,
                    'submitter' => $policy->submitter_name,
                    'reviewer' => $policy->reviewer_name,
                    'decision' => $policy->decision_reference,
                    'approved' => $policy->approved === null ? null : (bool) $policy->approved,
                    'canReview' => $canReview && $policy->reviewed_at === null && (int) $policy->submitted_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, AdmissionPolicy $policies): RedirectResponse
    {
        $request->merge(['units' => strtr((string) $request->input('units', ''), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'])]);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'fee' => ['required', 'string', 'max:20'],
            'fee_account' => ['nullable', 'integer', 'min:1'],
            'units' => ['required', 'integer', 'between:0,100000'],
            'unit' => ['nullable', 'string', 'max:20'],
            'share_account' => ['nullable', 'integer', 'min:1'],
            'resolution' => ['required', 'string', 'max:255'],
        ]);
        $fee = Money::parseTaka($data['fee']);
        $unit = ($data['unit'] ?? '') === '' ? null : Money::parseTaka($data['unit']);
        if ($fee === null) {
            throw ValidationException::withMessages(['fee' => __('admission-policy.errors.amount')]);
        }
        if (($data['unit'] ?? '') !== '' && $unit === null) {
            throw ValidationException::withMessages(['unit' => __('admission-policy.errors.amount')]);
        }
        $units = (int) $data['units'];

        try {
            $policies->propose($this->society(), $request->user(), CarbonImmutable::parse($data['date']), $fee,
                $fee > 0 && isset($data['fee_account']) ? (int) $data['fee_account'] : null, $units, $units > 0 ? $unit : null,
                $units > 0 && isset($data['share_account']) ? (int) $data['share_account'] : null, $data['resolution']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['fee' => __('admission-policy.errors.inconsistent')]);
        } catch (DomainException) {
            throw ValidationException::withMessages(['fee' => __('admission-policy.errors.accounts')]);
        }

        return to_route('admission-policy.index');
    }

    public function review(Request $request, int $policy, AdmissionPolicy $policies): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        try {
            $policies->decide($this->society(), $request->user(), $policy, (bool) $data['approved'], $data['decision']);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['approved' => __('admission-policy.errors.'.match ($error->getMessage()) {
                'An approved admission policy already exists for this date.' => 'duplicate',
                'The admission fee needs an active income account and shares need an active equity account.' => 'accounts',
                default => 'stale',
            })]);
        }

        return to_route('admission-policy.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
