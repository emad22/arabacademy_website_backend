<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Services\AppointmentPlus\AppointmentPlusClient;
use App\Services\Calendar\CalendarService;
use App\Services\Calendar\LiveCalendarService;
use App\Services\Calendar\UnifiedCalendarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class CalendarController extends Controller
{
    public function __construct(
        private CalendarService        $calendarService,
        private UnifiedCalendarService $unifiedCalendarService,
        private LiveCalendarService    $liveCalendarService,
        private AppointmentPlusClient  $apClient,
    ) {
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/calendar/teachers
    // -------------------------------------------------------------------------

    /**
     * Return all active teachers.
     * Reads from local DB (synced via Artisan cron).
     * Teachers change rarely — no need for live AP call on every page load.
     */
    public function teachers(Request $request): JsonResponse
    {
        try {
            $user = auth('sanctum')->user();
            $isAdmin = $user && (
                $user->hasAnyRole(['super_admin', 'admin', 'editor'])
                || in_array($user->role, ['super_admin', 'admin', 'editor'], true)
            );

            $teachers = Teacher::query()
                ->where('status', 'Active')
                ->orderByRaw("COALESCE(NULLIF(display_name, ''), CONCAT_WS(' ', first_name, middle_name, last_name))")
                ->get();

            $data = $teachers
                ->map(fn (Teacher $t) => $isAdmin
                    ? $this->calendarService->formatTeacher($t)
                    : $this->calendarService->formatTeacherPublic($t))
                ->values()
                ->all();

            return response()->json([
                'success' => true,
                'data'    => $data,
                'meta'    => [
                    'source' => 'local_cache',
                    'count'  => count($data),
                ],
            ]);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load calendar teachers.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/calendar
    //
    // Query params:
    //   ?start_date=2026-10-01
    //   &end_date=2026-10-07
    //   &teacher_id=7        (optional)
    // -------------------------------------------------------------------------

    /**
     * Unified calendar endpoint — serves from local DB for speed.
     * Non-admin public visitors receive sanitized data with masked student PII.
     * Authenticated admins receive full details.
     */
    public function calendar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],
            'teacher_id' => [
                'nullable',
                'integer',
                'exists:teachers,id',
            ],
        ]);

        try {
            // Cap date range to 31 days to prevent memory exhaustion
            $start = \Carbon\Carbon::parse($validated['start_date']);
            $end   = \Carbon\Carbon::parse($validated['end_date']);
            if ($start->diffInDays($end) > 31) {
                return response()->json([
                    'success' => false,
                    'message' => 'Date range cannot exceed 31 days.',
                ], 422);
            }

            // Public vs Admin privacy separation
            $user = auth('sanctum')->user();
            $isAdmin = $user && (
                $user->hasAnyRole(['super_admin', 'admin', 'editor'])
                || in_array($user->role, ['super_admin', 'admin', 'editor'], true)
            );
            $includeCancelled = $request->boolean('include_cancelled', false) || $isAdmin;

            $result = $this->unifiedCalendarService->getCalendar(
                startDate:        $validated['start_date'],
                endDate:          $validated['end_date'],
                teacherId:        $validated['teacher_id'] ?? null,
                includePrivate:   $isAdmin,
                includeCancelled: $includeCancelled
            );

            return response()->json([
                'success' => true,
                'data'    => $result['data'],
                'meta'    => $result['meta'],
            ]);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load calendar.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/calendar/slots
    //
    // Query params:
    //   ?teacher_id=7
    //   &date=2026-10-05
    // -------------------------------------------------------------------------

    /**
     * Return live available slots for a specific teacher on a specific date.
     * Fetches directly from AppointmentPlus GetOpenSlots.
     * Falls back to local DB if AP is unreachable.
     */
    public function slots(Request $request): JsonResponse
    {
        // validate() outside try/catch — ValidationException returns 422 correctly
        $validated = $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'date'       => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $teacher = Teacher::findOrFail($validated['teacher_id']);
        $date    = $validated['date'];

        try {

            $apEmployeeId = $teacher->appointment_plus_employee_id;
            $apCId        = $teacher->appointment_plus_c_id;

            $slots  = [];
            $source = 'appointment_plus_live';

            // ---- Try AP live ------------------------------------------------
            try {
                $response = $this->apClient->getOpenSlots(
                    startDate:  $date,
                    numDays:    1,
                    locationId: $apCId,
                    employeeId: $apEmployeeId,
                );

                $rawSlots = $response['data'] ?? [];

                foreach ($rawSlots as $slot) {
                    // start_time from AP is minutes-past-midnight
                    $startMins = (int) ($slot['start_time'] ?? 0);
                    $h = intdiv($startMins, 60);
                    $m = $startMins % 60;

                    // AP date may be compact "20261005" → normalise to "2026-10-05"
                    $rawDate = (string) ($slot['date'] ?? $date);
                    if (preg_match('/^\d{8}$/', $rawDate)) {
                        $rawDate = substr($rawDate, 0, 4) . '-' . substr($rawDate, 4, 2) . '-' . substr($rawDate, 6, 2);
                    }

                    $slots[] = [
                        'date'        => $rawDate,
                        'start_time'  => sprintf('%02d:%02d:00', $h, $m),
                        'start_label' => sprintf('%02d:%02d', $h, $m),
                        'employee_id' => $slot['employee_id'] ?? $apEmployeeId,
                        'service_id'  => $slot['service_id']  ?? null,
                        'location_id' => $slot['location_id'] ?? $apCId,
                    ];
                }

            } catch (Throwable $apError) {
                Log::warning('[CalendarController@slots] AP live failed – fallback to local DB.', [
                    'error' => $apError->getMessage(),
                ]);

                // ---- Fallback: local DB -------------------------------------
                $dbSlots = \App\Models\AvailableSlot::query()
                    ->where('teacher_id', $teacher->id)
                    ->where('slot_date', $date)
                    ->orderBy('start_minutes')
                    ->get();

                foreach ($dbSlots as $slot) {
                    $slots[] = [
                        'date'        => $slot->slot_date?->format('Y-m-d'),
                        'start_time'  => $slot->start_time,
                        'start_label' => substr((string) $slot->start_time, 0, 5),
                        'employee_id' => $slot->employee_id,
                        'service_id'  => $slot->service_id,
                        'location_id' => $slot->location_id,
                    ];
                }

                $source = 'local_cache_fallback';
            }

            return response()->json([
                'success' => true,
                'data'    => $slots,
                'meta'    => [
                    'source'     => $source,
                    'teacher_id' => $teacher->id,
                    'date'       => $date,
                    'count'      => count($slots),
                ],
            ]);

        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to load available slots.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/calendar/book
    // -------------------------------------------------------------------------

    /**
     * Book a new appointment directly in AppointmentPlus and persist locally.
     */
    public function book(Request $request, \App\Services\Calendar\BookingService $bookingService): JsonResponse
    {
        // validate outside try/catch so ValidationException returns proper 422 with field errors
        $validated = $request->validate([
            'teacher_id'       => ['required', 'integer', 'exists:teachers,id'],
            'date'             => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time'       => ['required', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'student_name'     => ['required_without:first_name', 'string', 'max:150'],
            'first_name'       => ['nullable', 'string', 'max:100'],
            'last_name'        => ['nullable', 'string', 'max:100'],
            'student_email'    => ['required', 'email', 'max:150'],
            'student_phone'    => ['nullable', 'string', 'max:50'],
            'service_id'       => ['nullable', 'string', 'max:50'],
            'service_name'     => ['nullable', 'string', 'max:100'],
            'notes'            => ['nullable', 'string', 'max:500'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:180'],
        ]);

        try {
            $result = $bookingService->book($validated);

            return response()->json([
                'success' => true,
                'message' => 'Appointment booked successfully.',
                'data'    => $result,
            ], 201);

        } catch (\RuntimeException $e) {
            // Conflict or AP booking failure
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 409);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to book appointment. Please try again.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    // -------------------------------------------------------------------------
    // PUT /api/v1/calendar/teachers/{id}/working-hours
    // -------------------------------------------------------------------------

    /**
     * Update teacher weekly working hours and off days.
     */
    public function updateWorkingHours(Request $request, int|string $id): JsonResponse
    {
        $teacher = Teacher::findOrFail($id);

        $validated = $request->validate([
            'schedule'              => ['required', 'array'],
            'schedule.*.is_off'     => ['required', 'boolean'],
            'schedule.*.start_time' => ['nullable', 'string'],
            'schedule.*.end_time'   => ['nullable', 'string'],
        ]);

        try {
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

            $formatted = $this->calendarService->formatTeacher($teacher);

            return response()->json([
                'success' => true,
                'message' => 'Teacher working hours updated successfully.',
                'data'    => $formatted,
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
}
