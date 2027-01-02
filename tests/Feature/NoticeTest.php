<?php

namespace Tests\Feature;

use App\Http\Controllers\NoticeController;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Society;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class NoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_see_general_notices_and_only_their_own_individual_notices(): void
    {
        $this->seed();
        $society = Society::query()->sole();
        $secretary = User::factory()->create();
        $role = Role::query()->where('code', 'general-secretary')->firstOrFail();
        $role->permissions()->attach(Permission::query()->where('code', NoticeController::PERMISSION)->firstOrFail());
        $secretary->roles()->attach($role);
        $members = [];
        foreach (['alice', 'bob'] as $i => $name) {
            $application = DB::table('membership_applications')->insertGetId([
                'society_id' => $society->id, 'submitted_by' => $secretary->id, 'name_bn' => $name, 'mobile' => '0171100000'.$i,
                'date_of_birth' => '1990-01-01', 'national_id' => 'x', 'national_id_digest' => hash('sha256', $name), 'status' => 'approved',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $members[$name] = Member::query()->forceCreate(['society_id' => $society->id, 'membership_application_id' => $application, 'member_number' => 'KPS-'.$application, 'status' => 'active']);
        }
        $alice = User::factory()->create(['member_number' => $members['alice']->member_number]);
        $bob = User::factory()->create(['member_number' => $members['bob']->member_number]);

        $this->actingAs($alice)->get(route('notices.index'))->assertForbidden();
        $this->actingAs($secretary)->post(route('notices.store'), ['category' => 'meeting', 'title_bn' => 'বার্ষিক সাধারণ সভা', 'body_bn' => '১৫ জানুয়ারি সভা হবে।'])
            ->assertRedirect(route('notices.index'));
        $this->post(route('notices.store'), ['category' => 'individual', 'member' => 'KPS-0', 'title_bn' => 'x', 'body_bn' => 'y'])
            ->assertSessionHasErrors(['member' => __('notices.member_not_found')]);
        $this->post(route('notices.store'), ['category' => 'individual', 'member' => strtolower($members['alice']->member_number),
            'title_bn' => 'বকেয়া স্মরণ', 'body_bn' => 'আপনার ডিসেম্বরের চাঁদা বাকি আছে।'])->assertRedirect();
        $this->post(route('notices.store'), ['category' => 'general', 'title_bn' => 'পুরনো', 'body_bn' => 'বাতিল হবে'])->assertRedirect();
        $old = (int) DB::table('notices')->where('title_bn', 'পুরনো')->value('id');
        $this->post(route('notices.withdraw', $old))->assertRedirect();
        $edit = ['category' => 'meeting', 'title_bn' => 'বার্ষিক সাধারণ সভা', 'body_bn' => 'পরিবর্তিত বার্তা'];
        $this->patch(route('notices.update', $old), $edit)->assertConflict();
        $meetingNotice = DB::table('notices')->where('category', 'meeting')->value('id');
        $this->patch(route('notices.update', $meetingNotice), $edit + ['title_en' => 'Updated notice'])->assertRedirect();
        $this->assertDatabaseHas('notices', ['id' => $meetingNotice, 'title_en' => 'Updated notice']);

        $this->actingAs($alice)->get(route('portal.home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('notices', 2)->where('notices.0.title', 'বকেয়া স্মরণ')->where('notices.1.title', 'বার্ষিক সাধারণ সভা'));
        $this->actingAs($bob)->get(route('portal.home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('notices', 1)->where('notices.0.category', 'meeting'));
    }
}
