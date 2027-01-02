<?php

namespace Tests\Feature;

use App\Http\Controllers\MeetingController;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class GovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_meetings_record_attendance_minutes_and_numbered_resolutions(): void
    {
        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $society = Society::query()->sole();
        $secretary = User::factory()->create();
        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', MeetingController::PERMISSION)->firstOrFail());
        $secretary->roles()->attach($role);
        $members = [];
        foreach ([1, 2, 3] as $i) {
            $application = DB::table('membership_applications')->insertGetId([
                'society_id' => $society->id, 'submitted_by' => $secretary->id, 'name_bn' => 'সদস্য '.$i, 'mobile' => '0171100000'.$i,
                'date_of_birth' => '1990-01-01', 'national_id' => 'x', 'national_id_digest' => hash('sha256', (string) $i), 'status' => 'approved',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $members[$i] = Member::query()->forceCreate(['society_id' => $society->id, 'membership_application_id' => $application, 'member_number' => 'KPS-'.$application, 'status' => 'active']);
        }
        $memberUser = User::factory()->create(['member_number' => $members[1]->member_number]);

        $this->actingAs($memberUser)->get(route('meetings.index'))->assertForbidden();
        $this->actingAs($secretary)->post(route('meetings.store'), ['kind' => 'general', 'title' => 'বার্ষিক সাধারণ সভা ২০২৬',
            'scheduled_at' => '2026-12-28T15:00', 'venue' => 'সমিতি কার্যালয়', 'agenda' => "১. হিসাব অনুমোদন\n২. লভ্যাংশ"])->assertRedirect();
        $meeting = (int) DB::table('meetings')->value('id');
        $edit = ['kind' => 'general', 'title' => 'বার্ষিক সাধারণ সভা ২০২৬',
            'scheduled_at' => '2026-12-28T16:00', 'venue' => 'সমিতি কার্যালয়', 'agenda' => 'হিসাব অনুমোদন'];
        $this->patch(route('meetings.update', $meeting), $edit)->assertRedirect();
        $this->assertDatabaseHas('meetings', ['id' => $meeting, 'scheduled_at' => '2026-12-28 16:00:00']);

        $this->actingAs($memberUser)->get(route('portal.home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('meetings.0.title', 'বার্ষিক সাধারণ সভা ২০২৬'));

        $this->actingAs($secretary)->post(route('meetings.resolution', $meeting), ['text' => 'x', 'for' => 1, 'against' => 0, 'abstain' => 0, 'outcome' => 'passed'])->assertStatus(409);
        $this->post(route('meetings.attendance', $meeting), ['members' => 'KPS-999'])->assertSessionHasErrors('members');
        $numbers = strtr($members[1]->member_number.', '.$members[2]->member_number, ['1' => '১', '2' => '২']);
        $this->post(route('meetings.attendance', $meeting), ['members' => strtolower($numbers)])->assertRedirect();
        $this->post(route('meetings.attendance', $meeting), ['members' => $members[2]->member_number])->assertRedirect();
        $this->assertDatabaseCount('meeting_attendances', 2);

        $this->post(route('meetings.minutes', $meeting), ['status' => 'held', 'minutes' => ''])->assertSessionHasErrors('minutes');
        $this->post(route('meetings.minutes', $meeting), ['status' => 'held', 'minutes' => 'হিসাব সর্বসম্মতিক্রমে অনুমোদিত।'])->assertRedirect();
        $this->patch(route('meetings.update', $meeting), $edit)->assertConflict();
        $this->post(route('meetings.minutes', $meeting), ['status' => 'cancelled'])->assertConflict();
        $this->post(route('meetings.resolution', $meeting), ['text' => '২০২৫-২৬ অর্থবছরের হিসাব অনুমোদিত।', 'for' => '২', 'against' => '০', 'abstain' => '০', 'outcome' => 'passed'])->assertRedirect();
        $this->post(route('meetings.resolution', $meeting), ['text' => 'লভ্যাংশ প্রস্তাব।', 'for' => 0, 'against' => 2, 'abstain' => 0, 'outcome' => 'rejected'])->assertRedirect();

        $this->get(route('meetings.show', $meeting))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('governance/meeting')->has('attendees', 2)->where('activeMembers', 3)
            ->where('resolutions.0.number', 'R-2026-001')->where('resolutions.0.for', 2)->where('resolutions.1.outcome', 'rejected')
            ->where('meeting.status', 'held'));
        $this->get(route('meetings.print', $meeting))->assertOk()->assertSee('R-2026-001')->assertSee('বার্ষিক সাধারণ সভা ২০২৬')
            ->assertSee(__('governance.present', ['count' => 2, 'total' => 3]));
    }
}
