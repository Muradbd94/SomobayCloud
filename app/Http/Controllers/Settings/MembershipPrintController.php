<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\Society;
use Illuminate\Http\Response;

class MembershipPrintController extends Controller
{
    public function application(MembershipApplication $application): Response
    {
        $society = $this->society();
        abort_unless($application->society_id === $society->id, 404);

        return $this->render($society, $application, route('membership-applications.index'));
    }

    public function member(Member $member): Response
    {
        $society = $this->society();
        abort_unless($member->society_id === $society->id, 404);
        $application = $member->application()->where('society_id', $society->id)->firstOrFail();

        return $this->render($society, $application, route('member-register.show', $member), $member->member_number);
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }

    private function render(Society $society, MembershipApplication $application, string $backUrl, ?string $memberNumber = null): Response
    {
        $applicationCopy = __('membership-applications');
        $status = $applicationCopy[$application->status] ?? $application->status;
        $fields = [
            __('membership-print.application_number') => $application->getKey(),
            __('membership-print.submitted_on') => $application->created_at?->toDateString(),
            __('membership-print.application_status') => $status,
            $applicationCopy['name_bn'] => $application->name_bn,
            $applicationCopy['name_en'] => $application->name_en,
            $applicationCopy['mobile'] => $application->mobile,
        ];
        if ($memberNumber !== null) {
            $fields = [__('membership-print.member_number') => $memberNumber, ...$fields];
        }

        return response()->view('membership.record-print', [
            'backUrl' => $backUrl,
            'societyName' => app()->isLocale('bn') ? $society->name_bn : $society->name_en,
            'title' => __($memberNumber === null ? 'membership-print.application_title' : 'membership-print.member_title'),
            'fields' => array_filter($fields, fn ($value): bool => $value !== null && $value !== ''),
        ], headers: ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
