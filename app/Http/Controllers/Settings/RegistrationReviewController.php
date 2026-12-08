<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\RegistrationReview;
use App\Models\Society;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class RegistrationReviewController extends Controller
{
    public const PERMISSION = 'registration.manage';

    public function index(Request $request): Response
    {
        $society = $this->society();

        return Inertia::render('settings/registration', [
            'copy' => __('registration'),
            'reviews' => RegistrationReview::query()->where('society_id', $society->getKey())
                ->latest('id')->paginate(20)->through(fn (RegistrationReview $review) => [
                    'id' => $review->id,
                    'number' => $review->registration_number,
                    'approved' => $review->approved,
                    'canDecide' => $review->reviewed_by === null && $review->submitted_by !== $request->user()->id,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'registration_number' => ['required', 'string', 'max:255'],
            'evidence' => ['required', File::types(['pdf'])->max(10 * 1024)],
        ]);
        $society = $this->society();
        $file = $data['evidence'];
        abort_unless($file instanceof UploadedFile, 422);
        $path = $file->store('registration', 'local');
        abort_if($path === false, 500);

        try {
            RegistrationReview::query()->forceCreate([
                'society_id' => $society->getKey(),
                'submitted_by' => $request->user()->id,
                'registration_number' => $data['registration_number'],
                'evidence_path' => $path,
            ]);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return to_route('registration-review.index');
    }

    public function download(RegistrationReview $review): StreamedResponse
    {
        abort_unless($review->society_id === $this->society()->getKey(), 404);
        abort_unless(Storage::disk('local')->exists($review->evidence_path), 404);

        return Storage::disk('local')->download($review->evidence_path, 'registration.pdf', [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function decide(Request $request, RegistrationReview $review): RedirectResponse
    {
        $request->validate(['approved' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $review): void {
            $society = $this->society(lock: true);
            $submission = RegistrationReview::query()->whereKey($review->id)
                ->where('society_id', $society->getKey())->lockForUpdate()->firstOrFail();
            abort_if($submission->submitted_by === $request->user()->id, 403);
            abort_if($submission->reviewed_by !== null, 409);
            $approved = $request->boolean('approved');
            if ($approved) {
                abort_unless(Storage::disk('local')->exists($submission->evidence_path), 409);
                $society->forceFill([
                    'registration_number' => $submission->registration_number,
                    'registration_evidence_path' => $submission->evidence_path,
                    'registration_verified_by' => $request->user()->id,
                    'registration_verified_at' => now(),
                ])->save();
                $society->authorizations()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }

            $submission->forceFill([
                'approved' => $approved,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ])->save();
        });

        return to_route('registration-review.index');
    }

    private function society(bool $lock = false): Society
    {
        return Society::query()->where('code', 'kalinagar')->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }
}
