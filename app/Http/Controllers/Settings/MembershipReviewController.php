<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\MembershipApplication;
use App\Models\MembershipApplicationDocument;
use App\Models\Society;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MembershipReviewController extends Controller
{
    public const PERMISSION = 'membership.review';

    public const VIEW = 'membership.applications-view';

    public function upload(Request $request, MembershipApplication $application): RedirectResponse
    {
        $file = $request->validate(['evidence' => ['required', File::types(['pdf'])->max(10 * 1024)]])['evidence'];
        abort_unless($file instanceof UploadedFile, 422);
        $this->current($application);
        $path = $file->store('membership-evidence', 'local');
        abort_if($path === false, 500);

        try {
            DB::transaction(function () use ($application, $request, $path): void {
                $locked = $this->current($application, lock: true);
                abort_if($locked->status !== 'pending', 409);
                $locked->documents()->forceCreate(['path' => $path, 'uploaded_by' => $request->user()->id]);
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return to_route('membership-applications.index');
    }

    public function download(MembershipApplication $application, MembershipApplicationDocument $document): StreamedResponse
    {
        $current = $this->current($application);
        $evidence = $current->documents()->whereKey($document->getKey())->firstOrFail();
        abort_unless(Storage::disk('local')->exists($evidence->path), 404);

        return Storage::disk('local')->download($evidence->path, 'membership-evidence.pdf', [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(Request $request, MembershipApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:verified,approved,rejected'],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($application, $request, $data): void {
            $locked = $this->current($application, lock: true);
            $actor = $request->user()->id;
            $decision = $data['decision'];
            if ($decision === 'verified') {
                abort_unless($locked->status === 'pending', 409);
            } else {
                abort_unless($locked->status === 'verified', 409);
                $verification = $locked->events()->where('to_status', 'verified')->first();
                abort_if($verification === null, 409);
                abort_if($locked->submitted_by === $actor
                    || $locked->documents()->where('uploaded_by', $actor)->exists()
                    || $verification->actor_id === $actor, 403);
            }

            if ($decision !== 'rejected') {
                $paths = $locked->documents()->pluck('path');
                abort_if($paths->isEmpty() || ! $paths->every(fn (string $path): bool => Storage::disk('local')->exists($path)), 409);
            }

            $locked->events()->forceCreate([
                'actor_id' => $actor,
                'from_status' => $locked->status,
                'to_status' => $decision,
                'reason' => $decision === 'rejected' ? $data['reason'] : null,
                'occurred_at' => now(),
            ]);
            $locked->forceFill(['status' => $decision])->save();
            if ($decision === 'approved') {
                $locked->member()->forceCreate([
                    'society_id' => $locked->society_id,
                    'member_number' => 'KPS-'.$locked->getKey(),
                ]);
            }
        });

        return to_route('membership-applications.index');
    }

    private function current(MembershipApplication $application, bool $lock = false): MembershipApplication
    {
        return MembershipApplication::query()->whereKey($application->getKey())
            ->where('society_id', Society::query()->where('code', 'kalinagar')->firstOrFail()->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }
}
