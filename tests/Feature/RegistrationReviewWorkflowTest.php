<?php

namespace Tests\Feature;

use App\Enums\LiveActivity;
use App\Http\Controllers\Settings\RegistrationReviewController;
use App\Models\Permission;
use App\Models\RegistrationReview;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegistrationReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_evidence_requires_independent_review(): void
    {
        $this->seed();
        Storage::fake('local');
        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', RegistrationReviewController::PERMISSION)->firstOrFail());
        $submitter = User::factory()->create();
        $reviewer = User::factory()->create();
        $submitter->roles()->attach($role);
        $reviewer->roles()->attach($role);

        $activity = fn (string $kind) => [
            'activity' => $kind,
            'evidence' => UploadedFile::fake()->create('authority.pdf', 10, 'application/pdf'),
        ];
        $this->actingAs($submitter)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post(route('registration-review.store'), $activity('collection'))->assertSessionHasErrors('activity');

        $this->actingAs($submitter)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post(route('registration-review.store'), [
                'registration_number' => 'TEST-42',
                'evidence' => UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf'),
            ])->assertRedirect(route('registration-review.index'));

        $submission = RegistrationReview::query()->sole();
        Storage::disk('local')->assertExists($submission->evidence_path);
        $this->assertNull(Society::query()->sole()->registration_verified_at);
        $decision = route('registration-review.decide', $submission);
        $this->post($decision, ['approved' => true])->assertForbidden();

        $download = route('registration-review.download', $submission);
        $this->actingAs(User::factory()->create())->get($download)->assertForbidden();
        $this->actingAs($reviewer)->get($download)->assertDownload('registration.pdf');
        $this->post($decision, ['approved' => true])->assertRedirect(route('registration-review.index'));
        $this->post($decision, ['approved' => false])->assertConflict();
        $this->assertSame($reviewer->id, Society::query()->sole()->registration_verified_by);

        $this->actingAs($submitter)->post(route('registration-review.store'), $activity('collection'))->assertRedirect();
        $collection = RegistrationReview::query()->where('activity', 'collection')->sole();
        $this->assertFalse(Society::query()->sole()->hasVerifiedAuthorization(LiveActivity::Collection));
        $this->actingAs($reviewer)->post(route('registration-review.decide', $collection), ['approved' => true])->assertRedirect();
        $society = Society::query()->sole();
        $this->assertTrue($society->hasVerifiedAuthorization(LiveActivity::Collection));
        $this->assertFalse($society->hasVerifiedAuthorization(LiveActivity::Investment));
        $this->assertFalse($society->canAcceptLiveContributions(now()->startOfMonth()));
    }
}
