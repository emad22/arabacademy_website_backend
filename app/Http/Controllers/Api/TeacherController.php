<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Teacher;
use App\Services\AppointmentPlus\AppointmentPlusClient;
use App\Services\AppointmentPlus\StaffSyncService;
use App\Services\Calendar\CalendarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class TeacherController extends Controller
{
    public function __construct(
        private CalendarService $calendarService,
        private AppointmentPlusClient $apClient,
    ) {
    }

    /**
     * List all teachers with optional search and status filtering.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth('sanctum')->user();
            $isAdmin = $user && method_exists($user, 'isAdmin') && $user->isAdmin();

            $query = Teacher::query();

            // Status filter (defaults to all or specific status if given)
            if ($request->has('status') && $request->filled('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            // Search by name, email, or screen name
            if ($request->filled('search')) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                      ->orWhere('last_name', 'like', "%{$search}%")
                      ->orWhere('screen_name', 'like', "%{$search}%")
                      ->orWhere('display_name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('appointment_plus_employee_id', 'like', "%{$search}%");
                });
            }

            $teachers = $query
                ->orderByRaw("COALESCE(NULLIF(display_name, ''), CONCAT_WS(' ', first_name, middle_name, last_name))")
                ->get()
                ->map(fn (Teacher $t) => $isAdmin 
                    ? $this->calendarService->formatTeacher($t) 
                    : $this->calendarService->formatTeacherPublic($t));

            return response()->json([
                'success' => true,
                'data'    => $teachers,
                'meta'    => [
                    'count' => $teachers->count(),
                ],
            ]);

        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Failed to load teachers.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Create a new teacher in database.
     */
    public function store(Request $request): JsonResponse
    {
        // Validate input directly so Laravel returns a standard 422 with field errors
        $validated = $request->validate([
            'first_name'   => ['required', 'string', 'max:100'],
            'middle_name'  => ['nullable', 'string', 'max:100'],
            'last_name'    => ['required', 'string', 'max:100'],
            'screen_name'  => ['nullable', 'string', 'max:100'],
            'email'        => ['nullable', 'email', 'max:150'],
            'cell_phone'   => ['nullable', 'string', 'max:50'],
            'work_phone'   => ['nullable', 'string', 'max:50'],
            'user_group'   => ['nullable', 'string', 'max:100'],
            'status'       => ['nullable', 'in:Active,Inactive'],
            'schedule'     => ['nullable', 'array'],
        ]);

        try {
            $screen = !empty($validated['screen_name'])
                ? $validated['screen_name']
                : trim("{$validated['first_name']} {$validated['last_name']}");

            $cId = $this->apClient->getDefaultCId();

            $teacher = new Teacher();
            // Do NOT generate a temporary fake ID (e.g. 90000+).
            // Leave null until AppointmentPlus returns the authoritative employee_id.
            $teacher->appointment_plus_employee_id = null;
            $teacher->appointment_plus_c_id = $cId;
            $teacher->first_name = $validated['first_name'];
            $teacher->middle_name = $validated['middle_name'] ?? null;
            $teacher->last_name = $validated['last_name'];
            $teacher->screen_name = $screen;
            $teacher->display_name = $screen;
            $teacher->email = $validated['email'] ?? null;
            $teacher->cell_phone = $validated['cell_phone'] ?? null;
            $teacher->work_phone = $validated['work_phone'] ?? null;
            $teacher->user_group = $validated['user_group'] ?? 'Location User';
            $teacher->status = $validated['status'] ?? 'Active';
            $teacher->sort_order = 0;

            $weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
            $rawData = [
                'employee_id' => null,
                'c_id'        => $cId,
                'first_name'  => $teacher->first_name,
                'last_name'   => $teacher->last_name,
                'screen_name' => $teacher->screen_name,
                'email'       => $teacher->email,
                'status'      => $teacher->status,
                'user_group'  => $teacher->user_group,
            ];

            foreach ($weekdays as $day) {
                $daySched = $validated['schedule'][$day] ?? null;
                $isOff = $daySched ? !empty($daySched['is_off']) : ($day === 'Friday' || $day === 'Saturday');
                $startMins = 540; // 09:00
                $endMins = 1020;  // 17:00
                if (!empty($daySched['start_time']) && str_contains($daySched['start_time'], ':')) {
                    [$h, $m] = explode(':', $daySched['start_time']);
                    $startMins = ((int)$h) * 60 + ((int)$m);
                }
                if (!empty($daySched['end_time']) && str_contains($daySched['end_time'], ':')) {
                    [$h, $m] = explode(':', $daySched['end_time']);
                    $endMins = ((int)$h) * 60 + ((int)$m);
                }

                $rawData["off_{$day}"] = $isOff ? 'on' : '';
                $rawData["first_appt_time_{$day}"] = $isOff ? '' : (string)$startMins;
                $rawData["last_appt_time_{$day}"] = $isOff ? '' : (string)$endMins;
            }

            $teacher->raw_data = $rawData;
            $teacher->save();

            // Also persist in teacher_schedules table if table exists
            if (\Illuminate\Support\Facades\Schema::hasTable('teacher_schedules')) {
                foreach ($weekdays as $day) {
                    $isOff = ($rawData["off_{$day}"] ?? '') === 'on';
                    $first = !empty($rawData["first_appt_time_{$day}"]) ? (int)$rawData["first_appt_time_{$day}"] : 0;
                    $last = !empty($rawData["last_appt_time_{$day}"]) ? (int)$rawData["last_appt_time_{$day}"] : 1440;
                    \App\Models\TeacherSchedule::updateOrCreate(
                        ['teacher_id' => $teacher->id, 'day_of_week' => $day],
                        [
                            'is_off' => $isOff,
                            'first_appt_minutes' => $first,
                            'last_appt_minutes' => $last,
                            'start_time' => sprintf('%02d:%02d', intdiv($first, 60), $first % 60),
                            'end_time' => sprintf('%02d:%02d', intdiv($last, 60), $last % 60),
                        ]
                    );
                }
            }

            // ---------------------------------------------------------------
            // Push to AppointmentPlus (non-blocking — local record already saved)
            // ---------------------------------------------------------------
            $apWarning = null;
            try {
                $apPayload = [
                    'first_name'  => $teacher->first_name,
                    'last_name'   => $teacher->last_name,
                    'screen_name' => $teacher->screen_name,
                    'email'       => $teacher->email ?? '',
                    'cell_phone'  => $teacher->cell_phone ?? '',
                    'work_phone'  => $teacher->work_phone ?? '',
                    'user_group'  => $teacher->user_group ?? 'Location User',
                    'status'      => $teacher->status ?? 'Active',
                ];

                // Include schedule fields in AP payload
                foreach ($weekdays as $day) {
                    $apPayload["off_{$day}"]              = $rawData["off_{$day}"] ?? '';
                    $apPayload["first_appt_time_{$day}"]  = $rawData["first_appt_time_{$day}"] ?? '';
                    $apPayload["last_appt_time_{$day}"]   = $rawData["last_appt_time_{$day}"] ?? '';
                }

                $apEmployeeId = $this->apClient->addStaff($apPayload);

                if ($apEmployeeId) {
                    // Update local record with the real AP employee_id
                    $rawData['employee_id'] = $apEmployeeId;
                    $teacher->appointment_plus_employee_id = $apEmployeeId;
                    $teacher->raw_data = $rawData;
                    $teacher->save();
                }
            } catch (Throwable $apEx) {
                // Log but don't fail — teacher is already in local DB
                report($apEx);
                $apWarning = 'Teacher saved locally. AppointmentPlus sync pending: ' . $apEx->getMessage();
            }

            $responseData = [
                'success' => true,
                'message' => $apWarning ? 'Teacher created (local only — AP sync pending).' : 'Teacher created and synced to AppointmentPlus.',
                'data'    => $this->calendarService->formatTeacher($teacher),
            ];
            if ($apWarning) {
                $responseData['warning'] = $apWarning;
            }

            return response()->json($responseData, 201);

        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create teacher.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Get single teacher by ID with appointments summary.
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $teacher = Teacher::where('id', $id)
                ->orWhere('appointment_plus_employee_id', $id)
                ->firstOrFail();

            $user = auth('sanctum')->user();
            $isAdmin = $user && method_exists($user, 'isAdmin') && $user->isAdmin();

            $formatted = $isAdmin 
                ? $this->calendarService->formatTeacher($teacher)
                : $this->calendarService->formatTeacherPublic($teacher);

            // Fetch upcoming appointments
            $today = now()->format('Y-m-d');
            $upcomingQuery = Appointment::where('teacher_id', $teacher->id)
                ->where('appointment_date', '>=', $today)
                ->whereNotIn('status', ['CANCELLED', 'CANCELED', 'NO_SHOW'])
                ->orderBy('appointment_date')
                ->orderBy('start_time')
                ->take(10);

            $upcomingAppts = $upcomingQuery->get();

            if (!$isAdmin) {
                // Redact student PII for public requests
                $upcomingAppts = $upcomingAppts->map(function ($appt) {
                    return [
                        'id'               => $appt->id,
                        'appointment_date' => $appt->appointment_date,
                        'start_time'       => $appt->start_time,
                        'end_time'         => $appt->end_time,
                        'duration_minutes' => $appt->duration_minutes,
                        'status'           => $appt->status,
                        'is_booked'        => true,
                    ];
                });
            }

            $totalAppts = Appointment::where('teacher_id', $teacher->id)->count();

            return response()->json([
                'success' => true,
                'data'    => array_merge($formatted, [
                    'upcoming_appointments' => $upcomingAppts,
                    'total_appointments_count' => $totalAppts,
                ]),
            ]);

        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Teacher not found.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 404);
        }
    }

    /**
     * Update teacher profile information.
     */
    public function update(Request $request, int|string $id): JsonResponse
    {
        $teacher = Teacher::where('id', $id)
            ->orWhere('appointment_plus_employee_id', $id)
            ->firstOrFail();

        // Validate directly so Laravel returns a standard 422 with field errors
        $validated = $request->validate([
            'first_name'   => ['nullable', 'string', 'max:100'],
            'middle_name'  => ['nullable', 'string', 'max:100'],
            'last_name'    => ['nullable', 'string', 'max:100'],
            'screen_name'  => ['nullable', 'string', 'max:100'],
            'display_name' => ['nullable', 'string', 'max:150'],
            'email'        => ['nullable', 'email', 'max:150'],
            'cell_phone'   => ['nullable', 'string', 'max:50'],
            'work_phone'   => ['nullable', 'string', 'max:50'],
            'status'       => ['nullable', 'in:Active,Inactive'],
            'bio'          => ['nullable', 'string', 'max:2000'],
            'notes'        => ['nullable', 'string', 'max:2000'],

            // CMS Teacher Profile fields
            'photo'           => ['nullable', 'string', 'max:500'],
            'bio_en'          => ['nullable', 'string', 'max:3000'],
            'bio_ar'          => ['nullable', 'string', 'max:3000'],
            'specialties'     => ['nullable', 'array'],
            'languages'       => ['nullable', 'array'],
            'intro_video_url' => ['nullable', 'string', 'max:500'],
            'is_public'       => ['nullable', 'boolean'],
            'public_order'    => ['nullable', 'integer'],
            'rating_avg'      => ['nullable', 'numeric', 'min:0', 'max:5'],
            'rating_count'    => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $profileFields = array_intersect_key($validated, array_flip([
                'photo', 'bio_en', 'bio_ar', 'specialties', 'languages', 
                'intro_video_url', 'is_public', 'public_order', 'rating_avg', 'rating_count'
            ]));

            if (!empty($profileFields) || $request->has('profile')) {
                $pData = !empty($profileFields) ? $profileFields : (array) $request->input('profile', []);
                \App\Models\TeacherProfile::updateOrCreate(
                    ['teacher_id' => $teacher->id],
                    $pData
                );
            }

            $teacher->fill(array_diff_key($validated, $profileFields));

            // Also update raw_data to maintain consistency
            $rawData = $teacher->raw_data ?? [];
            foreach ($validated as $key => $val) {
                if (!isset($profileFields[$key])) {
                    $rawData[$key] = $val;
                }
            }
            $teacher->raw_data = $rawData;

            $teacher->save();

            $apWarning = null;
            // Push update to AppointmentPlus if employee_id exists
            if (!empty($teacher->appointment_plus_employee_id)) {
                try {
                    $apUpdateData = [];
                    // Using array_key_exists so empty strings / clearing fields are not ignored
                    foreach (['first_name', 'last_name', 'screen_name', 'email', 'cell_phone', 'work_phone', 'status'] as $field) {
                        if (array_key_exists($field, $validated)) {
                            $apUpdateData[$field] = $validated[$field] ?? '';
                        }
                    }

                    if (!empty($apUpdateData)) {
                        $this->apClient->updateStaff($teacher->appointment_plus_employee_id, $apUpdateData);
                    }
                } catch (\Throwable $apEx) {
                    report($apEx);
                    $apWarning = 'Saved locally, but failed to sync changes to AppointmentPlus: ' . $apEx->getMessage();
                }
            }

            $response = [
                'success' => true,
                'message' => $apWarning ? 'Teacher updated locally (AP sync pending).' : 'Teacher updated successfully.',
                'data'    => $this->calendarService->formatTeacher($teacher),
            ];
            if ($apWarning) {
                $response['warning'] = $apWarning;
            }

            return response()->json($response);

        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update teacher.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Update teacher weekly working hours.
     */
    public function updateWorkingHours(Request $request, int|string $id): JsonResponse
    {
        try {
            $teacher = Teacher::where('id', $id)
                ->orWhere('appointment_plus_employee_id', $id)
                ->firstOrFail();

            $validated = $request->validate([
                'schedule' => ['required', 'array'],
                'schedule.*.is_off' => ['required', 'boolean'],
                'schedule.*.start_time' => ['nullable', 'string'],
                'schedule.*.end_time' => ['nullable', 'string'],
            ]);

            $rawData = $teacher->raw_data ?? [];
            $weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

            foreach ($validated['schedule'] as $day => $daySched) {
                $dayName = ucfirst(strtolower($day));
                if (!in_array($dayName, $weekdays, true)) {
                    continue;
                }

                $isOff = !empty($daySched['is_off']);
                $rawData["off_{$dayName}"] = $isOff ? 'on' : '';

                if ($isOff) {
                    $rawData["first_appt_time_{$dayName}"] = '';
                    $rawData["last_appt_time_{$dayName}"] = '';
                } else {
                    $startMins = 0;
                    if (!empty($daySched['start_time'])) {
                        if (str_contains($daySched['start_time'], ':')) {
                            [$h, $m] = explode(':', $daySched['start_time']);
                            $startMins = ((int)$h) * 60 + ((int)$m);
                        } else {
                            $startMins = (int) $daySched['start_time'];
                        }
                    }

                    $endMins = 1440;
                    if (!empty($daySched['end_time'])) {
                        if (str_contains($daySched['end_time'], ':')) {
                            [$h, $m] = explode(':', $daySched['end_time']);
                            $endMins = ((int)$h) * 60 + ((int)$m);
                        } else {
                            $endMins = (int) $daySched['end_time'];
                        }
                    }

                    $rawData["first_appt_time_{$dayName}"] = (string) $startMins;
                    $rawData["last_appt_time_{$dayName}"] = (string) $endMins;
                }
            }

            $teacher->raw_data = $rawData;
            $teacher->save();

            return response()->json([
                'success' => true,
                'message' => 'Teacher working hours updated successfully.',
                'data'    => $this->calendarService->formatTeacher($teacher),
            ]);

        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update working hours: ' . $e->getMessage(),
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 422);
        }
    }

    /**
     * Trigger sync from AppointmentPlus.
     */
    public function sync(StaffSyncService $syncService): JsonResponse
    {
        try {
            $summary = $syncService->sync();
            return response()->json([
                'success' => true,
                'message' => 'Staff synced successfully from AppointmentPlus.',
                'data'    => $summary,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sync failed: ' . $e->getMessage(),
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
