<?php

namespace App\Http\Controllers\Settings;

use App\Auth\LoginIdentifier;
use App\Http\Controllers\Controller;
use App\Models\MembershipApplication;
use App\Models\Society;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MembershipApplicationController extends Controller
{
    public const PERMISSION = 'membership.intake';

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canIntake = $actor->hasPermission(self::PERMISSION);
        $canReview = $actor->hasPermission(MembershipReviewController::PERMISSION);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['pending', 'verified', 'approved', 'rejected', 'withdrawn'])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
        ]);
        $search = trim($data['q'] ?? '');
        $status = $data['status'] ?? '';
        $sort = $data['sort'] ?? 'newest';
        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        return Inertia::render('membership/applications', [
            'copy' => __('membership-applications'),
            'canIntake' => $canIntake,
            'search' => $search,
            'status' => $status,
            'sort' => $sort,
            'applications' => MembershipApplication::query()->where('society_id', $this->societyId())
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($search !== '', fn ($query) => $query->where(fn ($names) => $names
                    ->whereRaw("name_bn LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("name_en LIKE ? ESCAPE '!'", [$pattern])))
                ->with(['documents:id,membership_application_id,uploaded_by', 'events' => fn ($events) => $events
                    ->where('to_status', 'verified')->select('id', 'membership_application_id', 'actor_id')])
                ->orderBy('id', $sort === 'oldest' ? 'asc' : 'desc')
                ->cursorPaginate(20, ['id', 'name_bn', 'name_en', 'mobile', 'status', 'submitted_by'])
                ->appends(['q' => $search, 'status' => $status, 'sort' => $sort])
                ->through(fn (MembershipApplication $application) => [
                    ...$application->only(['id', 'name_bn', 'name_en', 'status']),
                    'documentIds' => $application->documents->modelKeys(),
                    'canEdit' => $canIntake && $application->status === 'pending'
                        && $application->submitted_by === $actor->id && $application->documents->isEmpty(),
                    'canWithdraw' => $canIntake && $application->status === 'pending' && $application->submitted_by === $actor->id,
                    'editMobile' => $canIntake && $application->status === 'pending' && $application->submitted_by === $actor->id
                        && $application->documents->isEmpty() ? $application->mobile : null,
                    'canUpload' => $canIntake && $application->status === 'pending',
                    'canVerify' => $canReview && $application->status === 'pending' && $application->documents->isNotEmpty(),
                    'canDecide' => $canReview && $application->status === 'verified'
                        && $application->submitted_by !== $actor->id
                        && ! $application->documents->contains('uploaded_by', $actor->id)
                        && ! $application->events->contains('actor_id', $actor->id),
                ]),
        ]);
    }

    public function update(Request $request, MembershipApplication $application): RedirectResponse
    {
        $mobile = $request->input('mobile');
        $identifier = is_string($mobile) ? LoginIdentifier::parse($mobile) : null;
        if ($identifier !== null && $identifier['column'] === 'mobile') {
            $request->merge(['mobile' => $identifier['value']]);
        }
        $data = $request->validate([
            'name_bn' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'regex:/^01[0-9]{9}$/D'],
        ]);
        DB::transaction(function () use ($request, $application, $data): void {
            $current = $this->editableApplication($request, $application);
            abort_if($current->documents()->exists(), 409);
            $current->forceFill($data)->save();
        });

        return back();
    }

    public function withdraw(Request $request, MembershipApplication $application): RedirectResponse
    {
        DB::transaction(function () use ($request, $application): void {
            $current = $this->editableApplication($request, $application);
            $current->events()->forceCreate([
                'actor_id' => $request->user()->id, 'from_status' => 'pending',
                'to_status' => 'withdrawn', 'occurred_at' => now(),
            ]);
            $current->forceFill(['status' => 'withdrawn'])->save();
        });

        return back();
    }

    public function destroy(Request $request, MembershipApplication $application): RedirectResponse
    {
        DB::transaction(function () use ($request, $application): void {
            $current = $this->editableApplication($request, $application);
            abort_if($current->documents()->exists() || $current->events()->exists() || $current->member()->exists(), 409);
            $current->delete();
        });

        return back();
    }

    private function editableApplication(Request $request, MembershipApplication $application): MembershipApplication
    {
        $current = MembershipApplication::query()->where('society_id', $this->societyId())
            ->lockForUpdate()->findOrFail($application->id);
        abort_unless($current->submitted_by === $request->user()->id, 403);
        abort_unless($current->status === 'pending', 409);

        return $current;
    }

    public function store(Request $request): RedirectResponse
    {
        foreach (['mobile', 'alternate_mobile'] as $field) {
            $mobile = $request->input($field);
            $identifier = is_string($mobile) ? LoginIdentifier::parse($mobile) : null;
            if ($identifier !== null && $identifier['column'] === 'mobile') {
                $request->merge([$field => $identifier['value']]);
            }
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
            'father_name' => ['nullable', 'string', 'max:255'],
            'mother_name' => ['nullable', 'string', 'max:255'],
            'spouse_name' => ['nullable', 'string', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'alternate_mobile' => ['nullable', 'string', 'regex:/^01[0-9]{9}$/D', 'different:mobile'],
            'present_address' => ['nullable', 'string', 'max:500'],
            'permanent_address' => ['nullable', 'string', 'max:500'],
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
