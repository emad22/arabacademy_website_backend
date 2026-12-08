<?php

namespace App\Http\Controllers\Api\Lms;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use App\Models\Course;
use App\Models\Lms\LmsEnrollment;
use App\Models\Lms\LmsScormTrack;

class LmsScormController extends Controller
{
    /**
     * Generate secure One-Time Launch Token for Storyline SCORM Player.
     * Token is valid for 60 seconds and single use.
     */
    public function launch(Request $request, $courseId)
    {
        $user = $request->user();

        // 1. If student is authenticated via Moodle, use their own session token (never leak global admin token)
        $moodleSession = Cache::get("moodle_session_{$user->id}");
        $moodleToken = $moodleSession['token'] ?? null;

        if ($moodleToken) {
            $moodleService = new \App\Services\MoodleService();
            $launchUrl = $moodleService->buildLaunchUrl($moodleToken, (int)$courseId);

            return response()->json([
                'status'     => 'success',
                'course_id'  => (int)$courseId,
                'title'      => 'كورس Moodle التفاعلي',
                'launch_url' => $launchUrl,
                'expires_in' => 3600,
            ]);
        }

        // 1.1 If this is a Moodle course ID (not in local database)
        $course = Course::find($courseId);
        if (!$course) {
            $moodleBaseUrl = rtrim(config('services.moodle.url', 'https://learn.arabacademy.com'), '/');
            return response()->json([
                'status'     => 'success',
                'course_id'  => (int)$courseId,
                'title'      => 'كورس Moodle التفاعلي',
                'launch_url' => "{$moodleBaseUrl}/course/view.php?id={$courseId}",
                'token'      => 'moodle_direct',
                'expires_in' => 3600,
            ]);
        }

        // Verify active enrollment
        $enrollment = LmsEnrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->first();

        if (!$enrollment) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You are not enrolled in this course.',
            ], 403);
        }

        if ($enrollment->isExpired()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Your enrollment for this course has expired.',
            ], 403);
        }

        // Generate one-time secure launch token
        $token = 'scorm_' . Str::random(48);
        $cachePayload = [
            'user_id'   => $user->id,
            'course_id' => $course->id,
            'created_at'=> now()->toIso8601String(),
        ];

        Cache::put("lms_launch_token:{$token}", $cachePayload, now()->addSeconds(60));

        $playerBaseUrl = config('app.url') . "/lms/player/{$course->id}";
        $launchUrl = "{$playerBaseUrl}?token={$token}";

        return response()->json([
            'status'     => 'success',
            'course_id'  => $course->id,
            'title'      => $course->title,
            'launch_url' => $launchUrl,
            'token'      => $token,
            'expires_in' => 60, // seconds
        ]);
    }

    /**
     * Retrieve current student SCORM tracking state (Resume / CMI).
     */
    public function getTrack(Request $request, $courseId)
    {
        $user = $request->user();

        $enrollment = LmsEnrollment::where('user_id', $user->id)
            ->where('course_id', $courseId)
            ->first();

        if (!$enrollment || $enrollment->isExpired()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You do not have an active enrollment for this course.',
            ], 403);
        }

        $track = LmsScormTrack::firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $courseId],
            [
                'lesson_status'   => 'not attempted',
                'lesson_location' => '',
                'score_raw'       => null,
                'suspend_data'    => '',
                'session_time'    => '00:00:00',
                'total_time'      => '00:00:00',
                'entry'           => 'ab-initio',
            ]
        );

        return response()->json([
            'status' => 'success',
            'track'  => [
                'course_id'       => $track->course_id,
                'lesson_status'   => $track->lesson_status,
                'lesson_location' => $track->lesson_location ?? '',
                'score_raw'       => $track->score_raw,
                'score_min'       => $track->score_min,
                'score_max'       => $track->score_max,
                'suspend_data'    => $track->suspend_data ?? '',
                'session_time'    => $track->session_time,
                'total_time'      => $track->total_time,
                'entry'           => $track->lesson_status === 'not attempted' ? 'ab-initio' : 'resume',
                'cmi_data'        => $track->cmi_data ?? [],
                'updated_at'      => $track->updated_at ? $track->updated_at->toIso8601String() : null,
            ]
        ]);
    }

    /**
     * Save SCORM tracking data sent from Storyline Player (LMSCommit / Auto-save).
     */
    public function saveTrack(Request $request, $courseId)
    {
        $user = $request->user();

        $enrollment = LmsEnrollment::where('user_id', $user->id)
            ->where('course_id', $courseId)
            ->first();

        if (!$enrollment || $enrollment->isExpired()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You do not have an active enrollment for this course.',
            ], 403);
        }

        $validated = $request->validate([
            'lesson_status'   => 'nullable|string|in:not attempted,incomplete,completed,passed,failed',
            'lesson_location' => 'nullable|string|max:255',
            'score_raw'       => 'nullable|numeric|min:0|max:100',
            'score_min'       => 'nullable|numeric',
            'score_max'       => 'nullable|numeric',
            'suspend_data'    => 'nullable|string',
            'session_time'    => 'nullable|string|max:50',
            'total_time'      => 'nullable|string|max:50',
            'cmi_data'        => 'nullable|array',
        ]);

        $track = LmsScormTrack::firstOrNew([
            'user_id'   => $user->id,
            'course_id' => $courseId,
        ]);

        if (isset($validated['lesson_status'])) {
            $track->lesson_status = $validated['lesson_status'];
        }
        if (isset($validated['lesson_location'])) {
            $track->lesson_location = $validated['lesson_location'];
        }
        if (array_key_exists('score_raw', $validated)) {
            $track->score_raw = $validated['score_raw'];
        }
        if (array_key_exists('score_min', $validated)) {
            $track->score_min = $validated['score_min'];
        }
        if (array_key_exists('score_max', $validated)) {
            $track->score_max = $validated['score_max'];
        }
        if (isset($validated['suspend_data'])) {
            $track->suspend_data = $validated['suspend_data'];
        }
        if (isset($validated['session_time'])) {
            $track->session_time = $validated['session_time'];
        }
        if (isset($validated['total_time'])) {
            $track->total_time = $validated['total_time'];
        }
        if (isset($validated['cmi_data'])) {
            $track->cmi_data = array_merge($track->cmi_data ?? [], $validated['cmi_data']);
        }

        $track->entry = 'resume';
        $track->save();

        // Synchronize with LmsEnrollment progress
        $enrollment = LmsEnrollment::where('user_id', $user->id)
            ->where('course_id', $courseId)
            ->first();

        if ($enrollment) {
            if (in_array($track->lesson_status, ['completed', 'passed'])) {
                $enrollment->status = 'completed';
                $enrollment->progress_percent = 100;
                if (!$enrollment->completed_at) {
                    $enrollment->completed_at = now();
                }
            } elseif ($track->lesson_status === 'incomplete' && $enrollment->progress_percent < 50) {
                // If started and made progress, advance progress indicator
                $enrollment->progress_percent = max($enrollment->progress_percent, 25);
            }
            $enrollment->save();
        }

        return response()->json([
            'status'           => 'success',
            'message'          => 'Progress saved successfully.',
            'lesson_status'    => $track->lesson_status,
            'progress_percent' => $enrollment ? $enrollment->progress_percent : 0,
            'updated_at'       => $track->updated_at->toIso8601String(),
        ]);
    }
}
