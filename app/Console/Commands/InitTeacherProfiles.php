<?php

namespace App\Console\Commands;

use App\Models\Service;
use App\Models\Teacher;
use App\Models\TeacherProfile;
use Illuminate\Console\Command;

class InitTeacherProfiles extends Command
{
    protected $signature = 'booking:init-profiles';
    protected $description = 'Initialize public teacher profiles and mark trial services';

    public function handle(): int
    {
        $this->info('Initializing teacher profiles and trial services...');

        // Mark trial services
        Service::whereIn('appointment_plus_service_id', ['19573', '19693', '21121', '10502'])
            ->orWhere('name', 'like', '%100%')
            ->update([
                'is_free_trial' => true,
                'is_public'     => true,
            ]);

        // Default all active services to is_public = true if not set
        Service::whereNull('is_public')->update(['is_public' => true]);

        // Sample specialties & bios for profiles
        $sampleSpecialties = [
            ['Modern Standard Arabic (MSA)', 'Egyptian Colloquial (ECA)', 'Grammar & Syntax'],
            ['Conversational Arabic', 'Egyptian Dialect', 'Beginners & Kids'],
            ['Quranic Arabic', 'Tajweed', 'Classical Arabic Literature'],
            ['Media Arabic', 'Business Arabic', 'Advanced Conversation'],
            ['Children Arabic', 'Interactive Storytelling', 'Pronunciation & Phonics'],
        ];

        $teachers = Teacher::where('status', 'Active')->get();
        $this->info("Found {$teachers->count()} active teachers.");

        foreach ($teachers as $idx => $t) {
            $specialties = $sampleSpecialties[$idx % count($sampleSpecialties)];
            
            TeacherProfile::firstOrCreate(
                ['teacher_id' => $t->id],
                [
                    'photo'           => $t->picture_link ?: '/images/default-avatar.svg',
                    'bio_en'          => $t->bio ?: 'Certified native Arabic teacher at Arab Academy with years of experience delivering interactive private online lessons.',
                    'bio_ar'          => 'معلم لغة عربية معتمد ومتخصص في تعليم الناطقين بغيرها، بخبرة واسعة في تبسيط القواعد وتنمية مهارات التحدث والتواصل.',
                    'specialties'     => $specialties,
                    'languages'       => ['Arabic (Native)', 'English (Fluent)'],
                    'intro_video_url' => null,
                    'is_public'       => true,
                    'public_order'    => $idx + 1,
                    'rating_avg'      => 4.90 + (($idx % 3) * 0.05),
                    'rating_count'    => 15 + ($idx * 7),
                ]
            );
        }

        $this->info('Teacher profiles initialized successfully.');
        return self::SUCCESS;
    }
}
