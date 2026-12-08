<?php

namespace App\Services\Calendar;

use App\Models\Teacher;
use App\Services\AppointmentPlus\AppointmentPlusClient;
use App\Services\AppointmentPlus\AppointmentSyncService;
use App\Services\AppointmentPlus\StaffSyncService;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * LiveCalendarService
 *
 * Priority:  AppointmentPlus API  →  local DB (fallback)
 *
 * For every dataset (teachers / appointments / available_slots) we first
 * attempt a live call to AppointmentPlus.  If that call times out or
 * returns an error, we transparently fall back to the local MySQL cache
 * and record the source in the meta section of the response so the
 * frontend can show a badge when it is serving stale data.
 */
class LiveCalendarService
{
    public function __construct(
        private AppointmentPlusClient   $apClient,
        private CalendarService         $calendarService,
        private UnifiedCalendarService  $unifiedCalendarService,
        private AppointmentSyncService  $appointmentSyncService,
        private StaffSyncService        $staffSyncService,
    ) {
    }

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Return teachers + appointments + available_slots for the given period.
     *
     * Each dataset is sourced from AppointmentPlus when possible.
     * On failure the local DB cache is used and the fallback is logged.
     *
     * @throws RuntimeException
     */
    public function getCalendar(
        string $startDate,
        string $endDate,
        ?int   $teacherId = null
    ): array {
        $this->calendarService->validateDates($startDate, $endDate);

        $sources = [];

        // ---- Teachers -------------------------------------------------------
        [$teachers, $teacherSource] = $this->fetchTeachers($teacherId);
        $sources['teachers'] = $teacherSource;

        // Resolve AP employee_id / c_id from the teacher record for slot queries
        $apEmployeeId = null;
        $apCId        = null;

        if ($teacherId !== null) {
            $teacher = Teacher::find($teacherId);
            if ($teacher) {
                $apEmployeeId = $teacher->appointment_plus_employee_id;
                $apCId        = $teacher->appointment_plus_c_id;
            }
        }

        // ---- Appointments ---------------------------------------------------
        [$appointments, $apptSource] = $this->fetchAppointments(
            $startDate,
            $endDate,
            $teacherId,
            $apEmployeeId
        );
        $sources['appointments'] = $apptSource;

        // ---- Available Slots ------------------------------------------------
        [$slots, $slotsSource] = $this->fetchAvailableSlots(
            $startDate,
            $endDate,
            $teacherId,
            $apEmployeeId,
            $apCId
        );
        $sources['available_slots'] = $slotsSource;

        return [
            'data' => [
                'teachers'        => $teachers,
                'appointments'    => $appointments,
                'available_slots' => $slots,
            ],
            'meta' => [
                'sources' => $sources,
                'period'  => [
                    'start_date' => $startDate,
                    'end_date'   => $endDate,
                ],
                'counts'  => [
                    'teachers'        => count($teachers),
                    'appointments'    => count($appointments),
                    'available_slots' => count($slots),
                ],
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Teachers
    // -------------------------------------------------------------------------

    /**
     * @return array{0: array, 1: string}  [data, source]
     */
    private function fetchTeachers(?int $teacherId): array
    {
        try {
            // Sync staff from AP → local DB, then read fresh local records
            $this->staffSyncService->sync();

            // Now return fresh local records (just synced from AP)
            if ($teacherId !== null) {
                $teacher = Teacher::query()
                    ->where('id', $teacherId)
                    ->where('status', 'Active')
                    ->first();

                if (! $teacher) {
                    throw new RuntimeException('Teacher not found or not active.');
                }

                return [[$this->calendarService->formatTeacher($teacher)], 'appointment_plus_live'];
            }

            return [$this->calendarService->getTeachers(), 'appointment_plus_live'];

        } catch (Throwable $e) {
            Log::warning('[LiveCalendarService] Teachers AP fetch failed – using local cache.', [
                'error' => $e->getMessage(),
            ]);

            // Fallback to local DB
            if ($teacherId !== null) {
                $teacher = Teacher::query()
                    ->where('id', $teacherId)
                    ->where('status', 'Active')
                    ->first();

                if (! $teacher) {
                    throw new RuntimeException('Teacher not found or not active.');
                }

                return [[$this->calendarService->formatTeacher($teacher)], 'local_cache_fallback'];
            }

            return [$this->calendarService->getTeachers(), 'local_cache_fallback'];
        }
    }

    // -------------------------------------------------------------------------
    // Appointments
    // -------------------------------------------------------------------------

    /**
     * @return array{0: array, 1: string}  [data, source]
     */
    private function fetchAppointments(
        string  $startDate,
        string  $endDate,
        ?int    $teacherId,
        mixed   $apEmployeeId
    ): array {
        try {
            $filters = ['response_type' => 'xml'];

            if ($apEmployeeId !== null) {
                $filters['employee_id'] = $apEmployeeId;
            }

            $response = $this->apClient->getAppointments($startDate, $endDate, $filters);

            $rawItems = $response['data'] ?? [];

            // Persist to local DB in the background (fire-and-forget after response)
            $this->persistAppointments($startDate, $endDate, $rawItems, $teacherId);

            // Format for API response
            $appointments = array_values(array_map(
                fn ($item) => $this->formatLiveAppointment($item, $teacherId),
                $rawItems
            ));

            return [$appointments, 'appointment_plus_live'];

        } catch (Throwable $e) {
            Log::warning('[LiveCalendarService] Appointments AP fetch failed – using local cache.', [
                'error' => $e->getMessage(),
            ]);

            return [$this->fetchLocalAppointments($startDate, $endDate, $teacherId), 'local_cache_fallback'];
        }
    }

    // -------------------------------------------------------------------------
    // Available Slots
    // -------------------------------------------------------------------------

    /**
     * @return array{0: array, 1: string}  [data, source]
     */
    private function fetchAvailableSlots(
        string  $startDate,
        string  $endDate,
        ?int    $teacherId,
        mixed   $apEmployeeId,
        mixed   $apCId
    ): array {
        try {
            // Calculate number of days for getOpenSlots
            $start   = new \DateTime($startDate);
            $end     = new \DateTime($endDate);
            $numDays = (int) $start->diff($end)->days + 1;

            $slots = $this->apClient->getOpenSlots(
                startDate:   $startDate,
                numDays:     $numDays,
                locationId:  $apCId,
                employeeId:  $apEmployeeId,
            );

            $rawSlots = $slots['data'] ?? [];

            $formatted = array_values(array_map(
                fn ($slot) => $this->formatLiveSlot($slot, $teacherId),
                $rawSlots
            ));

            return [$formatted, 'appointment_plus_live'];

        } catch (Throwable $e) {
            Log::warning('[LiveCalendarService] Available slots AP fetch failed – using local cache.', [
                'error' => $e->getMessage(),
            ]);

            return [$this->fetchLocalSlots($startDate, $endDate, $teacherId), 'local_cache_fallback'];
        }
    }

    // -------------------------------------------------------------------------
    // Live formatters  (AP raw → API shape)
    // -------------------------------------------------------------------------

    private function formatLiveAppointment(array $item, ?int $teacherId): array
    {
        // Resolve teacher name from local DB by employee_id
        $teacher = null;
        if (! empty($item['employee_id'])) {
            $teacher = Teacher::where('appointment_plus_employee_id', $item['employee_id'])->first();
        }

        $startMins = (int) ($item['start_time'] ?? 0);
        $endMins   = (int) ($item['end_time']   ?? 0);

        return [
            'id'                  => null, // no local ID yet
            'appointment_plus_id' => $item['appt_id'] ?? null,
            'global_id'           => $item['globalId'] ?? null,

            'teacher' => [
                'id'          => $teacher?->id,
                'employee_id' => $item['employee_id'] ?? null,
                'name'        => $teacher
                    ? ($teacher->display_name ?: $teacher->full_name)
                    : ($item['employee_id'] ?? null),
            ],

            'student' => [
                'customer_id' => $item['customer_id']  ?? null,
                'first_name'  => $item['first_name']   ?? null,
                'middle_name' => $item['middle_name']  ?? null,
                'last_name'   => $item['last_name']    ?? null,
                'name'        => trim(
                    ($item['first_name'] ?? '') . ' ' . ($item['last_name'] ?? '')
                ) ?: null,
                'email'       => $item['email'] ?? null,
            ],

            'service' => [
                'id'   => $item['service_id'] ?? null,
                'name' => $item['service']    ?? null,
            ],

            'date'       => $this->formatApDate($item['date'] ?? null),
            'start_time' => $this->minutesToTime($startMins),
            'end_time'   => $this->minutesToTime($endMins),

            'status' => [
                'id'          => $item['status_id']                   ?? null,
                'description' => $item['appt_status_description']     ?? null,
                'type'        => $item['appt_status_type']            ?? null,
            ],

            'recurrence_id' => $item['recur_id'] ?? null,

            'timezone' => [
                'name'         => $item['time_zone']['ianaTimeZone']  ?? null,
                'utc_offset'   => $item['time_zone']['utcOffset']     ?? null,
                'abbreviation' => $item['time_zone']['abbreviation']  ?? null,
            ],
        ];
    }

    private function formatLiveSlot(array $slot, ?int $teacherId): array
    {
        // Resolve teacher from local DB
        $teacher = null;
        if (! empty($slot['employee_id'])) {
            $teacher = Teacher::where('appointment_plus_employee_id', $slot['employee_id'])->first();
        }

        return [
            'id'          => null,
            'teacher_id'  => $teacher?->id,
            'employee_id' => $slot['employee_id'] ?? null,
            'location_id' => $slot['location_id'] ?? $slot['c_id'] ?? null,
            'service_id'  => $slot['service_id']  ?? null,
            'date'        => $slot['date']         ?? null,
            'start_time'  => $slot['start_time']  ?? null,

            'timezone' => [
                'name'         => $slot['timezone']         ?? null,
                'utc_offset'   => $slot['utc_offset']       ?? null,
                'abbreviation' => $slot['timezone_abbr']    ?? null,
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Local DB fallbacks
    // -------------------------------------------------------------------------

    private function fetchLocalAppointments(string $startDate, string $endDate, ?int $teacherId): array
    {
        $query = \App\Models\Appointment::query()
            ->with('teacher')
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->orderBy('appointment_date')
            ->orderBy('start_minutes');

        if ($teacherId !== null) {
            $query->where('teacher_id', $teacherId);
        }

        return $query->get()
            ->map(fn (\App\Models\Appointment $a) => [
                'id'                  => $a->id,
                'appointment_plus_id' => $a->appointment_plus_id,
                'global_id'           => $a->global_id,
                'teacher' => [
                    'id'          => $a->teacher?->id,
                    'employee_id' => $a->employee_id,
                    'name'        => $a->teacher
                        ? ($a->teacher->display_name ?: $a->teacher->full_name)
                        : null,
                ],
                'student' => [
                    'customer_id' => $a->customer_id,
                    'first_name'  => $a->customer_first_name,
                    'middle_name' => $a->customer_middle_name,
                    'last_name'   => $a->customer_last_name,
                    'name'        => $a->customer_name,
                    'email'       => $a->customer_email,
                ],
                'service' => [
                    'id'   => $a->service_id,
                    'name' => $a->service_name,
                ],
                'date'       => $a->appointment_date?->format('Y-m-d'),
                'start_time' => $a->start_time,
                'end_time'   => $a->end_time,
                'status' => [
                    'id'          => $a->status_id,
                    'description' => $a->status_description,
                    'type'        => $a->status_type,
                ],
                'recurrence_id' => $a->recurrence_id,
                'timezone' => [
                    'name'         => $a->timezone,
                    'utc_offset'   => $a->utc_offset,
                    'abbreviation' => $a->timezone_abbreviation,
                ],
            ])
            ->values()
            ->all();
    }

    private function fetchLocalSlots(string $startDate, string $endDate, ?int $teacherId): array
    {
        $query = \App\Models\AvailableSlot::query()
            ->whereBetween('slot_date', [$startDate, $endDate])
            ->orderBy('slot_date')
            ->orderBy('start_minutes');

        if ($teacherId !== null) {
            $query->where('teacher_id', $teacherId);
        }

        return $query->get()
            ->map(fn (\App\Models\AvailableSlot $slot) => [
                'id'          => $slot->id,
                'teacher_id'  => $slot->teacher_id,
                'employee_id' => $slot->employee_id,
                'location_id' => $slot->location_id,
                'service_id'  => $slot->service_id,
                'date'        => $slot->slot_date?->format('Y-m-d'),
                'start_time'  => $slot->start_time,
                'timezone' => [
                    'name'         => $slot->timezone,
                    'utc_offset'   => $slot->utc_offset,
                    'abbreviation' => $slot->timezone_abbreviation,
                ],
            ])
            ->values()
            ->all();
    }

    // -------------------------------------------------------------------------
    // Persist live AP data to local DB (keep cache fresh)
    // -------------------------------------------------------------------------

    private function persistAppointments(
        string $startDate,
        string $endDate,
        array  $rawItems,
        ?int   $teacherId
    ): void {
        try {
            // Re-use AppointmentSyncService's syncOne logic by calling sync
            // with the same date range — but only if we already got fresh data
            // to avoid double-calling the API.
            // We write directly using the same mapping logic.
            foreach ($rawItems as $item) {
                $apptId = $item['appt_id'] ?? null;
                if (! $apptId) {
                    continue;
                }

                $employeeId = $item['employee_id'] ?? null;
                $teacher    = $employeeId
                    ? Teacher::where('appointment_plus_employee_id', $employeeId)->first()
                    : null;

                $date = $this->formatApDate($item['date'] ?? null);
                if (! $date) {
                    continue;
                }

                $startMins = (int) ($item['start_time'] ?? 0);
                $endMins   = (int) ($item['end_time']   ?? 0);

                \App\Models\Appointment::updateOrCreate(
                    ['appointment_plus_id' => $apptId],
                    [
                        'appointment_plus_id' => $apptId,
                        'global_id'           => $item['globalId']  ?? null,
                        'teacher_id'          => $teacher?->id,
                        'employee_id'         => $employeeId,
                        'location_id'         => $item['location_id'] ?? $item['c_id'] ?? null,
                        'customer_id'         => $item['customer_id']  ?? null,
                        'customer_first_name' => $item['first_name']   ?? null,
                        'customer_middle_name'=> $item['middle_name']  ?? null,
                        'customer_last_name'  => $item['last_name']    ?? null,
                        'customer_email'      => $item['email']        ?? null,
                        'service_id'          => $item['service_id']   ?? null,
                        'service_name'        => $item['service']      ?? null,
                        'appointment_date'    => $date,
                        'start_minutes'       => $startMins,
                        'end_minutes'         => $endMins,
                        'start_time'          => $this->minutesToTime($startMins),
                        'end_time'            => $this->minutesToTime($endMins),
                        'status_id'           => $item['status_id']                ?? null,
                        'status_description'  => $item['appt_status_description']  ?? null,
                        'status_type'         => $item['appt_status_type']         ?? null,
                        'recurrence_id'       => $item['recur_id']                 ?? null,
                        'timezone'            => $item['time_zone']['ianaTimeZone'] ?? null,
                        'utc_offset'          => $item['time_zone']['utcOffset']    ?? null,
                        'timezone_abbreviation' => $item['time_zone']['abbreviation'] ?? null,
                        'raw_data'            => $item,
                    ]
                );
            }
        } catch (Throwable $e) {
            Log::warning('[LiveCalendarService] Failed to persist appointments to local DB.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** Convert AP compact date "20261001" → "2026-10-01" */
    private function formatApDate(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        $value = trim($value);

        if (preg_match('/^\d{8}$/', $value)) {
            return substr($value, 0, 4) . '-' . substr($value, 4, 2) . '-' . substr($value, 6, 2);
        }

        // Already Y-m-d
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }

        return null;
    }

    /** Convert minutes-past-midnight to HH:MM:SS */
    private function minutesToTime(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }
}
