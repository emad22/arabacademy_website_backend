<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MoodleService
{
    protected string $baseUrl;
    protected string $serviceName;
    protected ?string $adminToken;

    public function __construct()
    {
        $this->baseUrl     = rtrim(config('services.moodle.url', 'https://learn.arabacademy.com'), '/');
        $this->serviceName = config('services.moodle.service', 'moodle_mobile_app');
        $this->adminToken  = config('services.moodle.token');
    }

    /**
     * Authenticate student credentials against Moodle and retrieve their wstoken.
     */
    public function login(string $username, string $password): array
    {
        $url = "{$this->baseUrl}/login/token.php";

        try {
            $response = Http::asForm()
                ->withoutVerifying()
                ->timeout(15)
                ->post($url, [
                    'username' => $username,
                    'password' => $password,
                    'service'  => $this->serviceName,
                ]);

            if ($response->failed()) {
                return [
                    'success' => false,
                    'message' => 'فشل الاتصال بسيرفر Moodle (' . $response->status() . ')',
                ];
            }

            $data = $response->json();

            if (!empty($data['token'])) {
                return [
                    'success'      => true,
                    'token'        => $data['token'],
                    'private_token'=> $data['privatetoken'] ?? null,
                ];
            }

            return [
                'success' => false,
                'message' => $data['error'] ?? 'اسم المستخدم أو كلمة المرور غير صحيحة على Moodle.',
            ];
        } catch (\Exception $e) {
            Log::error('Moodle Login Exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'خطأ أثناء الاتصال بـ Moodle: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Call any Moodle Web Service function using either a user token or the admin token.
     */
    public function call(string $function, array $params = [], ?string $token = null): array
    {
        $wsToken = $token ?: $this->adminToken;

        if (!$wsToken) {
            return [
                'success' => false,
                'error'   => 'Missing Moodle Web Service token',
            ];
        }

        $url = "{$this->baseUrl}/webservice/rest/server.php";

        $payload = array_merge($params, [
            'wstoken'            => $wsToken,
            'wsfunction'         => $function,
            'moodlewsrestformat' => 'json',
        ]);

        try {
            $response = Http::asForm()
                ->withoutVerifying()
                ->timeout(20)
                ->post($url, $payload);

            if ($response->failed()) {
                Log::warning("Moodle WS Failed [{$function}]: " . $response->body());
                return [];
            }

            $data = $response->json();

            if (is_array($data) && isset($data['exception'])) {
                Log::warning("Moodle WS Exception [{$function}]: " . ($data['message'] ?? ''));
                return [];
            }

            return is_array($data) ? $data : [];
        } catch (\Exception $e) {
            Log::error("Moodle WS Error [{$function}]: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get student info (userid, fullname, email, picture) from Moodle.
     */
    public function getSiteInfo(string $token): ?array
    {
        $data = $this->call('core_webservice_get_site_info', [], $token);
        return !empty($data['userid']) ? $data : null;
    }

    /**
     * Get list of courses enrolled by the student in Moodle.
     */
    public function getUserCourses(string $token, int $userId): array
    {
        return $this->call('core_enrol_get_users_courses', [
            'userid' => $userId,
        ], $token);
    }

    /**
     * Get full course sections & SCORM activities.
     */
    public function getCourseContents(string $token, int $courseId): array
    {
        return $this->call('core_course_get_contents', [
            'courseid' => $courseId,
        ], $token);
    }

    /**
     * Get SCORM modules for a course.
     */
    public function getScormsByCourse(string $token, int $courseId): array
    {
        $data = $this->call('mod_scorm_get_scorms_by_courses', [
            'courseids' => [$courseId],
        ], $token);

        return $data['scorms'] ?? [];
    }

    /**
     * Build auto-login direct launch URL for a Moodle SCORM course.
     */
    public function buildLaunchUrl(string $token, int $courseId, ?int $cmid = null): string
    {
        // Try finding direct SCORM activity module inside this course
        if (!$cmid) {
            try {
                $scorms = $this->getScormsByCourse($token, $courseId);
                if (!empty($scorms) && isset($scorms[0]['coursemodule'])) {
                    $cmid = (int) $scorms[0]['coursemodule'];
                }
            } catch (\Exception $e) {}
        }

        $targetUrl = $cmid
            ? "{$this->baseUrl}/mod/scorm/view.php?id={$cmid}"
            : "{$this->baseUrl}/course/view.php?id={$courseId}";

        return $targetUrl;
    }
}
