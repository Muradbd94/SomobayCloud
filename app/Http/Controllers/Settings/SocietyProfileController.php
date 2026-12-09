<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Society;
use App\Models\SocietyProfileReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SocietyProfileController extends Controller
{
    public const PERMISSION = 'society-profile.manage';

    private const FIELDS = [
        'name_bn', 'name_en', 'address_bn', 'address_en', 'contact_email', 'contact_phone',
        'fiscal_start_month', 'fiscal_start_day',
    ];

    public function index(Request $request): Response
    {
        $society = $this->society();

        return Inertia::render('settings/society-profile', [
            'copy' => __('society-profile'),
            'profile' => $society->only(self::FIELDS),
            'revision' => $society->profile_revision,
            'reviews' => SocietyProfileReview::query()->where('society_id', $society->getKey())
                ->latest('id')->paginate(20)->through(fn (SocietyProfileReview $review) => [
                    'id' => $review->getKey(),
                    'profile' => $review->profile,
                    'approved' => $review->approved,
                    'current' => $review->base_revision === $society->profile_revision,
                    'canDecide' => $review->reviewed_by === null && $review->submitted_by !== $request->user()->id,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        foreach (['fiscal_start_month', 'fiscal_start_day'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => strtr($value, [
                    '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                    '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
                ])]);
            }
        }

        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'name_bn' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'address_bn' => ['present', 'nullable', 'string', 'max:500'],
            'address_en' => ['present', 'nullable', 'string', 'max:500'],
            'contact_email' => ['present', 'nullable', 'email', 'max:255'],
            'contact_phone' => ['present', 'nullable', 'string', 'max:32', 'regex:/^\+?[0-9০-৯ ()-]+$/u'],
            'fiscal_start_month' => ['required', 'integer', 'between:1,12'],
            'fiscal_start_day' => ['required', 'integer', 'between:1,31'],
        ]);
        $data['fiscal_start_month'] = (int) $data['fiscal_start_month'];
        $data['fiscal_start_day'] = (int) $data['fiscal_start_day'];
        if (! checkdate($data['fiscal_start_month'], $data['fiscal_start_day'], 2001)) {
            throw ValidationException::withMessages(['fiscal_start_day' => __('society-profile.invalid_fiscal_date')]);
        }

        DB::transaction(function () use ($request, $data): void {
            $society = $this->society(lock: true);
            if ($society->profile_revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => __('society-profile.stale')]);
            }

            unset($data['revision']);
            SocietyProfileReview::query()->forceCreate([
                'society_id' => $society->getKey(),
                'base_revision' => $society->profile_revision,
                'profile' => $data,
                'submitted_by' => $request->user()->id,
            ]);
        });

        return to_route('society-profile.index');
    }

    public function decide(Request $request, SocietyProfileReview $review): RedirectResponse
    {
        $request->validate(['approved' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $review): void {
            $society = $this->society(lock: true);
            $proposal = SocietyProfileReview::query()->whereKey($review->getKey())
                ->where('society_id', $society->getKey())->lockForUpdate()->firstOrFail();
            abort_if($proposal->submitted_by === $request->user()->id, 403);
            abort_if($proposal->reviewed_by !== null, 409);

            $approved = $request->boolean('approved');
            if ($approved) {
                abort_if($proposal->base_revision !== $society->profile_revision, 409);
                $society->forceFill([...$proposal->profile, 'profile_revision' => $society->profile_revision + 1])->save();
            }

            $proposal->forceFill([
                'approved' => $approved,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ])->save();
        });

        return to_route('society-profile.index');
    }

    private function society(bool $lock = false): Society
    {
        return Society::query()->where('code', 'kalinagar')->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }
}
