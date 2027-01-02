<?php

namespace App\Http\Controllers\Settings;

use App\Actions\CollectAdmission;
use App\Actions\CollectContribution;
use App\Actions\MemberPassbook;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MembershipApplicationEvent;
use App\Models\MemberUndertaking;
use App\Models\NomineeProposal;
use App\Models\Society;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MemberProfileController extends Controller
{
    public function show(Request $request, Member $member, CollectContribution $collector): Response
    {
        $current = $this->current($member)->load([
            'application.events' => fn ($query) => $query->orderBy('id'),
            'application.events.actor:id,name',
            'application.documents:id,membership_application_id',
        ]);
        $application = $current->application;
        $canManage = $request->user()->hasPermission(MembershipReviewController::PERMISSION);
        $canViewPassbook = $request->user()->hasPermission(MemberPassbook::PERMISSION);
        $canCollect = $request->user()->hasPermission(CollectContribution::PERMISSION);

        $undertakingRevision = $current->undertakingRevision();

        return Inertia::render('membership/profile', [
            'undertakingCopy' => __('member-undertaking'),
            'undertakingRevision' => $undertakingRevision,
            'currentUndertakingId' => $undertakingRevision === 0 ? null : $current->undertakings()
                ->where('approved_revision', $undertakingRevision)->value('id'),
            'undertakings' => $current->undertakings()->latest('id')->paginate(10, pageName: 'undertakings_page')
                ->withQueryString()->through(fn (MemberUndertaking $record) => [
                    'id' => $record->getKey(),
                    'templateReference' => $record->template_reference,
                    'acceptedOn' => $record->accepted_on,
                    'revision' => $record->approved_revision,
                    'pending' => $record->reviewed_by === null,
                    'rejectionReason' => $record->rejection_reason,
                    'canReview' => $canManage && $record->reviewed_by === null && $record->submitted_by !== $request->user()->id,
                    'canApprove' => $record->base_revision === $undertakingRevision,
                ]),
            'copy' => __('member-profile'),
            'collectionSummary' => $canViewPassbook || $canCollect ? $this->collectionSummary($current, $collector) : null,
            'admission' => [
                'submittedAt' => $application?->created_at?->toIso8601String(),
                'statusLabel' => __('member-profile.status_'.$current->status),
                'documents' => $application?->documents->map(
                    fn ($document): string => route('membership-applications.download', [$application, $document]),
                )->all() ?? [],
                'events' => $application?->events->map(fn (MembershipApplicationEvent $event): array => [
                    'id' => $event->getKey(),
                    'label' => __('membership-applications.'.$event->to_status),
                    'date' => Date::parse($event->occurred_at)->toIso8601String(),
                    'actor' => $event->actor?->name,
                ])->all() ?? [],
            ],
            'details' => collect($current->application?->only([
                'father_name', 'mother_name', 'spouse_name', 'occupation',
                'alternate_mobile', 'present_address', 'permanent_address',
            ]) ?? [])->filter(fn ($value): bool => filled($value))
                ->map(fn (string $value, string $field): array => [
                    'label' => __('membership-applications.'.$field),
                    'value' => $value,
                ])->values()->all(),
            'member' => [
                'id' => $current->getKey(),
                'number' => $current->member_number,
                'status' => $current->status,
                'nameBn' => $current->application?->name_bn,
                'nameEn' => $current->application?->name_en,
                'mobile' => $current->application?->mobile,
            ],
            'revision' => $current->nominee_revision,
            'canManage' => $canManage,
            'passbookLabel' => $canViewPassbook ? __('member-passbook.title') : null,
            'contributionsLabel' => $canCollect && $current->status === 'active'
                ? __('member-contributions.title') : null,
            'admissionLabel' => $request->user()->hasPermission(CollectAdmission::PERMISSION)
                && ($current->status === 'approved' || $current->admission_receipt_id !== null) ? __('member-admission.title') : null,
            'nominees' => $current->nominee_revision === 0 ? [] : $current->nomineeProposals()
                ->where('approved_revision', $current->nominee_revision)->firstOrFail()->nominees,
            'proposals' => $current->nomineeProposals()->latest('id')->paginate(10)->withQueryString()->through(
                fn (NomineeProposal $proposal) => [
                    'id' => $proposal->getKey(),
                    'nominees' => $proposal->nominees,
                    'approved' => $proposal->approved,
                    'current' => $proposal->base_revision === $current->nominee_revision,
                    'canReview' => $canManage && $proposal->reviewed_by === null && $proposal->submitted_by !== $request->user()->id,
                ],
            ),
        ]);
    }

    /** @return array{received: string, outstanding: string, advance: string, paidInstallments: int, latest: ?array{date: string, amount: string}} */
    private function collectionSummary(Member $member, CollectContribution $collector): array
    {
        $receipts = DB::table('receipts')->where('member_id', $member->getKey())
            ->where('category', 'contribution')->whereNull('reversal_journal_entry_id');
        $latest = (clone $receipts)->orderByDesc('effective_on')->orderByDesc('id')->first(['effective_on', 'amount_paisa']);
        $outstanding = 0;
        $paidInstallments = 0;
        foreach (CollectContribution::obligations((int) $member->getKey()) as $due) {
            $outstanding += max(0, $due['amount'] - $due['paid']);
            $paidInstallments += (int) ($due['paid'] >= $due['amount']);
        }

        return [
            'received' => (string) $receipts->sum('amount_paisa'),
            'outstanding' => (string) $outstanding,
            'advance' => (string) $collector->advanceBalance($member),
            'paidInstallments' => $paidInstallments,
            'latest' => $latest === null ? null : ['date' => (string) $latest->effective_on, 'amount' => (string) $latest->amount_paisa],
        ];
    }

    public function store(Request $request, Member $member): RedirectResponse
    {
        $input = $request->input('nominees');
        if (is_array($input)) {
            foreach ($input as &$row) {
                if (is_array($row) && is_string($row['share'] ?? null)) {
                    $row['share'] = strtr($row['share'], [
                        '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                        '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
                    ]);
                }
            }
            unset($row);
            $request->merge(['nominees' => $input]);
        }

        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'nominees' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'nominees.*' => ['required', 'array:name,relationship,share'],
            'nominees.*.name' => ['required', 'string', 'max:255'],
            'nominees.*.relationship' => ['required', 'string', 'max:100'],
            'nominees.*.share' => ['required', 'integer', 'between:1,10000'],
        ]);
        $nominees = array_map(fn (array $nominee): array => [...$nominee, 'share' => (int) $nominee['share']], $data['nominees']);
        if (array_sum(array_column($nominees, 'share')) !== 10000) {
            throw ValidationException::withMessages(['nominees' => __('member-profile.invalid_total')]);
        }

        DB::transaction(function () use ($member, $data, $nominees, $request): void {
            $current = $this->current($member, lock: true);
            abort_if($current->nominee_revision !== (int) $data['revision'], 409);
            $current->nomineeProposals()->forceCreate([
                'base_revision' => $current->nominee_revision,
                'nominees' => $nominees,
                'submitted_by' => $request->user()->id,
            ]);
        });

        return to_route('member-register.show', $member);
    }

    public function decide(Request $request, Member $member, NomineeProposal $proposal): RedirectResponse
    {
        $request->validate(['approved' => ['required', 'boolean']]);
        DB::transaction(function () use ($member, $proposal, $request): void {
            $current = $this->current($member, lock: true);
            $review = $current->nomineeProposals()->whereKey($proposal->getKey())->lockForUpdate()->firstOrFail();
            abort_if($review->submitted_by === $request->user()->id, 403);
            abort_if($review->reviewed_by !== null, 409);
            $approved = $request->boolean('approved');
            if ($approved) {
                abort_if($review->base_revision !== $current->nominee_revision, 409);
                $current->increment('nominee_revision');
            }

            $review->forceFill([
                'approved_revision' => $approved ? $current->nominee_revision : null,
                'approved' => $approved,
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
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
