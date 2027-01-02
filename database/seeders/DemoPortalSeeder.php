<?php

namespace Database\Seeders;

use App\Models\Society;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoPortalSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('The demo portal seeder requires a local or testing environment.');
        }

        DB::transaction(function (): void {
            $society = Society::query()->where('code', 'kalinagar')->lockForUpdate()->firstOrFail();
            $president = User::query()->where('email', 'demo.president@example.test')->firstOrFail();
            $now = now();

            $title = 'Demo: Monthly member meeting';
            $meeting = ['society_id' => $society->id, 'created_by' => $president->id, 'title' => $title];
            if (! DB::table('meetings')->where($meeting)->exists()) {
                DB::table('meetings')->insert($meeting + [
                    'kind' => 'general',
                    'scheduled_at' => $now->copy()->addWeek()->setTime(16, 0),
                    'venue' => 'Demo community hall',
                    'agenda' => 'Review monthly contributions and project updates.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ([
                ['meeting', $title, 'ডেমো: মাসিক সদস্য সভা', 'Check the meetings schedule for the next member meeting.', 'পরবর্তী সদস্য সভার সময়সূচি দেখুন।'],
                ['contribution', 'Demo: Monthly contribution reminder', 'ডেমো: মাসিক জমার স্মরণবার্তা', 'Check your passbook for your latest contribution and receipt.', 'সর্বশেষ জমা ও রসিদ দেখতে সদস্য বই দেখুন।'],
            ] as [$category, $titleEn, $titleBn, $bodyEn, $bodyBn]) {
                $notice = ['society_id' => $society->id, 'published_by' => $president->id, 'title_en' => $titleEn];
                if (! DB::table('notices')->where($notice)->exists()) {
                    DB::table('notices')->insert($notice + [
                        'category' => $category,
                        'title_bn' => $titleBn,
                        'body_en' => $bodyEn,
                        'body_bn' => $bodyBn,
                        'published_at' => $now,
                    ]);
                }
            }
        });
    }
}
