<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ContributionPolicyVersion;
use App\Models\Society;
use App\Support\TakaInput;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContributionPolicyController extends Controller
{
    public const PERMISSION = 'contribution-policy.manage';

    public function index(Request $request): Response
    {
        return Inertia::render('settings/contribution-policy', [
            'copy' => __('contribution-policy'),
            'versions' => $this->society()->contributionPolicies()->latest('effective_from')->latest('id')->paginate(20)->through(
                fn (ContributionPolicyVersion $version) => [
                    'id' => $version->getKey(),
                    'effectiveFrom' => $version->effective_from->toDateString(),
                    'amount' => $version->monthly_amount_paisa,
                    'dueDay' => $version->due_day,
                    'shareBasisPoints' => $version->share_basis_points,
                    'shareUnit' => $version->share_unit_paisa,
                    'reference' => $version->approval_reference,
                    'approved' => $version->approved_at !== null,
                    'rejected' => $version->rejected_at !== null,
                    'rejectionReason' => $version->rejection_reason,
                    'canApprove' => $version->approved_at === null && $version->rejected_at === null && $version->submitted_by !== null
                        && $version->submitted_by !== $request->user()->id,
                ],
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        TakaInput::normalize($request, ['monthly_amount_paisa', 'share_unit_paisa']);

        foreach (['monthly_amount_paisa', 'due_day', 'share_basis_points', 'share_unit_paisa'] as $field) {
            $input = $request->input($field);
            if (is_string($input)) {
                $request->merge([$field => strtr($input, [
                    '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                    '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
                ])]);
            }
        }

        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d', 'regex:/-01$/D'],
            'monthly_amount_paisa' => ['required', 'integer', 'between:1,100000000000'],
            'due_day' => ['required', 'integer', 'between:1,31'],
            'share_basis_points' => ['required', 'integer', 'between:0,10000'],
            'share_unit_paisa' => ['nullable', 'integer', 'between:1,100000000000'],
            'approval_reference' => ['required', 'string', 'max:255'],
        ]);

        $shares = (int) $data['share_basis_points'];
        $unit = (int) ($data['share_unit_paisa'] ?? 0);
        if ($shares > 0 && ($unit === 0 || ($shares === 10000 && (int) $data['monthly_amount_paisa'] % $unit !== 0))) {
            throw ValidationException::withMessages(['share_unit_paisa' => __('contribution-policy.invalid_unit')]);
        }

        try {
            $this->society()->contributionPolicies()->forceCreate([
                ...$data,
                'share_unit_paisa' => $shares === 0 ? null : $unit,
                'submitted_by' => $request->user()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['effective_from' => __('contribution-policy.duplicate_date')]);
        }

        return to_route('contribution-policy.index');
    }

    public function approve(Request $request, ContributionPolicyVersion $policy): RedirectResponse
    {
        return $this->decide($request, $policy, null);
    }

    public function reject(Request $request, ContributionPolicyVersion $policy): RedirectResponse
    {
        $request->validate(['rejection_reason' => ['required', 'string', 'max:500']]);

        return $this->decide($request, $policy, $request->string('rejection_reason')->toString());
    }

    private function decide(Request $request, ContributionPolicyVersion $policy, ?string $reason): RedirectResponse
    {
        DB::transaction(function () use ($request, $policy, $reason): void {
            $version = $this->society()->contributionPolicies()->whereKey($policy->getKey())->lockForUpdate()->firstOrFail();
            abort_if($version->submitted_by === null || $version->submitted_by === $request->user()->id, 403);
            abort_if($version->approved_at !== null || $version->rejected_at !== null, 409);
            $version->forceFill($reason === null
                ? ['approved_at' => now(), 'approved_by' => $request->user()->id]
                : ['rejected_at' => now(), 'rejected_by' => $request->user()->id, 'rejection_reason' => $reason]
            )->save();
        });

        return to_route('contribution-policy.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
