<?php

namespace Tests\Feature;

use App\Actions\AdmissionPolicy;
use App\Actions\CollectAdmission;
use App\Actions\PostJournal;
use App\Actions\ReverseJournal;
use App\Actions\ReverseReceipt;
use App\Enums\LiveActivity;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use Tests\TestCase;

class MemberAdmissionTest extends TestCase
{
    use RefreshDatabase;

    private Society $society;

    private User $treasurer;

    private User $president;

    private CollectAdmission $admissions;

    /** @var array<string, int> */
    private array $accounts = [];

    private CarbonImmutable $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $this->date = CarbonImmutable::parse('2026-12-20');
        $this->society = Society::query()->sole();
        $this->admissions = app(CollectAdmission::class);
        $grants = Permission::query()->whereIn('code', [
            CollectAdmission::PERMISSION, PostJournal::PERMISSION, AdmissionPolicy::PROPOSE, AdmissionPolicy::REVIEW,
            ReverseJournal::REQUEST, MembershipReviewController::PERMISSION,
        ])->pluck('id');
        foreach (['treasurer', 'president'] as $code) {
            $user = User::factory()->create();
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach($grants);
            $user->roles()->attach($role);
            $this->{$code} = $user;
        }
        DB::table('accounting_periods')->insert(['society_id' => $this->society->id, 'month_start' => '2026-12-01']);
        foreach ([['1100', 'asset', true], ['1200', 'asset', true], ['3100', 'equity', false], ['4100', 'income', false]] as [$code, $type, $cash]) {
            $this->accounts[(string) $code] = DB::table('ledger_accounts')->insertGetId([
                'society_id' => $this->society->id, 'code' => $code, 'name' => (string) $code, 'type' => $type, 'enforce_nonnegative_balance' => $cash,
            ]);
        }
    }

    public function test_admission_posts_receipt_shares_and_activation_once(): void
    {
        $this->authorizeCollections();
        $this->approvePolicy(10_000, 2, 50_000);
        $member = $this->member('০১৭১১০০০০০১', true);

        $key = (string) Str::uuid();
        $result = $this->admissions->handle($this->society, $this->treasurer, $member, $this->date, $this->accounts['1100'], 'cash', null, $key);
        $this->assertSame(['receipt_id' => $result['receipt_id'], 'receipt_number' => 'RC-2026-000001', 'amount_paisa' => 110_000], $result);
        $this->assertSame($result, $this->admissions->handle($this->society, $this->treasurer, $member, $this->date, $this->accounts['1100'], 'cash', null, $key));
        $this->assertDatabaseCount('journal_entries', 1);
        $this->assertDatabaseCount('receipts', 1);

        $entry = (int) DB::table('receipts')->value('journal_entry_id');
        $this->assertDatabaseHas('journal_entries', ['id' => $entry, 'source_reference' => 'admission:'.strtolower($key)]);
        $this->assertSame(110_000, $this->balance('1100'));
        $this->assertSame(-10_000, $this->balance('4100'));
        $this->assertSame(-100_000, $this->balance('3100'));
        // The member share subledger reconciles to share capital in the ledger.
        $this->assertSame(100_000, (int) DB::table('share_transactions')->where('ledger_account_id', $this->accounts['3100'])->sum('amount_paisa'));
        $this->assertDatabaseHas('share_transactions', ['member_id' => $member->id, 'units' => 2, 'unit_paisa' => 50_000, 'receipt_id' => $result['receipt_id']]);
        $this->assertDatabaseHas('members', ['id' => $member->id, 'status' => 'active', 'admission_receipt_id' => $result['receipt_id'], 'contribution_start_month' => '2026-12-01']);
        $this->assertDatabaseHas('member_status_events', ['member_id' => $member->id, 'from_status' => 'approved', 'to_status' => 'active', 'actor_id' => $this->treasurer->id]);

        $this->assertDomainError('Only an approved member awaiting admission can be admitted.',
            fn () => $this->admissions->handle($this->society, $this->treasurer, $member->fresh(), $this->date, $this->accounts['1100'], 'cash', null, (string) Str::uuid()));
        $this->assertDomainError('This request key was already used for a different payment.',
            fn () => $this->admissions->handle($this->society, $this->treasurer, $member, $this->date, $this->accounts['1200'], 'cash', null, $key));

        $second = $this->admissions->handle($this->society, $this->treasurer, $this->member('01711000002', true), $this->date, $this->accounts['1200'], 'bkash', 'TRX123', (string) Str::uuid());
        $this->assertSame('RC-2026-000002', $second['receipt_number']);

        $this->assertDomainError('This entry belongs to a workflow record and must be corrected there.',
            fn () => app(ReverseJournal::class)->request($this->society, $this->treasurer, 'admission:'.strtolower($key), $this->date, 'Undo'));
    }

    public function test_admission_requires_authorization_undertaking_policy_and_open_period(): void
    {
        $member = $this->member('01711000003', false);
        $collect = fn (?User $actor = null, string $method = 'cash', ?string $reference = null) => $this->admissions->handle(
            $this->society, $actor ?? $this->treasurer, $member, $this->date, $this->accounts['1100'], $method, $reference, (string) Str::uuid());

        $this->assertDomainError('Live collection is not authorized for this society.', fn () => $collect());
        $this->authorizeCollections();
        $this->assertDomainError('An approved signed undertaking is required before admission.', fn () => $collect());
        $this->approveUndertaking($member);
        $this->assertDomainError('No approved admission policy is in effect on this date.', fn () => $collect());
        $this->approvePolicy(10_000, 0, null);
        $this->assertThrows(fn () => $collect(null, 'bank'), InvalidArgumentException::class);
        DB::table('accounting_periods')->update(['status' => 'review']);
        $this->assertDomainError('An open accounting period is required.', fn () => $collect());
        $this->assertDatabaseHas('members', ['id' => $member->id, 'status' => 'approved', 'admission_receipt_id' => null]);
        $this->assertDatabaseCount('receipts', 0);
        DB::table('accounting_periods')->update(['status' => 'open']);

        $clerk = User::factory()->create();
        $role = Role::query()->create(['code' => 'clerk', 'name' => 'Clerk']);
        $role->permissions()->attach(Permission::query()->where('code', CollectAdmission::PERMISSION)->firstOrFail());
        $clerk->roles()->attach($role);
        $this->assertThrows(fn () => $collect($clerk), AuthorizationException::class);

        $collect(null, 'bank', 'SLIP-9');
        $this->assertDatabaseHas('receipts', ['member_id' => $member->id, 'amount_paisa' => 10_000, 'method' => 'bank', 'payment_reference' => 'SLIP-9']);
        $this->assertDatabaseCount('share_transactions', 0);
    }

    public function test_staff_page_shows_blockers_and_completes_admission(): void
    {
        $member = $this->member('01711000004', true);
        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->get(route('member-register.show', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('admissionLabel', __('member-admission.title')));
        $this->get(route('member-register.admission', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/admission')->where('blockers', ['not_authorized', 'policy'])->where('receipt', null));

        $this->authorizeCollections();
        $this->approvePolicy(5_000, 1, 100_000);
        $this->get(route('member-register.admission', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('blockers', [])->where('policy.total', '105000'));
        $this->post(route('member-register.admission-store', $member), [
            'date' => '2026-12-20', 'account' => $this->accounts['1100'], 'method' => 'nagad', 'request_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('reference');
        $this->post(route('member-register.admission-store', $member), [
            'date' => '2026-12-20', 'account' => $this->accounts['1100'], 'method' => 'cash', 'request_key' => (string) Str::uuid(),
        ])->assertRedirect(route('member-register.admission', $member));
        $this->get(route('member-register.admission', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.number', 'RC-2026-000001')->where('receipt.amount', '105000'));

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('member-register.admission', $member))->assertForbidden();
    }

    public function test_receipt_print_shows_words_marks_duplicates_and_requires_permission(): void
    {
        $this->authorizeCollections();
        $this->approvePolicy(5_050, 1, 100_000);
        $member = $this->member('01711000005', true);
        $receipt = $this->admissions->handle($this->society, $this->treasurer, $member, $this->date, $this->accounts['1100'], 'bkash', 'TRX-77', (string) Str::uuid());

        $this->actingAs($this->treasurer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('receipts.print', $receipt['receipt_id']))->assertForbidden();
        Role::query()->where('code', 'treasurer')->firstOrFail()->permissions()
            ->attach(Permission::query()->where('code', 'receipts.print')->firstOrFail());

        $first = $this->get(route('receipts.print', $receipt['receipt_id']).'?paper=80mm')->assertOk()
            ->assertSee('RC-2026-000001')->assertSee('২০ ডিসেম্বর ২০২৬')->assertSee('এক হাজার পঞ্চাশ টাকা পঞ্চাশ পয়সা মাত্র')
            ->assertSee('৳ ১,০৫০.৫০')->assertSee('TRX-77')->assertSee('80mm auto', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString(__('receipt.duplicate', ['copy' => '২']), (string) $first->getContent());
        $this->get(route('receipts.print', $receipt['receipt_id']))->assertOk()->assertSee(__('receipt.duplicate', ['copy' => '২']));
        $this->assertDatabaseHas('receipt_prints', ['receipt_id' => $receipt['receipt_id'], 'copy_number' => 2, 'paper' => 'a5', 'printed_by' => $this->treasurer->id]);
        $this->get(route('member-register.admission', $member))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.printUrl', route('receipts.print', $receipt['receipt_id'])));
        $this->get(route('receipts.print', 999_999))->assertNotFound();
    }

    public function test_admission_reversal_returns_the_member_to_approved_unless_dues_exist(): void
    {
        $this->authorizeCollections();
        $this->approvePolicy(10_000, 1, 50_000);
        foreach (['treasurer', 'president'] as $code) {
            Role::query()->where('code', $code)->firstOrFail()->permissions()
                ->attach(Permission::query()->whereIn('code', [ReverseReceipt::REQUEST, ReverseReceipt::REVIEW])->pluck('id'));
        }
        $reversals = app(ReverseReceipt::class);
        $member = $this->member('01711000006', true);
        $receipt = $this->admissions->handle($this->society, $this->treasurer, $member, $this->date, $this->accounts['1100'], 'cash', null, (string) Str::uuid());

        $request = $reversals->request($this->society, $this->treasurer, $receipt['receipt_id'], $this->date, 'Admitted by mistake');
        $reversals->review($this->society, $this->president, $request, true, 'Confirmed');
        $this->assertDatabaseHas('members', ['id' => $member->id, 'status' => 'approved', 'admission_receipt_id' => null]);
        $this->assertDatabaseHas('member_status_events', ['member_id' => $member->id, 'from_status' => 'active', 'to_status' => 'approved']);
        $this->assertSame(0, $this->balance('1100'));
        $this->assertSame(0, $this->balance('3100'));
        $this->assertSame(0, $this->balance('4100'));
        $this->assertSame(0, (int) DB::table('share_transactions')->whereNull('reversal_journal_entry_id')->sum('amount_paisa'));

        // The member can be admitted again with a new receipt.
        $again = $this->admissions->handle($this->society, $this->treasurer, $member->fresh(), $this->date, $this->accounts['1100'], 'cash', null, (string) Str::uuid());
        $this->assertDatabaseHas('members', ['id' => $member->id, 'status' => 'active', 'admission_receipt_id' => $again['receipt_id']]);
        DB::table('contribution_obligations')->insert([
            'society_id' => $this->society->id, 'member_id' => $member->id, 'period' => '2026-12-01', 'due_on' => '2026-12-10',
            'amount_paisa' => 100_000, 'share_basis_points' => 10_000, 'created_at' => now(),
            'contribution_policy_version_id' => $this->society->contributionPolicies()->forceCreate([
                'effective_from' => '2026-01-01', 'monthly_amount_paisa' => 100_000, 'due_day' => 10, 'share_basis_points' => 10_000,
                'share_unit_paisa' => 50_000, 'approval_reference' => 'AGM', 'approved_by' => $this->president->id, 'approved_at' => now(),
            ])->id,
        ]);
        $this->assertDomainError('Monthly dues already exist for this member, so the admission cannot be reversed.',
            fn () => $reversals->request($this->society, $this->treasurer, $again['receipt_id'], $this->date, 'Again'));
    }

    private function authorizeCollections(): void
    {
        $this->society->forceFill([
            'registration_number' => 'TEST-REG', 'registration_evidence_path' => 'registration/certificate.pdf',
            'registration_verified_by' => $this->president->id, 'registration_verified_at' => now(),
        ])->save();
        $this->society->authorizations()->forceCreate([
            'activity' => LiveActivity::Collection, 'evidence_path' => 'registration/collection.pdf',
            'verified_at' => now(), 'verified_by' => $this->president->id,
        ]);
    }

    private function approvePolicy(int $fee, int $units, ?int $unit): void
    {
        $policies = app(AdmissionPolicy::class);
        $id = $policies->propose($this->society, $this->treasurer, CarbonImmutable::parse('2026-01-01'), $fee,
            $fee > 0 ? $this->accounts['4100'] : null, $units, $unit, $units > 0 ? $this->accounts['3100'] : null, 'AGM');
        $policies->decide($this->society, $this->president, $id, true, 'Approved');
    }

    private function member(string $mobile, bool $undertaking): Member
    {
        $application = DB::table('membership_applications')->insertGetId([
            'society_id' => $this->society->id, 'submitted_by' => $this->president->id, 'name_bn' => 'সদস্য '.$mobile,
            'mobile' => strtr($mobile, ['০' => '0', '১' => '1', '৭' => '7']), 'date_of_birth' => '1990-01-01',
            'national_id' => 'encrypted', 'national_id_digest' => hash('sha256', $mobile), 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $member = Member::query()->forceCreate([
            'society_id' => $this->society->id, 'membership_application_id' => $application,
            'member_number' => 'KPS-'.$application, 'status' => 'approved',
        ]);
        if ($undertaking) {
            $this->approveUndertaking($member);
        }

        return $member;
    }

    private function approveUndertaking(Member $member): void
    {
        DB::table('member_undertakings')->insert([
            'member_id' => $member->id, 'template_reference' => 'T-1', 'accepted_on' => '2026-12-01', 'path' => 'undertakings/x.pdf',
            'base_revision' => 0, 'approved_revision' => 1, 'submitted_by' => $this->treasurer->id,
            'reviewed_by' => $this->president->id, 'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function balance(string $code): int
    {
        return (int) DB::table('journal_lines')->where('ledger_account_id', $this->accounts[$code])
            ->selectRaw("COALESCE(SUM(CASE WHEN side = 'debit' THEN amount_paisa ELSE -amount_paisa END), 0) as net")->value('net');
    }

    private function assertDomainError(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected: {$message}");
        } catch (DomainException $error) {
            $this->assertSame($message, $error->getMessage());
        }
    }
}
