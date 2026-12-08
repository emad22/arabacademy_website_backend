<?php

namespace App\Http\Controllers\Api\Lms;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MoodleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class LmsAuthController extends Controller
{
    /**
     * Authenticate student credentials against Moodle (learn.arabacademy.com)
     * with transparent fallback to local accounts.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email'    => 'required|string',
            'password' => 'required|string',
        ]);

        $usernameOrEmail = trim($validated['email']);
        $password = $validated['password'];

        $moodleService = new MoodleService();
        $moodleAuth = null;

        // 1. Try Authenticating via Moodle Web Services API
        if (config('services.moodle.enabled', true)) {
            $moodleAuth = $moodleService->login($usernameOrEmail, $password);
        }

        // If Moodle verified credentials successfully
        if ($moodleAuth && !empty($moodleAuth['success']) && !empty($moodleAuth['token'])) {
            $moodleToken = $moodleAuth['token'];
            $siteInfo = $moodleService->getSiteInfo($moodleToken);

            $moodleEmail = !empty($siteInfo['email']) ? strtolower(trim($siteInfo['email'])) : strtolower($usernameOrEmail);
            $fullName = !empty($siteInfo['fullname']) ? $siteInfo['fullname'] : 'Moodle Student';
            $avatar = $siteInfo['userpictureurl'] ?? null;

            // Synchronize/Create local student account without overwriting existing staff/admin roles or passwords
            $user = User::where('email', $moodleEmail)->first();
            if ($user) {
                $user->update([
                    'name'   => $fullName,
                    'avatar' => $avatar,
                ]);
            } else {
                $user = User::create([
                    'name'      => $fullName,
                    'email'     => $moodleEmail,
                    'password'  => Hash::make($password),
                    'role'      => 'student',
                    'is_active' => true,
                    'avatar'    => $avatar,
                ]);
            }

            // Cache Moodle session for subsequent course API calls
            Cache::put("moodle_session_{$user->id}", [
                'token'   => $moodleToken,
                'userid'  => $siteInfo['userid'] ?? null,
                'synced'  => true,
            ], now()->addDays(7));

            $token = $user->createToken('student-lms-token', ['lms:student'])->plainTextToken;

            return response()->json([
                'status'  => 'success',
                'message' => 'تم تسجيل الدخول عبر Moodle بنجاح.',
                'token'   => $token,
                'source'  => 'moodle',
                'user'    => [
                    'id'     => $user->id,
                    'name'   => $user->name,
                    'email'  => $user->email,
                    'role'   => $user->role,
                    'avatar' => $user->avatar,
                ],
            ]);
        }

        // 2. Fallback: Authenticate against local database (for demo/seeded users)
        $email = strtolower($usernameOrEmail);
        $user  = User::where('email', $email)->first();

        if (!$user || !Hash::check($password, $user->password)) {
            return response()->json([
                'status'  => 'error',
                'message' => $moodleAuth['message'] ?? 'بيانات الدخول غير صحيحة.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'status'  => 'error',
                'message' => 'هذا الحساب غير نشط، يرجى مراجعة إدارة الأكاديمية.',
            ], 403);
        }

        $token = $user->createToken('student-lms-token', ['lms:student'])->plainTextToken;

        return response()->json([
            'status'  => 'success',
            'message' => 'تم تسجيل الدخول بنجاح.',
            'token'   => $token,
            'source'  => 'local',
            'user'    => [
                'id'     => $user->id,
                'name'   => $user->name,
                'email'  => $user->email,
                'role'   => $user->role,
                'avatar' => $user->avatar,
            ],
        ]);
    }

    /**
     * Register a new student account locally and issue an LMS Sanctum token.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'     => 'required|string|min:2|max:120',
            'email'    => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $email = strtolower(trim($validated['email']));

        $user = User::create([
            'name'      => trim($validated['name']),
            'email'     => $email,
            'password'  => Hash::make($validated['password']),
            'role'      => 'student',
            'is_active' => true,
        ]);

        if (method_exists($user, 'assignRole')) {
            try {
                $user->assignRole('student');
            } catch (\Throwable) {
                // Ignore if Spatie 'student' role is not seeded
            }
        }

        $token = $user->createToken('student-lms-token', ['lms:student'])->plainTextToken;

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'message' => 'Account created successfully.',
            'token'   => $token,
            'source'  => 'local',
            'user'    => [
                'id'     => $user->id,
                'name'   => $user->name,
                'email'  => $user->email,
                'role'   => $user->role,
                'avatar' => $user->avatar,
            ],
        ], 201);
    }

    /**
     * Get current authenticated student details.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'status' => 'success',
            'user'   => [
                'id'     => $user->id,
                'name'   => $user->name,
                'email'  => $user->email,
                'role'   => $user->role,
                'avatar' => $user->avatar,
            ],
        ]);
    }
}
