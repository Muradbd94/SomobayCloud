<?php

namespace App\Actions;

use App\Models\Society;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * Reviewed changes to the chart of accounts. Account types never change after creation.
 *
 * @phpstan-type ChartItem array{action: 'create'|'rename'|'deactivate'|'reactivate', ledger_account_id: ?int, code: ?string, name: ?string, name_en: ?string, type: ?string, enforce_nonnegative_balance: bool}
 */
class ManageLedgerChart
{
    public const PROPOSE = 'accounting.chart.propose';

    public const REVIEW = 'accounting.chart.review';

    /**
     * Recommended starter chart: code => [type, nonnegative cash]. Names come from translations.
     * The society's reviewers decide whether to adopt it.
     */
    public const STARTER = [
        '1100' => ['asset', true], '1110' => ['asset', true], '1200' => ['asset', true], '1300' => ['asset', true],
        '1400' => ['asset', false], '1500' => ['asset', false], '1600' => ['asset', false], '1700' => ['asset', false], '1710' => ['asset', false],
        '2100' => ['liability', false], '2200' => ['liability', false], '2300' => ['liability', false], '2400' => ['liability', false],
        '2500' => ['liability', false], '2600' => ['liability', false], '2700' => ['liability', false], '2900' => ['liability', false],
        '3100' => ['equity', false], '3200' => ['equity', false], '3300' => ['equity', false], '3400' => ['equity', false], '3500' => ['equity', false],
        '4100' => ['income', false], '4200' => ['income', false], '4300' => ['income', false], '4400' => ['income', false], '4900' => ['income', false],
        '5100' => ['expense', false], '5200' => ['expense', false], '5300' => ['expense', false], '5400' => ['expense', false],
        '5500' => ['expense', false], '5600' => ['expense', false], '5700' => ['expense', false], '5800' => ['expense', false],
        '5810' => ['expense', false], '5820' => ['expense', false], '5830' => ['expense', false], '5900' => ['expense', false],
    ];

