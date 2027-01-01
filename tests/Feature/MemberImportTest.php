<?php

namespace Tests\Feature;

use App\Actions\MemberImport;
use App\Models\MembershipApplication;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MemberImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_reports_row_errors_and_approval_creates_pending_applications(): void
    {
        $this->seed();
        [$clerk, $secretary] = [User::factory()->create(), User::factory()->create()];
        foreach ([[$clerk, 'treasurer'], [$secretary, 'general-secretary']] as [$user, $code]) {
            $role = Role::query()->where('code', $code)->firstOrFail();
            $role->permissions()->attach(Permission::query()->whereIn('code', [MemberImport::SUBMIT, MemberImport::REVIEW])->pluck('id'));
            $user->roles()->attach($role);
        }
        $csv = "\xEF\xBB\xBFname_bn,name_en,mobile,date_of_birth,national_id,father_name\n"
            ."রহিমা বেগম,Rahima Begum,০১৭১১০০০০০১,১৯৯০-০১-১৫,১২৩৪৫৬৭৮৯০,করিম\n"
            ."\"করিম, উদ্দিন\",,+8801711000002,1985-05-05,1234567891234,\n"
            .",,01711000003,1990-01-01,1234567892,\n"
            ."দ্বৈত,,01711000004,1990-01-01,1234567890,\n"
            ."ভুল তারিখ,,01711000001,2099-01-01,12345,\n";

        $this->actingAs($clerk)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->post(route('member-import.store'), ['file' => UploadedFile::fake()->createWithContent('bad.csv', "name,phone\nx,y\n")])
            ->assertSessionHasErrors(['file' => __('member-import.errors.file')]);
        $this->post(route('member-import.store'), ['file' => UploadedFile::fake()->createWithContent('members.csv', $csv)])->assertRedirect();
        $batch = (int) DB::table('member_import_batches')->value('id');
        $this->assertDatabaseHas('member_import_batches', ['id' => $batch, 'row_count' => 5, 'valid_count' => 2]);
        $this->assertDatabaseCount('membership_applications', 0);
        $this->assertDatabaseMissing('member_import_rows', ['national_id' => '1234567890']);

        $this->get(route('member-import.index', ['batch' => $batch]))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/import')->where('rows.0.mobile', '01711000001')->where('rows.0.errors', [])
            ->where('rows.1.name', 'করিম, উদ্দিন')->where('rows.1.mobile', '01711000002')
            ->has('rows.2.errors', 1)->where('rows.3.errors.0', __('member-import.errors.duplicate_in_file', ['row' => 2]))
            ->where('batches.0.canReview', false));
        $this->post(route('member-import.review', $batch), ['approved' => '1', 'decision' => 'Self'])->assertForbidden();

        $this->actingAs($secretary)->post(route('member-import.review', $batch), ['approved' => '1', 'decision' => 'Checked against register'])->assertRedirect();
        $this->assertDatabaseCount('membership_applications', 2);
        $this->assertDatabaseHas('membership_applications', ['name_bn' => 'রহিমা বেগম', 'mobile' => '01711000001', 'status' => 'pending',
            'father_name' => 'করিম', 'submitted_by' => $clerk->id]);
        $this->assertSame('1234567890', MembershipApplication::query()->where('mobile', '01711000001')->firstOrFail()->national_id);
        $this->assertDatabaseHas('member_import_batches', ['id' => $batch, 'approved' => true, 'created_count' => 2]);
        $this->assertDatabaseCount('members', 0);

        // A later file with the same person is flagged against the existing application.
        $this->actingAs($clerk)->post(route('member-import.store'), ['file' => UploadedFile::fake()->createWithContent('again.csv', "name_bn,mobile,date_of_birth,national_id\nরহিমা,01711000009,1990-01-01,1234567890\n")]);
        $this->assertDatabaseHas('member_import_batches', ['file_name' => 'again.csv', 'valid_count' => 0]);
        $this->get(route('member-import.template'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $application = MembershipApplication::query()->where('mobile', '01711000001')->firstOrFail();
        DB::table('members')->insert([
            'society_id' => $application->society_id, 'membership_application_id' => $application->id,
            'member_number' => 'KPS-TEST',
        ]);
        $file = tempnam(sys_get_temp_dir(), 'somobay-history-');
        $this->assertIsString($file);
        try {
            file_put_contents($file, "source_reference,member_number,paid_on,period,share_taka,savings_taka\n"
                ."history:1,KPS-TEST,2026-11-10,2026-11,১২.৫০,1.25\n"
                ."HISTORY:1,KPS-TEST,2026-12-01,2026-12,12.50,1.25\n");
            $this->artisan('contributions:preview-history', ['file' => $file, '--cutover' => '2026-12-01'])
                ->expectsOutputToContain('Duplicate source reference from row 2.')
                ->expectsOutputToContain('Valid allocations 1. Rows with errors 1. Valid share total 1250 paisa and savings total 125 paisa.')
                ->assertFailed();
            $this->assertDatabaseCount('journal_entries', 0);
            $this->assertDatabaseCount('contribution_allocations', 0);
        } finally {
            unlink($file);
        }
    }
}
