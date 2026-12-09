<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MemberUndertaking;
use App\Models\Society;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MemberUndertakingController extends Controller
{
    public function store(Request $request, Member $member): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'template_reference' => ['required', 'string', 'max:100'],
            'accepted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'signed_evidence' => ['required', File::types(['pdf'])->max(10 * 1024)],
        ]);
        $file = $data['signed_evidence'];
        abort_unless($file instanceof UploadedFile, 422);
        $this->current($member);
        $path = $file->storeAs('member-undertakings', Str::uuid().'.pdf', 'local');
        abort_if($path === false, 500);

        try {
            DB::transaction(function () use ($member, $data, $request, $path): void {
                $current = $this->current($member, lock: true);
                $revision = $current->undertakingRevision();
                abort_if($revision !== (int) $data['revision'], 409);
                $current->undertakings()->forceCreate([
                    'template_reference' => $data['template_reference'],
                    'accepted_on' => $data['accepted_on'],
                    'base_revision' => $revision,
                    'path' => $path,
                    'submitted_by' => $request->user()->id,
                ]);
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return to_route('member-register.show', $member);
    }

    public function download(Member $member, MemberUndertaking $undertaking): StreamedResponse
    {
        $record = $this->current($member)->undertakings()->whereKey($undertaking->getKey())->firstOrFail();
        abort_unless(Storage::disk('local')->exists($record->path), 404);

        return Storage::disk('local')->download($record->path, 'signed-undertaking.pdf', [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function decide(Request $request, Member $member, MemberUndertaking $undertaking): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
        ]);
        DB::transaction(function () use ($member, $undertaking, $request, $data): void {
            $current = $this->current($member, lock: true);
            $record = $current->undertakings()->whereKey($undertaking->getKey())->lockForUpdate()->firstOrFail();
            abort_if($record->submitted_by === $request->user()->id, 403);
            abort_if($record->reviewed_by !== null, 409);

            $approved = $data['decision'] === 'approve';
            $revision = $current->undertakingRevision();
            if ($approved) {
                abort_if($record->base_revision !== $revision || ! Storage::disk('local')->exists($record->path), 409);
            }

            $record->forceFill([
                'approved_revision' => $approved ? $revision + 1 : null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $approved ? null : $data['reason'],
            ])->save();
        });

        return to_route('member-register.show', $member);
    }

    private function current(Member $member, bool $lock = false): Member
    {
        return Member::query()->whereKey($member->getKey())
            ->where('society_id', Society::query()->where('code', 'kalinagar')->firstOrFail()->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }
}
