<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Models\User;
use App\Models\Course;
use App\Models\Lms\LmsEnrollment;
use App\Models\Lms\LmsScormTrack;

class LmsDemoSeeder extends Seeder
{
    /**
     * Seed sample student and interactive Storyline SCORM courses.
     */
    public function run(): void
    {
        // 1. Create a Test Student
        $student = User::updateOrCreate(
            ['email' => 'student@arabacademy.com'],
            [
                'name'      => 'أحمد محمد (طالب تجريبي)',
                'password'  => Hash::make('password'),
                'role'      => 'student',
                'is_active' => true,
            ]
        );

        // 2. Create Sample Storyline Courses
        $course1 = Course::updateOrCreate(
            ['slug' => 'modern-standard-arabic-level-1'],
            [
                'title'              => 'العربية الفصحى المعاصرة - المستوى الأول (Storyline)',
                'category'           => 'Modern Standard Arabic',
                'level'              => 'Beginner',
                'price'              => 149.00,
                'currency'           => 'USD',
                'duration_weeks'     => 8,
                'total_hours'        => 30,
                'thumbnail_url'      => null,
                'description'        => 'كورس تفاعلي مبني بتقنية Articulate Storyline لتعليم الحروف والكلمات والمحادثة الأساسية.',
                'status'             => 'published',
                'scorm_version'      => '1.2',
                'scorm_package_path' => 'courses/demo_storyline_1',
                'launch_path'        => 'story.html',
                'order'              => 1,
            ]
        );

        $course2 = Course::updateOrCreate(
            ['slug' => 'interactive-arabic-grammar'],
            [
                'title'              => 'قواعد النحو العربي التفاعلية (Interactive Storyline)',
                'category'           => 'Grammar',
                'level'              => 'Intermediate',
                'price'              => 199.00,
                'currency'           => 'USD',
                'duration_weeks'     => 10,
                'total_hours'        => 40,
                'thumbnail_url'      => null,
                'description'        => 'تدريبات وأنشطة تفاعلية في النحو والإعراب مع اختبارات فورية وتتبع الدرجات.',
                'status'             => 'published',
                'scorm_version'      => '1.2',
                'scorm_package_path' => 'courses/demo_storyline_1',
                'launch_path'        => 'story.html',
                'order'              => 2,
            ]
        );

        // 3. Enroll student in Course 1
        $enrollment1 = LmsEnrollment::updateOrCreate(
            ['user_id' => $student->id, 'course_id' => $course1->id],
            [
                'status'           => 'active',
                'progress_percent' => 35,
                'enrolled_at'      => now()->subDays(5),
                'expires_at'       => now()->addMonths(6),
            ]
        );

        // Create initial SCORM track for Course 1
        LmsScormTrack::updateOrCreate(
            ['user_id' => $student->id, 'course_id' => $course1->id],
            [
                'lesson_status'   => 'incomplete',
                'lesson_location' => 'الشريحة 3: التحيات والتعارف',
                'score_raw'       => 85.00,
                'score_min'       => 0.00,
                'score_max'       => 100.00,
                'suspend_data'    => 'v=1|slide=3|quiz_score=85|visited=1,2,3',
                'session_time'    => '00:15:30',
                'total_time'      => '01:45:00',
                'entry'           => 'resume',
            ]
        );

        // 4. Enroll student in Course 2 (Not yet started)
        LmsEnrollment::updateOrCreate(
            ['user_id' => $student->id, 'course_id' => $course2->id],
            [
                'status'           => 'active',
                'progress_percent' => 0,
                'enrolled_at'      => now()->subDays(1),
                'expires_at'       => now()->addMonths(6),
            ]
        );

        // 5. Ensure sample Storyline HTML content exists in storage
        $this->ensureSampleCourseFiles();
    }

