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

    public const MEDIA = ['logo', 'favicon', 'touch_icon', 'landing_image', 'loader'];

    private const MEDIA_DEFAULTS = [
        'favicon' => 'favicon.ico',
        'touch_icon' => 'apple-touch-icon.png',
        'loader' => 'images/cooperative-loader.jpg',
    ];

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
            'media' => $this->mediaUrls($society),
            'reviews' => SocietyProfileReview::query()->where('society_id', $society->getKey())
                ->latest('id')->paginate(20)->through(fn (SocietyProfileReview $review) => [
                    'id' => $review->getKey(),
                    'profile' => collect($review->profile)->only(self::FIELDS)->all(),
                    'media' => $this->mediaUrls($society, $review),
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
            'logo' => ['nullable', 'prohibits:reset_media.logo', File::types(['png', 'jpg', 'jpeg', 'webp'])->max(2048)],
            'favicon' => ['nullable', 'prohibits:reset_media.favicon', File::types(['png', 'ico'])->max(256)],
            'touch_icon' => ['nullable', 'prohibits:reset_media.touch_icon', File::types(['png'])->max(512)],
            'landing_image' => ['nullable', 'prohibits:reset_media.landing_image', File::types(['png', 'jpg', 'jpeg', 'webp'])->max(2048)],
            'loader' => ['nullable', 'prohibits:reset_media.loader', File::types(['gif'])->max(512)],
            'reset_media' => ['sometimes', 'array:'.implode(',', self::MEDIA)],
            'reset_media.*' => ['boolean'],
        ]);
        $data['fiscal_start_month'] = (int) $data['fiscal_start_month'];
        $data['fiscal_start_day'] = (int) $data['fiscal_start_day'];
        if (! checkdate($data['fiscal_start_month'], $data['fiscal_start_day'], 2001)) {
            throw ValidationException::withMessages(['fiscal_start_day' => __('society-profile.invalid_fiscal_date')]);
        }

        $uploads = [];
        try {
            foreach (self::MEDIA as $slot) {
                $file = $data[$slot] ?? null;
                if ($file instanceof UploadedFile) {
                    $path = $file->store('society-media', 'local');
                    abort_if($path === false, 500);
                    $uploads[$slot] = $path;
                }
            }

            DB::transaction(function () use ($request, $data, $uploads): void {
                $society = $this->society(lock: true);
                if ($society->profile_revision !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['revision' => __('society-profile.stale')]);
                }

                $profile = array_intersect_key($data, array_flip(self::FIELDS));
                foreach (self::MEDIA as $slot) {
                    $attribute = $slot.'_path';
                    $profile[$attribute] = $request->boolean('reset_media.'.$slot)
                        ? null
                        : ($uploads[$slot] ?? $society->getAttribute($attribute));
                }
                SocietyProfileReview::query()->forceCreate([
                    'society_id' => $society->getKey(),
                    'base_revision' => $society->profile_revision,
                    'profile' => $profile,
                    'submitted_by' => $request->user()->id,
                ]);
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete(array_values($uploads));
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
                foreach (self::MEDIA as $slot) {
                    $path = $proposal->profile[$slot.'_path'] ?? null;
                    abort_if(is_string($path) && ! Storage::disk('local')->exists($path), 409);
                }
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

    public function showMedia(string $slot): StreamedResponse|RedirectResponse
    {
        abort_unless(in_array($slot, self::MEDIA, true), 404);
        $path = $this->society()->getAttribute($slot.'_path');
        if (! is_string($path) && isset(self::MEDIA_DEFAULTS[$slot])) {
            return redirect()->to(asset(self::MEDIA_DEFAULTS[$slot]), headers: ['Cache-Control' => 'no-store']);
        }

        return $this->logo(is_string($path) ? $path : null);
    }

    public function reviewMedia(SocietyProfileReview $review, string $slot): StreamedResponse
    {
        abort_unless(in_array($slot, self::MEDIA, true) && $review->society_id === $this->society()->getKey(), 404);
        $path = $review->profile[$slot.'_path'] ?? null;

        return $this->logo(is_string($path) ? $path : null);
    }

    /** @return array<string, string|null> */
    private function mediaUrls(Society $society, ?SocietyProfileReview $review = null): array
    {
        $urls = [];
        foreach (self::MEDIA as $slot) {
            $attribute = $slot.'_path';
            $path = $review === null ? $society->getAttribute($attribute) : ($review->profile[$attribute] ?? null);
            $urls[$slot] = match (true) {
                ! is_string($path) => null,
                $review !== null => route('society-profile.media', [$review, $slot]),
                default => route('society-media.show', ['slot' => $slot, 'v' => $society->profile_revision]),
            };
        }

        return $urls;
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
