<?php

namespace Tests\Feature;

use App\Actions\AdmissionPolicy;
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

class AdmissionPolicyTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $secretary;

    private User $president;

    private AdmissionPolicy $policies;

    private int $fees;

    private int $shares;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $this->society = Society::query()->sole();
        $this->policies = app(AdmissionPolicy::class);
        $grants = Permission::query()->whereIn('code', [AdmissionPolicy::PROPOSE, AdmissionPolicy::REVIEW])->pluck('id');
        foreach (['secretary' => 'general-secretary', 'president' => 'president'] as $property => $code) {
            $user = User::factory()->create();
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
            $this->{$property} = $user;
        }
        $this->fees = DB::table('ledger_accounts')->insertGetId(['society_id' => $this->society->id, 'code' => '4100', 'name' => 'ভর্তি ফি', 'type' => 'income']);
        $this->shares = DB::table('ledger_accounts')->insertGetId(['society_id' => $this->society->id, 'code' => '3100', 'name' => 'শেয়ার', 'type' => 'equity']);
    }

    public function test_effective_versions_require_independent_approval_and_consistent_accounts(): void
    {
        $this->assertThrows(fn () => $this->propose('2026-01-01', 10_000, null, 0), InvalidArgumentException::class);
        $this->assertThrows(fn () => $this->propose('2026-01-01', 0, null, 2, null, $this->shares), InvalidArgumentException::class);
        $this->assertThrows(fn () => $this->propose('2026-01-01', 10_000, $this->shares, 0), DomainException::class);

        $january = $this->propose('2026-01-01', 10_000, $this->fees, 1, 100_000, $this->shares);
        $july = $this->propose('2026-07-01', 20_000, $this->fees, 2, 100_000, $this->shares);
        $this->assertNull($this->policies->effectiveAt($this->society, CarbonImmutable::parse('2026-08-01')));
        $this->assertThrows(fn () => $this->policies->decide($this->society, $this->secretary, $january, true, 'Self'), AuthorizationException::class);

        $this->policies->decide($this->society, $this->president, $january, true, 'AGM resolution 3');
        $this->policies->decide($this->society, $this->president, $july, true, 'AGM resolution 9');
        $this->assertSame($january, (int) $this->policies->effectiveAt($this->society, CarbonImmutable::parse('2026-06-30'))->id);
        $this->assertSame($july, (int) $this->policies->effectiveAt($this->society, CarbonImmutable::parse('2026-08-01'))->id);
        $this->assertNull($this->policies->effectiveAt($this->society, CarbonImmutable::parse('2025-12-31')));
        $this->assertNull($this->policies->effectiveAt($this->society, CarbonImmutable::parse('2026-08-01'), CarbonImmutable::parse('2026-12-19')));

        $duplicate = $this->propose('2026-07-01', 0, null, 0);
        $this->assertThrows(fn () => $this->policies->decide($this->society, $this->president, $duplicate, true, 'Again'), DomainException::class);
        $this->policies->decide($this->society, $this->president, $duplicate, false, 'Duplicate date');
        $this->assertDatabaseHas('admission_policies', ['id' => $duplicate, 'approved' => false]);
    }

    public function test_staff_form_accepts_bengali_amounts_and_enforces_permissions(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('admission-policy.index'))->assertForbidden();

        $this->actingAs($this->secretary)->post(route('admission-policy.store'), [
            'date' => '2026-12-01', 'fee' => '১০০', 'units' => '২', 'unit' => '', 'share_account' => $this->shares, 'resolution' => 'Ref',
        ])->assertSessionHasErrors(['fee' => __('admission-policy.errors.inconsistent')]);
        $this->post(route('admission-policy.store'), [
            'date' => '2026-12-01', 'fee' => '১০০.৫০', 'fee_account' => $this->fees, 'units' => '২', 'unit' => '১,০০০',
            'share_account' => $this->shares, 'resolution' => 'AGM 2026',
        ])->assertRedirect(route('admission-policy.index'));
        $this->assertDatabaseHas('admission_policies', ['admission_fee_paisa' => 10_050, 'initial_share_units' => 2, 'share_unit_paisa' => 100_000]);
        $id = (int) DB::table('admission_policies')->value('id');

        $this->get(route('admission-policy.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/admission-policy')->where('policies.data.0.canReview', false)->where('current', null));
        $this->post(route('admission-policy.review', $id), ['approved' => '1', 'decision' => 'Self'])->assertForbidden();
        $this->actingAs($this->president)->post(route('admission-policy.review', $id), ['approved' => '1', 'decision' => 'Approved'])
            ->assertRedirect(route('admission-policy.index'));
        $this->get(route('admission-policy.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('current', $id));
    }

    private function propose(string $date, int $fee, ?int $feeAccount, int $units, ?int $unit = null, ?int $shareAccount = null): int
    {
        return $this->policies->propose($this->society, $this->secretary, CarbonImmutable::parse($date), $fee, $feeAccount, $units, $unit, $shareAccount, 'Resolution');
    }
}
