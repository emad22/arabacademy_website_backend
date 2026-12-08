<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Models\Course;
use App\Models\User;
use App\Models\Lms\LmsScormTrack;

class LmsPlayerController extends Controller
{
    /**
     * Authenticate token and render the unified SCORM Player.
     */
    public function showPlayer(Request $request, $courseId)
    {
        $token = $request->query('token');

        if (!$token) {
            return response()->view('errors.403', [
                'message' => 'رمز الدخول مفقود (Missing Launch Token)'
            ], 403);
        }

        $sessionData = Cache::pull("lms_launch_token:{$token}");

        if (!$sessionData || (int)$sessionData['course_id'] !== (int)$courseId) {
            return response('<h3>عذراً، انتهت صلاحية جلسة التشغيل المؤقتة (Expired Token). يرجى فتح الكورس مرة أخرى من التطبيق أو الموقع.</h3>', 403);
        }

        $user = User::find($sessionData['user_id']);
        $course = Course::findOrFail($courseId);

        if (!$user) {
            return response('المستخدم غير موجود', 404);
        }

        // Fetch or initialize SCORM tracking state
        $track = LmsScormTrack::firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            [
                'lesson_status'   => 'not attempted',
                'lesson_location' => '',
                'score_raw'       => null,
                'suspend_data'    => '',
                'session_time'    => '00:00:00',
                'total_time'      => '00:00:00',
            ]
        );

        $initialCmiData = [
            'cmi.core.student_id'      => (string) $user->id,
            'cmi.core.student_name'    => $user->name,
            'cmi.core.lesson_status'   => $track->lesson_status ?: 'not attempted',
            'cmi.core.lesson_location' => $track->lesson_location ?: '',
            'cmi.core.score.raw'       => $track->score_raw !== null ? (string)$track->score_raw : '',
            'cmi.suspend_data'         => $track->suspend_data ?: '',
            'cmi.core.entry'           => $track->lesson_status === 'not attempted' ? 'ab-initio' : 'resume',
            'cmi.core.credit'          => 'credit',
            'cmi.core.lesson_mode'     => 'normal',
        ];

        // Merge any extended CMI data saved previously
        if (!empty($track->cmi_data) && is_array($track->cmi_data)) {
            $initialCmiData = array_merge($initialCmiData, $track->cmi_data);
        }

        // Determine the SCORM entry file URL
        $launchPath = $course->launch_path ?: 'index.html';
        $packageFolder = $course->scorm_package_path ?: "courses/{$course->id}";
        $launchUrl = url("storage/{$packageFolder}/{$launchPath}");

        // Issue a short-lived bearer token for the player's ajax calls if user doesn't have one
        $apiToken = $user->createToken('scorm_player_session', ['lms:track'], now()->addHours(4))->plainTextToken;

        return view('lms.player', [
            'course'          => $course,
            'user'            => $user,
            'launchUrl'       => $launchUrl,
            'initialCmiData'  => $initialCmiData,
            'apiToken'        => $apiToken,
        ]);
    }
}