    private const TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function propose(Society $society, User $actor, array $items, string $evidence): int
    {
        $this->authorize($actor, self::PROPOSE);
        $evidence = $this->text($evidence, true);
        if ($items === [] || count($items) > 200) {
            throw new InvalidArgumentException('A proposal must contain between 1 and 200 changes.');
        }
        $items = array_map($this->normalize(...), $items);
        $codes = array_filter(array_column($items, 'code'));
        $accounts = array_filter(array_column($items, 'ledger_account_id'));
        if (count($codes) !== count(array_unique(array_map('strtolower', $codes))) || count($accounts) !== count(array_unique($accounts))) {
            throw new InvalidArgumentException('Each account can appear only once in a proposal.');
        }

        return DB::transaction(function () use ($society, $actor, $items, $evidence): int {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            foreach ($items as $item) {
                $this->check($society, $item);
            }
            $id = DB::table('ledger_chart_proposals')->insertGetId([
                'society_id' => $society->id,
                'evidence_reference' => $evidence,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
            DB::table('ledger_chart_proposal_items')->insert(array_map(
                fn (array $item): array => [...$item, 'ledger_chart_proposal_id' => $id], $items,
            ));

            return $id;
        }, attempts: 3);
    }

    /** @return list<array<string, mixed>> */
    public function starterItems(Society $society): array
    {
        $existing = DB::table('ledger_accounts')->where('society_id', $society->id)->pluck('code')->map(fn ($code): string => strtolower((string) $code))->all();
        $items = [];
        foreach (self::STARTER as $code => [$type, $nonnegative]) {
            if (in_array((string) $code, $existing, true)) {
                continue;
            }
            $items[] = [
                'action' => 'create', 'code' => (string) $code, 'type' => $type, 'enforce_nonnegative_balance' => $nonnegative,
                'name' => trans('ledger-chart.starter.'.$code, [], 'bn'), 'name_en' => trans('ledger-chart.starter.'.$code, [], 'en'),
            ];
        }

        return $items;
    }

    public function review(Society $society, User $actor, int $proposalId, bool $approved, string $decision): void
    {
        $this->authorize($actor, self::REVIEW);
        $decision = $this->text($decision, true);

        DB::transaction(function () use ($society, $actor, $proposalId, $approved, $decision): void {
            Society::query()->whereKey($society->id)->lockForUpdate()->firstOrFail();
            $proposal = DB::table('ledger_chart_proposals')->where('society_id', $society->id)
                ->where('id', $proposalId)->lockForUpdate()->first();
            if ($proposal === null || $proposal->reviewed_at !== null) {
                throw new DomainException('This chart proposal has already been decided.');
            }
            if ((int) $proposal->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }

            if ($approved) {
                $items = DB::table('ledger_chart_proposal_items')->where('ledger_chart_proposal_id', $proposalId)->orderBy('id')->get();
                foreach ($items as $row) {
                    $this->apply($society, $this->rowToItem($row));
                }
            }

            DB::table('ledger_chart_proposals')->where('id', $proposalId)->update([
                'approved' => $approved,
                'reviewed_by' => $actor->id,
                'decision_reference' => $decision,
                'reviewed_at' => now(),
            ]);
        }, attempts: 3);
    }

    /** @param ChartItem $item */
    private function apply(Society $society, array $item): void
    {
        $account = $this->check($society, $item);
        match ($item['action']) {
            'create' => DB::table('ledger_accounts')->insert([
                'society_id' => $society->id, 'code' => $item['code'], 'name' => $item['name'], 'name_en' => $item['name_en'],
                'type' => $item['type'], 'enforce_nonnegative_balance' => $item['enforce_nonnegative_balance'], 'is_active' => true,
            ]),
            'rename' => DB::table('ledger_accounts')->where('id', $account?->id)->update(['name' => $item['name'], 'name_en' => $item['name_en']]),
            'deactivate' => DB::table('ledger_accounts')->where('id', $account?->id)->update(['is_active' => false]),
            'reactivate' => DB::table('ledger_accounts')->where('id', $account?->id)->update(['is_active' => true]),
        };
    }

    /**
     * Validates an item against the current chart, at submission and again at approval.
     *
     * @param  ChartItem  $item
     */
    private function check(Society $society, array $item): ?stdClass
    {
        if ($item['action'] === 'create') {
            if (DB::table('ledger_accounts')->where('society_id', $society->id)->where('code', $item['code'])->lockForUpdate()->exists()) {
                throw new DomainException('An account with this code already exists.');
            }

            return null;
        }

        $account = DB::table('ledger_accounts')->where('society_id', $society->id)
            ->where('id', $item['ledger_account_id'])->lockForUpdate()->first();
        if ($account === null) {
            throw new DomainException('The account was not found.');
        }
        if ($item['action'] === 'deactivate') {
            if (! $account->is_active) {
                throw new DomainException('The account is already inactive.');
            }
            $balance = (int) DB::table('journal_lines')->where('ledger_account_id', $account->id)
                ->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net');
            if ($balance !== 0) {
                throw new DomainException('Only an account with a zero balance can be deactivated.');
            }
        }
        if ($item['action'] === 'reactivate' && $account->is_active) {
            throw new DomainException('The account is already active.');
        }

        return $account;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return ChartItem
     */
    private function normalize(array $item): array
    {
        $action = $item['action'] ?? null;
        if (! in_array($action, ['create', 'rename', 'deactivate', 'reactivate'], true)) {
            throw new InvalidArgumentException('Unknown chart change.');
        }
        $normalized = [
            'action' => $action, 'ledger_account_id' => null, 'code' => null, 'name' => null, 'name_en' => null,
            'type' => null, 'enforce_nonnegative_balance' => false,
        ];

        if ($action === 'create') {
            $code = trim((string) ($item['code'] ?? ''));
            $type = $item['type'] ?? null;
            if (! preg_match('/\A[0-9A-Za-z][0-9A-Za-z._-]{0,31}\z/', $code) || ! in_array($type, self::TYPES, true)) {
                throw new InvalidArgumentException('A valid account code and type are required.');
            }
            $nonnegative = (bool) ($item['enforce_nonnegative_balance'] ?? false);
            if ($nonnegative && $type !== 'asset') {
                throw new InvalidArgumentException('Only asset accounts can require a nonnegative balance.');
            }
            $normalized = [...$normalized, 'code' => $code, 'type' => $type, 'enforce_nonnegative_balance' => $nonnegative];
        } else {
            $account = $item['ledger_account_id'] ?? null;
            if (! is_int($account) || $account < 1) {
                throw new InvalidArgumentException('An account is required.');
            }
            $normalized['ledger_account_id'] = $account;
        }
        if ($action === 'create' || $action === 'rename') {
            $normalized['name'] = $this->text((string) ($item['name'] ?? ''), true);
            $normalized['name_en'] = $this->text((string) ($item['name_en'] ?? ''), false);
        }

        return $normalized;
    }

    /** @return ChartItem */
    private function rowToItem(stdClass $row): array
    {
        return [
            'action' => match ($row->action) {
                'create' => 'create', 'rename' => 'rename', 'deactivate' => 'deactivate', 'reactivate' => 'reactivate',
                default => throw new DomainException('Unknown chart change.'),
            }, 'ledger_account_id' => $row->ledger_account_id === null ? null : (int) $row->ledger_account_id,
            'code' => $row->code, 'name' => $row->name, 'name_en' => $row->name_en, 'type' => $row->type,
            'enforce_nonnegative_balance' => (bool) $row->enforce_nonnegative_balance,
        ];
    }

    private function text(string $value, bool $required): ?string
    {
        $value = trim($value);
        if (mb_strlen($value) > 255 || ($required && $value === '')) {
            throw new InvalidArgumentException('A valid name or reference is required.');
        }

        return $value === '' ? null : $value;
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
