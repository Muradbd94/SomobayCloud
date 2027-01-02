<?php

namespace Tests\Feature;

use App\Http\Controllers\Settings\MembershipApplicationController;
use App\Http\Controllers\Settings\MembershipReviewController;
use App\Models\MembershipApplication;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MembershipApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_verification_and_independent_admission_review(): void
    {
        $this->seed();
        Storage::fake('local');
        $intake = User::factory()->create();
        $approver = User::factory()->create();
        $intakeRole = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $approverRole = Role::query()->where('code', 'president')->firstOrFail();
        $review = Permission::query()->where('code', MembershipReviewController::PERMISSION)->firstOrFail();
        $intakeRole->permissions()->attach([
            $review->getKey(),
            Permission::query()->where('code', MembershipApplicationController::PERMISSION)->firstOrFail()->getKey(),
        ]);
        $approverRole->permissions()->attach($review);
        $intake->roles()->attach($intakeRole);
        $approver->roles()->attach($approverRole);
        $this->actingAs($intake)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->post(route('membership-applications.store'), [
            'name_bn' => 'আবেদনকারী', 'mobile' => '01700000042',
            'date_of_birth' => '1990-01-02', 'national_id' => '0123456789',
            'occupation' => 'Grower', 'alternate_mobile' => '+৮৮০১৮০০০০০০৪২',
            'present_address' => 'Private test address',
        ])->assertRedirect();
        $application = MembershipApplication::query()->sole();
        $edit = ['name_bn' => $application->name_bn, 'name_en' => 'Updated applicant', 'mobile' => $application->mobile];
        $this->actingAs($approver)->patch(route('membership-applications.update', $application), $edit)->assertForbidden();
        $this->actingAs($intake)->patch(route('membership-applications.update', $application), $edit)->assertRedirect();
        $this->assertSame('Updated applicant', $application->refresh()->name_en);
        $this->assertSame('01800000042', $application->alternate_mobile);
        $this->get(route('membership-applications.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('applications.data.0.present_address')->missing('applications.data.0.alternate_mobile'));
        $decision = route('membership-applications.review', $application);
        $this->post($decision, ['decision' => 'verified'])->assertConflict();
        $this->post(route('membership-applications.upload', $application), [
            'evidence' => UploadedFile::fake()->create('evidence.pdf', 10, 'application/pdf'),
        ])->assertRedirect();
        $document = $application->documents()->sole();
        $this->patch(route('membership-applications.update', $application), $edit)->assertConflict();
        $this->delete(route('membership-applications.destroy', $application))->assertConflict();
        Storage::disk('local')->assertExists($document->path);
        $this->post($decision, ['decision' => 'verified'])->assertRedirect();
        $this->post($decision, ['decision' => 'approved'])->assertForbidden();

        $download = route('membership-applications.download', [$application, $document]);
        $this->actingAs(User::factory()->create())->get($download)->assertForbidden();
        $this->actingAs($approver)->get($download)->assertDownload('membership-evidence.pdf');
        $this->post($decision, ['decision' => 'approved'])->assertRedirect();
        $this->post($decision, ['decision' => 'approved'])->assertConflict();
        $this->assertSame('approved', $application->refresh()->status);
        $member = $application->member()->sole();
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard')
            ->where('membershipOverview.registered', 1)
            ->where('membershipOverview.awaitingVerification', 0)
            ->where('membershipOverview.awaitingDecision', 0));
        $this->assertSame('KPS-'.$application->id, $member->member_number);
        $this->assertSame('approved', $member->status);
        foreach (['আবেদন', '+৮৮০১৭০০০০০০৪২', $member->member_number] as $search) {
            $this->get(route('member-register.index', ['q' => $search]))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('membership/register')
                    ->has('members.data', 1)
                    ->where('members.data.0.number', $member->member_number)
                    ->missing('members.data.0.national_id'));
        }
        $this->get(route('member-register.index', ['q' => '%']))->assertInertia(
            fn (AssertableInertia $page) => $page->has('members.data', 0),
        );
        $profile = route('member-register.show', $member);
        $this->get($profile)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('admission.events', 2)
            ->where('admission.events.0.actor', $intake->name)
            ->where('admission.events.1.actor', $approver->name)
            ->has('admission.documents', 1)
            ->where('admission.documents.0', $download)
            ->has('details', 3)
            ->where('details.0.value', 'Grower')
            ->where('details.1.value', '01800000042')
            ->where('details.2.value', 'Private test address'));
        $applicationPrint = route('membership-applications.print', $application);
        $memberPrint = route('member-register.print', $member);
        $this->get($applicationPrint)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('lang="bn"', escape: false)
            ->assertSeeText($application->name_bn)
            ->assertDontSee('0123456789');
        $this->get($memberPrint)->assertOk()
            ->assertSeeText($member->member_number)
            ->assertDontSee('Private test address')
            ->assertDontSee('0123456789');
        $store = route('member-register.nominees-store', $member);
        $nominees = [
            ['name' => 'Test Nominee A', 'relationship' => 'Sibling', 'share' => 6000],
            ['name' => 'Test Nominee B', 'relationship' => 'Parent', 'share' => 4000],
        ];
        $this->post($store, ['revision' => 0, 'nominees' => [$nominees[0]]])->assertSessionHasErrors('nominees');
        $this->post($store, ['revision' => 0, 'nominees' => $nominees])->assertRedirect($profile);
        $proposal = $member->nomineeProposals()->sole();
        $decision = route('member-register.nominees-decide', [$member, $proposal]);
        $this->post($decision, ['approved' => true])->assertForbidden();
        $this->actingAs($intake)->post($store, ['revision' => 0, 'nominees' => $nominees])->assertRedirect($profile);
        $stale = $member->nomineeProposals()->latest('id')->firstOrFail();
        $this->get($profile)->assertInertia(fn (AssertableInertia $page) => $page->has('nominees', 0));
        $this->post($decision, ['approved' => true])->assertRedirect($profile);
        $this->get($profile)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/profile')->has('nominees', 2)->where('nominees.0.share', 6000)
            ->missing('member.national_id'));
        $this->actingAs($approver)->post(route('member-register.nominees-decide', [$member, $stale]), ['approved' => true])
            ->assertConflict();
        $storeUndertaking = route('member-register.undertakings-store', $member);
        $evidence = [
            'revision' => 0,
            'template_reference' => 'Board resolution U-1',
            'accepted_on' => today()->toDateString(),
            'signed_evidence' => UploadedFile::fake()->create('signed.pdf', 10, 'application/pdf'),
        ];
        $this->post($storeUndertaking, [...$evidence, 'accepted_on' => today()->addDay()->toDateString()])
            ->assertSessionHasErrors('accepted_on');
        $this->post($storeUndertaking, $evidence)->assertRedirect($profile);
        $record = $member->undertakings()->sole();
        $reviewUndertaking = route('member-register.undertakings-decide', [$member, $record]);
        $downloadUndertaking = route('member-register.undertakings-download', [$member, $record]);
        $this->post($reviewUndertaking, ['decision' => 'approve'])->assertForbidden();
        $this->get($profile)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('undertakingRevision', 0)
            ->where('currentUndertakingId', null)
            ->missing('undertakings.data.0.path'));
        $this->actingAs($intake)->get($downloadUndertaking)->assertDownload('signed-undertaking.pdf');
        $this->post($storeUndertaking, $evidence)->assertRedirect($profile);
        $pending = $member->undertakings()->latest('id')->firstOrFail();
        $this->post($reviewUndertaking, ['decision' => 'approve'])->assertRedirect($profile);
        $this->post($reviewUndertaking, ['decision' => 'approve'])->assertConflict();
        $this->post($storeUndertaking, $evidence)->assertConflict();
        $this->assertDatabaseCount('member_undertakings', 2);
        $this->assertCount(2, Storage::disk('local')->allFiles('member-undertakings'));
        Storage::disk('local')->assertExists([$record->path, $pending->path]);
        $staleReview = route('member-register.undertakings-decide', [$member, $pending]);
        $this->actingAs($approver)->post($staleReview, ['decision' => 'approve'])->assertConflict();
        $this->post($staleReview, ['decision' => 'reject'])->assertSessionHasErrors('reason');
        $this->post($staleReview, ['decision' => 'reject', 'reason' => 'Superseded'])->assertRedirect($profile);
        $this->post($storeUndertaking, [...$evidence, 'revision' => 1])->assertRedirect($profile);
        $replacement = $member->undertakings()->latest('id')->firstOrFail();
        $this->actingAs($intake)->post(
            route('member-register.undertakings-decide', [$member, $replacement]),
            ['decision' => 'approve'],
        )->assertRedirect($profile);
        $this->get($profile)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('undertakingRevision', 2)
            ->where('currentUndertakingId', $replacement->getKey())
            ->where('undertakings.data.1.rejectionReason', 'Superseded')
            ->where('undertakings.data.2.revision', 1));

        $this->actingAs(User::factory()->create())->get(route('member-register.index'))->assertForbidden();
        $this->get($downloadUndertaking)->assertForbidden();
        $this->get($applicationPrint)->assertForbidden();
        $this->get($memberPrint)->assertForbidden();
        $this->get($profile)->assertForbidden();
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard')->where('membershipOverview', null));
        $this->actingAs($intake)->withSession(['auth.password_confirmed_at' => 0])
            ->get($memberPrint)->assertRedirect(route('password.confirm'));
        $this->assertDatabaseCount('members', 1);
        $this->assertDatabaseCount('membership_application_events', 2);
        $this->assertDatabaseCount('users', 4);
    }

    public function test_intake_is_authorized_and_keeps_national_id_private(): void
    {
        $this->seed();
        $staff = User::factory()->create();
        $url = route('membership-applications.store');
        $data = [
            'name_bn' => 'পরীক্ষামূলক আবেদনকারী',
            'mobile' => '+৮৮০১৭০০০০০০৪২',
            'date_of_birth' => '1990-01-02',
            'national_id' => '০১২৩৪৫৬৭৮৯',
        ];
        $this->actingAs($staff)->post($url, $data)->assertForbidden();

        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', MembershipApplicationController::PERMISSION)->firstOrFail());
        $staff->roles()->attach($role);
        $this->post($url, $data)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post($url, $data)->assertRedirect(route('membership-applications.index'));

        $application = MembershipApplication::query()->sole();
        $this->assertSame('01700000042', $application->mobile);
        $this->assertSame('0123456789', $application->national_id);
        $this->assertNotSame('0123456789', DB::table('membership_applications')->value('national_id'));
        $this->assertSame('pending', $application->status);
        $this->post($url, [...$data, 'national_id' => '0123456789'])
            ->assertSessionHasErrors('national_id')
            ->assertSessionMissing('_old_input.national_id');
        $this->assertDatabaseCount('membership_applications', 1);
        $this->get(route('membership-applications.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/applications')
            ->where('applications.data.0.status', 'pending')
            ->missing('applications.data.0.national_id')
            ->missing('applications.data.0.national_id_digest'));
        $this->post(route('membership-applications.withdraw', $application))->assertRedirect();
        $this->assertSame('withdrawn', $application->refresh()->status);
        $this->assertDatabaseHas('membership_application_events', [
            'membership_application_id' => $application->id, 'actor_id' => $staff->id, 'to_status' => 'withdrawn',
        ]);
        $this->post(route('membership-applications.withdraw', $application))->assertConflict();
        $this->delete(route('membership-applications.destroy', $application))->assertConflict();
        $this->post($url, [...$data, 'national_id' => '1234567890'])->assertRedirect();
        $draft = MembershipApplication::query()->where('status', 'pending')->sole();
        $this->delete(route('membership-applications.destroy', $draft))->assertRedirect();
        $this->assertDatabaseMissing('membership_applications', ['id' => $draft->id]);
    }
}
