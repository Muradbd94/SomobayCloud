<?php

namespace App\Http\Controllers;

use App\Actions\ContributionAccounts;
use App\Models\Society;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use stdClass;

class ContributionAccountsController extends Controller
{
    public function index(Request $request, ContributionAccounts $settings): Response
    {
        $actor = $request->user();
        $canPropose = $actor->hasPermission(ContributionAccounts::PROPOSE);
        $canReview = $actor->hasPermission(ContributionAccounts::REVIEW);
        abort_unless($canPropose || $canReview, 403);
        $society = $this->society();
        $english = app()->isLocale('en');
        $label = fn (?string $code, ?string $bn, ?string $en): string => $code.' · '.($english ? ($en ?? $bn) : $bn);
        $accounts = fn (string $type) => DB::table('ledger_accounts')->where('society_id', $society->id)->where('type', $type)
            ->where('is_active', true)->orderBy('code')->get()
            ->map(fn (stdClass $account): array => ['id' => $account->id, 'name' => $label($account->code, $account->name, $account->name_en)]);
        $query = DB::table('contribution_account_settings as setting')
            ->join('users as submitter', 'submitter.id', '=', 'setting.submitted_by')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'setting.reviewed_by');
        $select = ['setting.*', 'submitter.name as submitter_name', 'reviewer.name as reviewer_name'];
        foreach (['share', 'savings', 'advance'] as $role) {
            $query->join("ledger_accounts as {$role}", "{$role}.id", '=', "setting.{$role}_account_id");
            array_push($select, "{$role}.code as {$role}_code", "{$role}.name as {$role}_name", "{$role}.name_en as {$role}_name_en");
        }

        return Inertia::render('settings/contribution-accounts', [
            'copy' => __('contribution-accounts'),
            'canPropose' => $canPropose,
            'equity' => $canPropose ? $accounts('equity') : [],
            'liabilities' => $canPropose ? $accounts('liability') : [],
            'current' => $settings->effectiveAt($society, now()->toImmutable())?->id,
            'settings' => $query->where('setting.society_id', $society->id)->orderByDesc('setting.effective_on')->orderByDesc('setting.id')
                ->paginate(10, $select)->through(fn (stdClass $row): array => [
                    'id' => $row->id,
                    'date' => $row->effective_on,
                    'share' => $label($row->share_code, $row->share_name, $row->share_name_en),
                    'savings' => $label($row->savings_code, $row->savings_name, $row->savings_name_en),
                    'advance' => $label($row->advance_code, $row->advance_name, $row->advance_name_en),
                    'resolution' => $row->resolution_reference,
                    'submitter' => $row->submitter_name,
                    'reviewer' => $row->reviewer_name,
                    'decision' => $row->decision_reference,
                    'approved' => $row->approved === null ? null : (bool) $row->approved,
                    'canReview' => $canReview && $row->reviewed_at === null && (int) $row->submitted_by !== $actor->id,
                ]),
        ]);
    }

    public function store(Request $request, ContributionAccounts $settings): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'share' => ['required', 'integer', 'min:1'],
            'savings' => ['required', 'integer', 'min:1'],
            'advance' => ['required', 'integer', 'min:1'],
            'resolution' => ['required', 'string', 'max:255'],
        ]);
        try {
            $settings->propose($this->society(), $request->user(), CarbonImmutable::parse($data['date']),
                (int) $data['share'], (int) $data['savings'], (int) $data['advance'], $data['resolution']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['share' => __('contribution-accounts.errors.distinct')]);
        } catch (DomainException) {
            throw ValidationException::withMessages(['share' => __('contribution-accounts.errors.accounts')]);
        }

        return to_route('contribution-accounts.index');
    }

    public function review(Request $request, int $setting, ContributionAccounts $settings): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        try {
            $settings->decide($this->society(), $request->user(), $setting, (bool) $data['approved'], $data['decision']);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['approved' => __('contribution-accounts.errors.'.match ($error->getMessage()) {
                'Approved contribution accounts already exist for this date.' => 'duplicate',
                'Choose an active equity account for shares and active liability accounts for savings and advances.' => 'accounts',
                default => 'stale',
            })]);
        }

        return to_route('contribution-accounts.index');
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
