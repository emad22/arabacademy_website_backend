<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Teacher;
use App\Models\TeacherProfile;
use Illuminate\Database\Seeder;

class TeacherProfileSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Mark MSA 100 and ECA 100 as Free Trial services if present
        Service::whereIn('appointment_plus_service_id', ['19573', '19693', '21121'])
            ->orWhere('name', 'like', '%100%')
            ->update([
                'is_free_trial' => true,
                'is_public'     => true,
            ]);

        // If no service has is_free_trial true, mark first active service
        if (!Service::where('is_free_trial', true)->exists()) {
            Service::query()->first()?->update([
                'is_free_trial' => true,
                'is_public'     => true,
            ]);
        }

        // 2. Ensure each active teacher has a teacher_profile
        $activeTeachers = Teacher::where('status', 'Active')->get();
        $sampleSpecialties = [
            ['Modern Standard Arabic (MSA)', 'Egyptian Colloquial (ECA)', 'Grammar & Syntax'],
            ['Conversational Arabic', 'Egyptian Dialect', 'Beginners & Kids'],
            ['Quranic Arabic', 'Tajweed', 'Classical Arabic Literature'],
            ['Media Arabic', 'Business Arabic', 'Advanced Conversation'],
            ['Children Arabic', 'Interactive Storytelling', 'Pronunciation & Phonics'],
        ];

        foreach ($activeTeachers as $index => $teacher) {
            $specialties = $sampleSpecialties[$index % count($sampleSpecialties)];
            
            TeacherProfile::firstOrCreate(
                ['teacher_id' => $teacher->id],
                [
                    'photo'           => $teacher->picture_link ?: '/images/default-avatar.svg',
                    'bio_en'          => $teacher->bio ?: "Experienced and certified native Arabic instructor dedicated to helping students achieve fluency with personalized interactive lessons.",
                    'bio_ar'          => "معلم لغة عربية معتمد ومتخصص في تعليم الناطقين بغيرها، بخبرة واسعة في تبسيط القواعد وتنمية مهارات التحدث والتواصل.",
                    'specialties'     => $specialties,
                    'languages'       => ['Arabic (Native)', 'English (Fluent)'],
                    'intro_video_url' => null,
                    'is_public'       => true,
                    'public_order'    => $index + 1,
                    'rating_avg'      => 4.90 + ($index % 3) * 0.05,
                    'rating_count'    => 18 + ($index * 7),
                ]
            );
        }
    }
}
