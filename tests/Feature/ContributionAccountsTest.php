<?php

namespace Tests\Feature;

use App\Actions\ContributionAccounts;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use Tests\TestCase;

class ContributionAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_contribution_accounts_need_valid_types_and_independent_approval(): void
    {
        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $society = Society::query()->sole();
        [$treasurer, $president] = [User::factory()->create(), User::factory()->create()];
        $grants = Permission::query()->whereIn('code', [ContributionAccounts::PROPOSE, ContributionAccounts::REVIEW])->pluck('id');
        foreach ([[$treasurer, 'treasurer'], [$president, 'president']] as [$user, $code]) {
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
        }
        $account = fn (string $code, string $type): int => DB::table('ledger_accounts')->insertGetId(['society_id' => $society->id, 'code' => $code, 'name' => $code, 'type' => $type]);
        [$shares, $savings, $advances, $income] = [$account('3100', 'equity'), $account('2100', 'liability'), $account('2200', 'liability'), $account('4100', 'income')];
        $settings = app(ContributionAccounts::class);

        $this->assertThrows(fn () => $settings->propose($society, $treasurer, CarbonImmutable::parse('2026-01-01'), $shares, $savings, $savings, 'Ref'), InvalidArgumentException::class);
        $this->assertThrows(fn () => $settings->propose($society, $treasurer, CarbonImmutable::parse('2026-01-01'), $income, $savings, $advances, 'Ref'), DomainException::class);
        $id = $settings->propose($society, $treasurer, CarbonImmutable::parse('2026-01-01'), $shares, $savings, $advances, 'Policy 2026');
        $this->assertNull($settings->effectiveAt($society, CarbonImmutable::parse('2026-12-20')));
        $this->assertThrows(fn () => $settings->decide($society, $treasurer, $id, true, 'Self'), AuthorizationException::class);
        $settings->decide($society, $president, $id, true, 'Approved');
        $this->assertSame($id, (int) $settings->effectiveAt($society, CarbonImmutable::parse('2026-12-20'))->id);

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('contribution-accounts.index'))->assertForbidden();
        $this->actingAs($treasurer)->get(route('contribution-accounts.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/contribution-accounts')->where('current', $id)->has('liabilities', 2)->has('equity', 1));
        $this->post(route('contribution-accounts.store'), ['date' => '2027-01-01', 'share' => $shares, 'savings' => $advances, 'advance' => $savings, 'resolution' => 'Swap'])
            ->assertRedirect(route('contribution-accounts.index'));
        $second = (int) DB::table('contribution_account_settings')->max('id');
        $this->post(route('contribution-accounts.review', $second), ['approved' => '1', 'decision' => 'Self'])->assertForbidden();
    }
}
