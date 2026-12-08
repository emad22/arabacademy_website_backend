<?php

namespace App\Services\Calendar;

use App\Models\Teacher;
use Carbon\Carbon;
use RuntimeException;

/**
 * CalendarService
 *
 * Reads data exclusively from the local MySQL database (local cache).
 * It does NOT make any HTTP requests to AppointmentPlus.
 * All AppointmentPlus sync logic lives in the Artisan commands / cron jobs.
 */
class CalendarService
{
    // -------------------------------------------------------------------------
    // Teachers
    // -------------------------------------------------------------------------

    /**
     * Return all active teachers from the local DB, ordered by display name.
     */
    public function getTeachers(): array
    {
        $teachers = Teacher::query()
            ->where('status', 'Active')
            ->orderByRaw(
                "COALESCE(NULLIF(display_name, ''), CONCAT_WS(' ', first_name, middle_name, last_name))"
            )
            ->get();

        return $teachers
            ->map(fn (Teacher $teacher) => $this->formatTeacher($teacher))
            ->values()
            ->all();
    }

    // -------------------------------------------------------------------------
    // Formatting helpers
    public function formatTeacher(Teacher $teacher): array
    {
        $rawData = $teacher->raw_data ?? [];
        $weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $schedule = [];
        foreach ($weekdays as $day) {
            $isOff = ($rawData["off_{$day}"] ?? '') === 'on';
            $first = isset($rawData["first_appt_time_{$day}"]) && $rawData["first_appt_time_{$day}"] !== ''
                ? (int) $rawData["first_appt_time_{$day}"]
                : 0;
            $last = isset($rawData["last_appt_time_{$day}"]) && $rawData["last_appt_time_{$day}"] !== ''
                ? (int) $rawData["last_appt_time_{$day}"]
                : 1440;

            $schedule[$day] = [
                'is_off'             => $isOff,
                'first_appt_minutes' => $first,
                'last_appt_minutes'  => $last,
                'start_time'         => sprintf('%02d:%02d', intdiv($first, 60), $first % 60),
                'end_time'           => sprintf('%02d:%02d', intdiv($last, 60), $last % 60),
            ];
        }

        return [
            'id' => $teacher->id,

            'appointment_plus_employee_id'
                => $teacher->appointment_plus_employee_id,

            'appointment_plus_c_id'
                => $teacher->appointment_plus_c_id,

            'name' => $teacher->display_name
                ?: $teacher->full_name,

            'first_name'  => $teacher->first_name,
            'middle_name' => $teacher->middle_name,
            'last_name'   => $teacher->last_name,
            'screen_name' => $teacher->screen_name,

            'email' => $teacher->email,
            'phone' => $teacher->cell_phone ?: ($teacher->work_phone ?: $teacher->home_phone),
            'cell_phone' => $teacher->cell_phone,
            'work_phone' => $teacher->work_phone,

            'status' => $teacher->status,
            'sort_order' => $teacher->sort_order ?? 0,
            'user_group' => $teacher->user_group,
            'type_id' => $teacher->type_id,
            'access_type' => $teacher->user_group ?: ($teacher->type_id == 1 ? 'Location Admin' : 'Location User'),

            'location_id' => $teacher->location_id,
            'timezone_id' => $teacher->timezone_id,

            'picture_link' => $teacher->picture_link,
            'bio'   => $teacher->bio,
            'notes' => $teacher->notes,

            'profile' => $teacher->profile ? [
                'photo'           => $teacher->profile->photo,
                'bio_en'          => $teacher->profile->bio_en,
                'bio_ar'          => $teacher->profile->bio_ar,
                'specialties'     => $teacher->profile->specialties ?: [],
                'languages'       => $teacher->profile->languages ?: [],
                'intro_video_url' => $teacher->profile->intro_video_url,
                'is_public'       => (bool) $teacher->profile->is_public,
                'public_order'    => (int) $teacher->profile->public_order,
                'rating_avg'      => (float) $teacher->profile->rating_avg,
                'rating_count'    => (int) $teacher->profile->rating_count,
            ] : null,

            'schedule' => $schedule,
        ];
    }

    /**
     * Sanitized public view of teacher info — strips all PII (phone, email, internal notes, AP IDs).
     */
    public function formatTeacherPublic(Teacher $teacher): array
    {
        $data = $this->formatTeacher($teacher);

        unset(
            $data['email'],
            $data['phone'],
            $data['cell_phone'],
            $data['work_phone'],
            $data['notes'],
            $data['user_group'],
            $data['type_id'],
            $data['access_type'],
            $data['appointment_plus_employee_id'],
            $data['appointment_plus_c_id']
        );

        return $data;
    }

    // -------------------------------------------------------------------------
    // Date helpers
    // -------------------------------------------------------------------------

    /**
     * Validate that both dates are in Y-m-d format and start <= end with max 31 days.
     *
     * @throws RuntimeException
     */
    public function validateDates(string $startDate, string $endDate): void
    {
        try {
            $start = Carbon::createFromFormat('Y-m-d', $startDate);
            $end   = Carbon::createFromFormat('Y-m-d', $endDate);
        } catch (\Throwable) {
            throw new RuntimeException('Dates must use YYYY-MM-DD format.');
        }

        if (! $start || ! $end) {
            throw new RuntimeException('Dates must use YYYY-MM-DD format.');
        }

        if ($end->lt($start)) {
            throw new RuntimeException(
                'end_date must be greater than or equal to start_date.'
            );
        }

        if ($start->diffInDays($end) > 31) {
            throw new RuntimeException('Date range cannot exceed 31 days.');
        }
    }
}
