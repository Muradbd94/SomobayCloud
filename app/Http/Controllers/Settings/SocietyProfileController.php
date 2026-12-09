<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Society;
use App\Models\SocietyProfileReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SocietyProfileController extends Controller
{
    public const PERMISSION = 'society-profile.manage';

    private const FIELDS = [
        'name_bn', 'name_en', 'address_bn', 'address_en', 'contact_email', 'contact_phone',
        'fiscal_start_month', 'fiscal_start_day', 'default_locale', 'date_style',
    ];

    public function index(Request $request): Response
    {
        $society = $this->society();

        return Inertia::render('settings/society-profile', [
            'copy' => __('society-profile'),
            'profile' => $society->only(self::FIELDS),
            'revision' => $society->profile_revision,
            'logoUrl' => $society->logo_path === null ? null : route('society-logo.show'),
            'reviews' => SocietyProfileReview::query()->where('society_id', $society->getKey())
                ->latest('id')->paginate(20)->through(fn (SocietyProfileReview $review) => [
                    'id' => $review->getKey(),
                    'profile' => collect($review->profile)->only(self::FIELDS)->all(),
                    'logoUrl' => isset($review->profile['logo_path']) ? route('society-profile.logo', $review) : null,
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
            'default_locale' => ['sometimes', 'required', 'in:bn,en'],
            'date_style' => ['sometimes', 'required', 'in:short,medium,long'],
            'logo' => ['nullable', File::types(['png', 'jpg', 'jpeg', 'webp'])->max(2048)],
        ]);
        $data['fiscal_start_month'] = (int) $data['fiscal_start_month'];
        $data['fiscal_start_day'] = (int) $data['fiscal_start_day'];
        if (! checkdate($data['fiscal_start_month'], $data['fiscal_start_day'], 2001)) {
            throw ValidationException::withMessages(['fiscal_start_day' => __('society-profile.invalid_fiscal_date')]);
        }

        $file = $data['logo'] ?? null;
        $logoPath = $file instanceof UploadedFile ? $file->store('society-logos', 'local') : null;
        abort_if($logoPath === false, 500);

        try {
            DB::transaction(function () use ($request, $data, $logoPath): void {
                $society = $this->society(lock: true);
                if ($society->profile_revision !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['revision' => __('society-profile.stale')]);
                }

                unset($data['revision'], $data['logo']);
                SocietyProfileReview::query()->forceCreate([
                    'society_id' => $society->getKey(),
                    'base_revision' => $society->profile_revision,
                    'profile' => [...$data, 'logo_path' => $logoPath ?? $society->logo_path],
                    'submitted_by' => $request->user()->id,
                ]);
            });
        } catch (Throwable $error) {
            if (is_string($logoPath)) {
                Storage::disk('local')->delete($logoPath);
            }
            throw $error;
        }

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
                $logo = $proposal->profile['logo_path'] ?? null;
                abort_if(is_string($logo) && ! Storage::disk('local')->exists($logo), 409);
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

    public function showLogo(): StreamedResponse
    {
        return $this->logo($this->society()->logo_path);
    }

    public function reviewLogo(SocietyProfileReview $review): StreamedResponse
    {
        abort_unless($review->society_id === $this->society()->getKey(), 404);
        $path = $review->profile['logo_path'] ?? null;

        return $this->logo(is_string($path) ? $path : null);
    }

    private function logo(?string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($path !== null && $disk->exists($path), 404);

        return $disk->response($path, headers: ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function society(bool $lock = false): Society
    {
        return Society::query()->where('code', 'kalinagar')->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }
}
