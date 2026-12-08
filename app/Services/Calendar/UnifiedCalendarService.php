<?php

namespace App\Services\Calendar;

use App\Models\Appointment;
use App\Models\AvailableSlot;
use App\Models\Teacher;
use RuntimeException;

class UnifiedCalendarService
{
    public function __construct(
        private CalendarService $calendarService
    ) {
    }

    /**
     * Return all three datasets for the given date range and optional teacher.
     * When $includePrivate is false, all personal student data and internal staff notes are stripped.
     *
     * @throws RuntimeException
     */
    public function getCalendar(
        string $startDate,
        string $endDate,
        ?int   $teacherId = null,
        bool   $includePrivate = false,
        bool   $includeCancelled = false
    ): array {
        $this->calendarService->validateDates($startDate, $endDate);

        // Resolve teacher(s)
        $teachers = $this->resolveTeachers($teacherId, $includePrivate);

        // Collect local MySQL data
        $appointments  = $this->fetchAppointments($startDate, $endDate, $teacherId, $includePrivate, $includeCancelled);
        $availableSlots = $this->fetchAvailableSlots($startDate, $endDate, $teacherId);

        return [
            'data' => [
                'teachers'        => $teachers,
                'appointments'    => $appointments,
                'available_slots' => $availableSlots,
            ],

            'meta' => [
                'source' => 'local_cache',

                'period' => [
                    'start_date' => $startDate,
                    'end_date'   => $endDate,
                ],

                'counts' => [
                    'teachers'        => count($teachers),
                    'appointments'    => count($appointments),
                    'available_slots' => count($availableSlots),
                ],
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function resolveTeachers(?int $teacherId, bool $includePrivate): array
    {
        if ($teacherId === null) {
            $teachers = Teacher::query()
                ->where('status', 'Active')
                ->orderByRaw("COALESCE(NULLIF(display_name, ''), CONCAT_WS(' ', first_name, middle_name, last_name))")
                ->get();

            return $teachers
                ->map(fn (Teacher $t) => $includePrivate
                    ? $this->calendarService->formatTeacher($t)
                    : $this->calendarService->formatTeacherPublic($t))
                ->values()
                ->all();
        }

        $teacher = Teacher::query()
            ->where('id', $teacherId)
            ->where('status', 'Active')
            ->first();

        if (! $teacher) {
            throw new RuntimeException('Teacher not found or not active.');
        }

        return [
            $includePrivate
                ? $this->calendarService->formatTeacher($teacher)
                : $this->calendarService->formatTeacherPublic($teacher)
        ];
    }

    private function fetchAppointments(
        string $startDate,
        string $endDate,
        ?int   $teacherId,
        bool   $includePrivate,
        bool   $includeCancelled = false
    ): array {
        $query = Appointment::query()
            ->with('teacher')
            ->whereBetween('appointment_date', [$startDate, $endDate])
            ->orderBy('appointment_date')
            ->orderBy('start_minutes');

        // For public (non-admin) views, only exclude cancelled appointments.
        // Completed appointments (status_type = 3) remain visible.
        // For admin OR when explicitly requested, include everything.
        if (!$includePrivate && !$includeCancelled) {
            $query->where(function ($q) {
                $q->whereNotIn('status_type', ['5', 'CANCELLED', 'cancelled'])
                  ->whereNotIn('status_description', ['Cancelled', 'cancelled', 'CANCELLED']);
            });
        }

        if ($teacherId !== null) {
            $query->where('teacher_id', $teacherId);
        }

        return $query
            ->get()
            ->map(fn (Appointment $a) => $includePrivate
                ? $this->formatAppointmentAdmin($a)
                : $this->formatAppointmentPublic($a))
            ->values()
            ->all();
    }

    private function fetchAvailableSlots(
        string $startDate,
        string $endDate,
        ?int   $teacherId
    ): array {
        $query = AvailableSlot::query()
            ->whereBetween('slot_date', [$startDate, $endDate])
            ->orderBy('slot_date')
            ->orderBy('start_minutes');

        if ($teacherId !== null) {
            $query->where('teacher_id', $teacherId);
        }

        return $query
            ->get()
            ->map(fn (AvailableSlot $slot) => $this->formatSlot($slot))
            ->values()
            ->all();
    }

    // -------------------------------------------------------------------------
    // Formatters
    // -------------------------------------------------------------------------

    /**
     * Sanitized public appointment representation — protects student privacy.
     */
    private function formatAppointmentPublic(Appointment $a): array
    {
        return [
            'id' => $a->id,

            'teacher' => [
                'id'          => $a->teacher?->id,
                'employee_id' => $a->employee_id,
                'name'        => $a->teacher?->display_name ?: $a->teacher?->full_name,
            ],

            // Student PII is masked for non-admin viewers
            'student' => [
                'name'  => 'Booked Lesson',
                'email' => null,
            ],

            'service' => [
                'id'   => $a->service_id,
                'name' => $a->service_name,
            ],

            'date'       => $a->appointment_date?->format('Y-m-d'),
            'start_time' => $a->start_time,
            'end_time'   => $a->end_time,
            'is_booked'  => true,

            'status' => [
                'id'          => $a->status_id,
                'description' => $a->status_description,
                'type'        => $a->status_type,
            ],

            'timezone' => [
                'name'         => $a->timezone,
                'utc_offset'   => $a->utc_offset,
                'abbreviation' => $a->timezone_abbreviation,
            ],
        ];
    }

    /**
     * Detailed admin appointment representation — includes full student details and AP IDs.
     */
    private function formatAppointmentAdmin(Appointment $a): array
    {
        return [
            'id' => $a->id,

            'appointment_plus_id' => $a->appointment_plus_id,

            'global_id' => $a->global_id,

            'teacher' => [
                'id'          => $a->teacher?->id,
                'employee_id' => $a->employee_id,
                'name'        => $a->teacher?->display_name ?: $a->teacher?->full_name,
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
            'is_booked'  => true,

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
        ];
    }

    private function formatSlot(AvailableSlot $slot): array
    {
        return [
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
        ];
    }
}
