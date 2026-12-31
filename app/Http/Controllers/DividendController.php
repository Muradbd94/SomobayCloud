<?php

namespace App\Http\Controllers;

use App\Actions\Dividends;
use App\Actions\PostJournal;
use App\Actions\ProfitAppropriation;
use App\Models\Society;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use stdClass;

class DividendController extends Controller
{
    private const ERRORS = [
        'The dividend exceeds the retained earnings available.' => 'exceeds',
        'No member held shares on the record date.' => 'no_shares',
        'Only an approved declaration can be settled.' => 'not_approved',
        'A settlement for this dividend is already pending.' => 'pending',
        'Every member allocation has already been settled.' => 'settled',
        'Choose a cash account for payment or the share capital account for conversion.' => 'target',
        'Choose an equity account for retained earnings and a liability account for dividends payable.' => 'accounts',
        'The appropriation exceeds the retained earnings available.' => 'exceeds',
        'Choose the retained earnings account and a reserve or fund account.' => 'accounts',
        'An open accounting period is required.' => 'period',
        'The posting would create a negative cash balance.' => 'negative_cash',
    ];

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $canRequest = $actor->hasPermission(Dividends::REQUEST);
        $canReview = $actor->hasPermission(Dividends::REVIEW);
        $canAppropriate = $actor->hasPermission(ProfitAppropriation::REQUEST);
        $canReviewAppropriation = $actor->hasPermission(ProfitAppropriation::REVIEW);
        abort_unless($canRequest || $canReview || $canAppropriate || $canReviewAppropriation, 403);
        $society = $this->society();
        $english = app()->isLocale('en');
        $accounts = DB::table('ledger_accounts')->where('society_id', $society->id)->where('is_active', true)->orderBy('code')->get()
            ->map(fn (stdClass $a): array => ['id' => (int) $a->id, 'type' => $a->type, 'cash' => (bool) $a->enforce_nonnegative_balance,
                'name' => $a->code.' · '.($english ? ($a->name_en ?? $a->name) : $a->name)]);
        $settlements = DB::table('dividend_settlements')->orderBy('id')->get()->groupBy('dividend_declaration_id');

        return Inertia::render('finance/dividends', [
            'copy' => __('dividends'),
            'canRequest' => $canRequest,
            'canApprove' => $actor->hasPermission(PostJournal::PERMISSION),
            'today' => now()->toDateString(),
            'accounts' => ($canRequest || $canAppropriate) ? $accounts : [],
            'canAppropriate' => $canAppropriate,
            'appropriations' => DB::table('profit_appropriations')->where('society_id', $society->id)->latest('id')->limit(20)->get()
                ->map(fn (stdClass $row): array => [
                    'id' => (int) $row->id, 'date' => $row->effective_on, 'amount' => (string) $row->amount_paisa, 'basis' => $row->basis,
                    'resolution' => $row->resolution_reference, 'target' => (string) $accounts->firstWhere('id', (int) $row->target_account_id)['name'],
                    'approved' => $row->approved === null ? null : (bool) $row->approved,
                    'canReview' => $canReviewAppropriation && $row->reviewed_at === null && (int) $row->requested_by !== $actor->id,
                ]),
            'declarations' => DB::table('dividend_declarations as declaration')->where('declaration.society_id', $society->id)->latest('declaration.id')->limit(20)
                ->get()->map(function (stdClass $row) use ($settlements, $canReview, $actor): array {
                    $allocations = DB::table('dividend_allocations')->where('dividend_declaration_id', $row->id);

                    return [
                        'id' => (int) $row->id, 'recordDate' => $row->record_date, 'total' => (string) $row->total_paisa,
                        'resolution' => $row->resolution_reference, 'decision' => $row->decision_reference,
                        'approved' => $row->approved === null ? null : (bool) $row->approved,
                        'members' => (clone $allocations)->count(),
                        'unsettled' => (string) (clone $allocations)->whereNull('dividend_settlement_id')->sum('amount_paisa'),
                        'canReview' => $canReview && $row->reviewed_at === null && (int) $row->requested_by !== $actor->id,
                        'settlements' => $settlements->get($row->id, collect())->map(fn (stdClass $s): array => [
                            'id' => (int) $s->id, 'kind' => $s->kind, 'total' => (string) $s->total_paisa, 'reason' => $s->reason,
                            'approved' => $s->approved === null ? null : (bool) $s->approved,
                            'canReview' => $canReview && $s->reviewed_at === null && (int) $s->requested_by !== $actor->id,
                        ])->values(),
                    ];
                }),
        ]);
    }

    public function store(Request $request, Dividends $dividends): RedirectResponse
    {
        $data = $request->validate([
            'record_date' => ['required', 'date_format:Y-m-d'],
            'total' => ['required', 'string', 'max:20'],
            'retained' => ['required', 'integer', 'min:1'],
            'payable' => ['required', 'integer', 'min:1', 'different:retained'],
            'resolution' => ['required', 'string', 'max:255'],
        ]);
        $total = Money::parseTaka($data['total']);
        if ($total === null || $total === 0) {
            throw ValidationException::withMessages(['total' => __('dividends.errors.amount')]);
        }
        $this->attempt(fn () => $dividends->declare($this->society(), $request->user(), CarbonImmutable::parse($data['record_date']), $total,
            (int) $data['retained'], (int) $data['payable'], $data['resolution']), 'total');

        return to_route('dividends.index');
    }

    public function review(Request $request, int $declaration, Dividends $dividends): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $dividends->reviewDeclaration($this->society(), $request->user(), $declaration, (bool) $data['approved'], $data['decision']), 'approved');

        return to_route('dividends.index');
    }

    public function settle(Request $request, int $declaration, Dividends $dividends): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['pay', 'convert'])],
            'account' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->attempt(fn () => $dividends->requestSettlement($this->society(), $request->user(), $declaration, $data['kind'], (int) $data['account'], $data['reason']), 'kind');

        return to_route('dividends.index');
    }

    public function reviewSettlement(Request $request, int $settlement, Dividends $dividends): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $dividends->reviewSettlement($this->society(), $request->user(), $settlement, (bool) $data['approved'], $data['decision']), 'approved');

        return to_route('dividends.index');
    }

    public function appropriate(Request $request, ProfitAppropriation $appropriations): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'retained' => ['required', 'integer', 'min:1'],
            'target' => ['required', 'integer', 'min:1', 'different:retained'],
            'amount' => ['required', 'string', 'max:20'],
            'basis' => ['required', 'string', 'max:255'],
            'resolution' => ['required', 'string', 'max:255'],
        ]);
        $amount = Money::parseTaka($data['amount']);
        if ($amount === null || $amount === 0) {
            throw ValidationException::withMessages(['amount' => __('dividends.errors.amount')]);
        }
        $this->attempt(fn () => $appropriations->request($this->society(), $request->user(), CarbonImmutable::parse($data['date']),
            (int) $data['retained'], (int) $data['target'], $amount, $data['basis'], $data['resolution']), 'amount');

        return to_route('dividends.index');
    }

    public function reviewAppropriation(Request $request, int $appropriation, ProfitAppropriation $appropriations): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        $this->attempt(fn () => $appropriations->review($this->society(), $request->user(), $appropriation, (bool) $data['approved'], $data['decision']), 'approved');

        return to_route('dividends.index');
    }

    private function attempt(callable $callback, string $field): void
    {
        try {
            $callback();
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => __('dividends.errors.amount')]);
        } catch (DomainException $error) {
            throw ValidationException::withMessages([$field => __('dividends.errors.'.(self::ERRORS[$error->getMessage()] ?? 'stale'))]);
        }
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
