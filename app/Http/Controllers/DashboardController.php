<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Settings\MembershipReviewController;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\Society;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('dashboard', [
            'membershipOverview' => fn (): ?array => $request->user()->can(MembershipReviewController::VIEW)
                ? $this->membershipOverview()
                : null,
        ]);
    }

    /** @return array{registered: int, awaitingVerification: int, awaitingDecision: int} */
    private function membershipOverview(): array
    {
        $society = Society::query()->where('code', 'kalinagar')->firstOrFail();
        $applicants = MembershipApplication::query()->where('society_id', $society->id);

        return [
            'registered' => Member::query()->where('society_id', $society->id)->count(),
            'awaitingVerification' => (clone $applicants)->where('status', 'pending')->count(),
            'awaitingDecision' => $applicants->where('status', 'verified')->count(),
        ];
    }
}