    /**
     * Create a realistic, interactive Storyline HTML mock package in public storage.
     */
    protected function ensureSampleCourseFiles(): void
    {
        $packageDir = 'courses/demo_storyline_1';
        $storyHtmlPath = "{$packageDir}/story.html";

        if (Storage::disk('public')->exists($storyHtmlPath)) {
            return;
        }

        $htmlContent = <<<'HTML'
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Storyline Interactive Sample</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #fff;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .storyline-slide {
            background: rgba(30, 41, 59, 0.85);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            width: 100%;
            max-width: 720px;
            padding: 32px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.5);
            text-align: center;
        }
        h2 { font-size: 24px; color: #38bdf8; margin-bottom: 12px; }
        p { font-size: 16px; color: #cbd5e1; line-height: 1.6; margin-bottom: 24px; }
        .quiz-option {
            background: #334155;
            border: 1px solid #475569;
            color: #fff;
            padding: 14px 20px;
            margin: 10px 0;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s;
            display: block;
            width: 100%;
            font-size: 15px;
            text-align: right;
        }
        .quiz-option:hover { background: #0284c7; border-color: #38bdf8; }
        .nav-btn {
            background: #0284c7;
            color: #fff;
            border: none;
            padding: 12px 28px;
            border-radius: 12px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 20px;
        }
        .badge {
            display: inline-block;
            background: rgba(56, 189, 248, 0.2);
            color: #38bdf8;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>

<div class="storyline-slide" id="slide-container">
    <span class="badge" id="slide-badge">الشريحة 1 من 3</span>
    <h2 id="slide-title">مرحباً بك في الدرس التفاعلي</h2>
    <p id="slide-desc">هذا محتوى تفاعلي يحاكي Articulate Storyline يتخاطب مع SCORM 1.2 window.API في Laravel.</p>
    <div id="slide-content"></div>
    <button class="nav-btn" id="next-btn" onclick="nextSlide()">التالي ←</button>
</div>

<script>
    var currentSlide = 1;
    var totalSlides = 3;

    function getAPI() {
        return window.API || (window.parent && window.parent.API);
    }

    // Initialize SCORM on start
    window.addEventListener('load', function() {
        var api = getAPI();
        if (api) {
            api.LMSInitialize('');
            var lastLoc = api.LMSGetValue('cmi.core.lesson_location');
            if (lastLoc && lastLoc.includes('2')) currentSlide = 2;
            if (lastLoc && lastLoc.includes('3')) currentSlide = 3;
        }
        renderSlide();
    });

    function renderSlide() {
        var badge = document.getElementById('slide-badge');
        var title = document.getElementById('slide-title');
        var desc = document.getElementById('slide-desc');
        var content = document.getElementById('slide-content');
        var nextBtn = document.getElementById('next-btn');

        badge.innerText = 'الشريحة ' + currentSlide + ' من ' + totalSlides;

        if (currentSlide === 1) {
            title.innerText = 'الدرس الأول: التحيات والتعارف';
            desc.innerText = 'في اللغة العربية، نقول "السلام عليكم" وتكون الإجابة "وعليكم السلام ورحمة الله وبركاته".';
            content.innerHTML = '<div style="font-size: 48px; margin: 20px 0;">👋 السَّلَامُ عَلَيْكُمْ</div>';
            nextBtn.innerText = 'الشريحة التالية ←';
        } else if (currentSlide === 2) {
            title.innerText = 'سؤال تقييمي (Storyline Quiz)';
            desc.innerText = 'ما هو الرد الصحيح على تحية "أهلاً وسهلاً"؟';
            content.innerHTML = `
                <button class="quiz-option" onclick="answerQuiz(true)">أهلاً بك</button>
                <button class="quiz-option" onclick="answerQuiz(false)">مع السلامة</button>
                <button class="quiz-option" onclick="answerQuiz(false)">مساء النور</button>
            `;
            nextBtn.style.display = 'none';
        } else if (currentSlide === 3) {
            title.innerText = 'تهانينا! أكملت الدرس بنجاح 🎉';
            desc.innerText = 'تم تسجيل النتيجة وحفظ التقدم بنسبة 100% في قاعدة بيانات الأكاديمية.';
            content.innerHTML = '<div style="font-size: 48px; margin: 20px 0;">⭐ 100% ⭐</div>';
            nextBtn.innerText = 'إنهاء الكورس والعودة';
            nextBtn.style.display = 'inline-block';
            nextBtn.onclick = finishCourse;
        }

        var api = getAPI();
        if (api) {
            api.LMSSetValue('cmi.core.lesson_location', 'الشريحة ' + currentSlide);
            api.LMSSetValue('cmi.suspend_data', 'slide=' + currentSlide);
            api.LMSCommit('');
        }
    }

    function answerQuiz(isCorrect) {
        var api = getAPI();
        if (api) {
            api.LMSSetValue('cmi.core.score.raw', isCorrect ? '100' : '50');
            api.LMSSetValue('cmi.core.lesson_status', isCorrect ? 'passed' : 'incomplete');
            api.LMSCommit('');
        }
        alert(isCorrect ? 'إجابة صحيحة! أحسنت! (تم تسجيل 100%)' : 'إجابة خاطئة، حاول مرة أخرى.');
        currentSlide = 3;
        renderSlide();
    }

    function nextSlide() {
        if (currentSlide < totalSlides) {
            currentSlide++;
            renderSlide();
        }
    }

    function finishCourse() {
        var api = getAPI();
        if (api) {
            api.LMSSetValue('cmi.core.lesson_status', 'completed');
            api.LMSSetValue('cmi.core.score.raw', '100');
            api.LMSCommit('');
            api.LMSFinish('');
        }

        // Trigger exit to Flutter App or Parent Window
        try {
            if (window.parent && window.parent.exitScormPlayer) {
                window.parent.exitScormPlayer();
            } else if (window.parent) {
                window.parent.postMessage({ action: 'SCORM_Finish' }, '*');
            }
        } catch(e) {}
    }
</script>

</body>
</html>
HTML;

        Storage::disk('public')->put($storyHtmlPath, $htmlContent);
    }
}
