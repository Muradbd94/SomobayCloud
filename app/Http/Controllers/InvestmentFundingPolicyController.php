<?php

namespace App\Http\Controllers;

use App\Actions\InvestmentFundingPolicy;
use App\Models\Society;
use App\Support\TakaInput;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InvestmentFundingPolicyController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canPropose = $actor->hasPermission(InvestmentFundingPolicy::PROPOSE);
        $canReview = $actor->hasPermission(InvestmentFundingPolicy::REVIEW);
        abort_unless($canPropose || $canReview, 403);

        return Inertia::render('projects/funding-policy', [
            'copy' => __('funding-policy'),
            'canPropose' => $canPropose,
            'policies' => DB::table('investment_funding_policies')->where('society_id', $this->society()->id)
                ->latest('id')->paginate(20)->through(fn (\stdClass $policy): array => [
                    'id' => $policy->id,
                    'date' => $policy->effective_on,
                    'reserve' => (string) $policy->liquidity_reserve_paisa,
                    'cap' => $policy->concentration_basis_points,
                    'approved' => $policy->approved === null ? null : (bool) $policy->approved,
                    'reference' => $policy->decision_reference,
                    'canReview' => $canReview && $policy->reviewed_at === null && (int) $policy->submitted_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, InvestmentFundingPolicy $policies): RedirectResponse
    {
        TakaInput::normalize($request, ['reserve_paisa']);

        $data = $request->validate([
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reserve_paisa' => ['required', 'integer', 'min:0'],
            'cap_basis_points' => ['required', 'integer', 'between:0,10000'],
        ]);
        $policies->propose($this->society(), $request->user(), CarbonImmutable::parse($data['effective_on']),
            (int) $data['reserve_paisa'], (int) $data['cap_basis_points']);

        return to_route('investment-funding-policy.index');
    }

    public function decide(Request $request, int $policy, InvestmentFundingPolicy $policies): RedirectResponse
    {
        $data = $request->validate([
            'approved' => ['required', 'boolean'],
            'reference' => ['required', 'string', 'max:255'],
        ]);

        try {
            $policies->decide($this->society(), $request->user(), $policy, (bool) $data['approved'], $data['reference']);
        } catch (DomainException) {
            abort(409);
        }

        return to_route('investment-funding-policy.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
