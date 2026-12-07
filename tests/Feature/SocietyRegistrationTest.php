<?php

namespace Tests\Feature;

use App\Enums\LiveActivity;
use App\Models\Society;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocietyRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_society_begins_without_live_authorization(): void
    {
        $this->seed();
        $this->seed();
        $society = Society::query()->sole();

        $this->assertFalse($society->hasVerifiedAuthorization(LiveActivity::Collection));
        $this->assertFalse($society->hasVerifiedAuthorization(LiveActivity::Investment));
    }

    public function test_authorization_requires_verified_registration_and_activity_specific_evidence(): void
    {
        $this->seed();
        $society = Society::query()->sole();
        $reviewer = User::factory()->create();
        $authorization = $society->authorizations()->forceCreate([
            'activity' => LiveActivity::Collection->value,
            'evidence_path' => 'registration/collection-authority.pdf',
            'verified_by' => $reviewer->getKey(),
            'verified_at' => now(),
        ]);

        $this->assertFalse($society->hasVerifiedAuthorization(LiveActivity::Collection));

        $society->forceFill([
            'registration_number' => 'TEST-REGISTRATION',
            'registration_verified_by' => $reviewer->getKey(),
            'registration_verified_at' => now(),
        ])->save();
        $this->assertFalse($society->hasVerifiedAuthorization(LiveActivity::Collection));

        $society->forceFill(['registration_evidence_path' => 'registration/certificate.pdf'])->save();
        $this->assertTrue($society->hasVerifiedAuthorization(LiveActivity::Collection));
        $this->assertFalse($society->hasVerifiedAuthorization(LiveActivity::Investment));

        $authorization->forceFill(['verified_at' => now()->addDay()])->save();
        $this->assertFalse($society->hasVerifiedAuthorization(LiveActivity::Collection));

        $authorization->forceFill(['verified_at' => now(), 'revoked_at' => now()])->save();
        $this->assertFalse($society->hasVerifiedAuthorization(LiveActivity::Collection));
    }
}
