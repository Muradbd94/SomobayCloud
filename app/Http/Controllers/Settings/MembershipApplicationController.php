<?php

namespace App\Http\Controllers\Settings;

use App\Auth\LoginIdentifier;
use App\Http\Controllers\Controller;
use App\Models\MembershipApplication;
use App\Models\Society;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MembershipApplicationController extends Controller
{
    public const PERMISSION = 'membership.intake';

    public function index(): Response
    {
        return Inertia::render('membership/applications', [
            'copy' => __('membership-applications'),
            'applications' => MembershipApplication::query()->where('society_id', $this->societyId())
                ->latest('id')->paginate(20, ['id', 'name_bn', 'name_en', 'status']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $mobile = $request->input('mobile');
        $identifier = is_string($mobile) ? LoginIdentifier::parse($mobile) : null;
        if ($identifier !== null && $identifier['column'] === 'mobile') {
            $request->merge(['mobile' => $identifier['value']]);
        }

        $nationalId = $request->input('national_id');
        if (is_string($nationalId)) {
            $request->merge(['national_id' => strtr($nationalId, [
                '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            ])]);
        }

        $data = $request->validate([
            'name_bn' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'regex:/^01[0-9]{9}$/D'],
            'email' => ['nullable', 'email', 'max:255'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today'],
            'national_id' => ['required', 'string', 'regex:/^(?:[0-9]{10}|[0-9]{13}|[0-9]{17})$/D'],
        ]);

        $societyId = $this->societyId();
        $digest = hash_hmac('sha256', 'membership-nid|'.$societyId.'|'.$data['national_id'], config()->string('app.key'));
        try {
            MembershipApplication::query()->forceCreate([
                ...$data,
                'society_id' => $societyId,
                'submitted_by' => $request->user()->id,
                'national_id_digest' => $digest,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['national_id' => __('membership-applications.duplicate_identity')]);
        }

        return to_route('membership-applications.index');
    }

    private function societyId(): int
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail()->id;
    }
}
