<?php

namespace App\Services\Booking;

use App\Models\Appointment;
use App\Models\AvailableSlot;
use App\Models\Service;
use App\Models\Teacher;
use App\Models\TeacherProfile;
use App\Services\AppointmentPlus\AppointmentPlusClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class PublicBookingService
{
    public function __construct(
        private AppointmentPlusClient $client
    ) {}

    /**
     * Get services available for booking (free trial or public).
     */
    public function getServices(): array
    {
        $services = Service::query()
            ->where('status', 'Active')
            ->where('allow_online_booking', true)
            ->where('is_public', true)
            ->orderBy('sort_order')
            ->get();

        return $services->map(function (Service $s) {
            return [
                'id'                  => $s->id,
                'name'                => $s->name,
                'name_ar'             => $s->name_ar ?: $s->name,
                'description'         => $s->description,
                'description_ar'      => $s->description_ar ?: $s->description,
                'duration_minutes'    => $s->duration_minutes ?: 50,
                'price'               => (float) ($s->price ?? 0),
                'is_free_trial'       => (bool) $s->is_free_trial,
                'appointment_plus_id' => $s->appointment_plus_service_id,
            ];
        })->values()->all();
    }

    /**
     * Get public teacher cards (sanitized - zero sensitive data).
     */
    public function getTeachers(?int $serviceId = null): array
    {
        $query = Teacher::query()
            ->where('status', 'Active')
            ->whereHas('profile', function ($q) {
                $q->where('is_public', true);
            })
            ->with('profile');

        if ($serviceId) {
            // Check if teacher_service pivot has entries for this service
            $hasPivot = DB::table('teacher_service')->where('service_id', $serviceId)->exists();
            if ($hasPivot) {
                $query->whereHas('services', function ($q) use ($serviceId) {
                    $q->where('services.id', $serviceId);
                });
            }
        }

        $teachers = $query->get()->sortBy([
            ['profile.public_order', 'asc'],
            ['profile.rating_avg', 'desc'],
        ]);

        return $teachers->map(function (Teacher $t) {
            $p = $t->profile;

            return [
                'id'              => $t->id,
                'name'            => $t->display_name ?: $t->name,
                'photo'           => $p?->photo ?: ($t->picture_link ?: '/images/default-avatar.svg'),
                'bio_en'          => $p?->bio_en ?: ($t->bio ?: 'Certified native Arabic teacher at Arab Academy.'),
                'bio_ar'          => $p?->bio_ar ?: 'معلم لغة عربية معتمد ومتخصص في أكاديمية الفصحى.',
                'specialties'     => $p?->specialties ?: ['Modern Standard Arabic', 'Egyptian Dialect'],
                'languages'       => $p?->languages ?: ['Arabic', 'English'],
                'intro_video_url' => $p?->intro_video_url,
                'rating_avg'      => (float) ($p?->rating_avg ?? 5.00),
                'rating_count'    => (int) ($p?->rating_count ?? 1),
            ];
        })->values()->all();
    }

    /**
     * Get availability for a service & optional teacher.
     * Cached for 60 seconds.
     */
    public function getAvailability(
        int|string $serviceId,
        int|string|null $teacherId = null,
        ?string $fromDate = null,
        int $days = 14
    ): array {
        $days = max(1, min(14, $days));
        $startDate = $fromDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)
            ? $fromDate
            : Carbon::now()->format('Y-m-d');

        // Resolve Service
        $service = is_numeric($serviceId)
            ? Service::find($serviceId)
            : Service::where('appointment_plus_service_id', $serviceId)->first();

        $apServiceId = $service?->appointment_plus_service_id ?: (string) $serviceId;

        // Resolve Teacher if specified
        $apEmployeeId = null;
        if ($teacherId && $teacherId !== 'any') {
            $teacher = is_numeric($teacherId)
                ? Teacher::find($teacherId)
                : Teacher::where('appointment_plus_employee_id', $teacherId)->first();
            $apEmployeeId = $teacher?->appointment_plus_employee_id;
        }

        $cacheKey = "booking:avail:svc_{$apServiceId}:emp_" . ($apEmployeeId ?? 'all') . ":start_{$startDate}:days_{$days}";

        return Cache::remember($cacheKey, 60, function () use (
            $startDate,
            $days,
            $apServiceId,
            $apEmployeeId,
            $service,
            $teacherId
        ) {
            return $this->fetchAvailabilityFromAP(
                startDate: $startDate,
                days: $days,
                apServiceId: $apServiceId,
                apEmployeeId: $apEmployeeId,
                service: $service
            );
        });
    }

    /**
     * Direct live fetch from AppointmentPlus and format for the booking page.
     */
    private function fetchAvailabilityFromAP(
        string $startDate,
        int $days,
        string $apServiceId,
        ?string $apEmployeeId,
        ?Service $service
    ): array {
        $locationId = config('services.appointment_plus.c_id', '2080');

        try {
            $response = $this->client->getOpenSlots(
                startDate: $startDate,
                numDays: $days,
                locationId: $locationId,
                employeeId: $apEmployeeId,
                serviceId: $apServiceId,
                showDuplicates: 'no'
            );
            $rawSlots = $response['data'] ?? [];
        } catch (Throwable $e) {
            Log::error('[PublicBookingService] AP GetOpenSlots failed: ' . $e->getMessage());
            $rawSlots = [];
        }

        // Map employee_id to local teacher info
        $teacherMap = Teacher::with('profile')
            ->whereNotNull('appointment_plus_employee_id')
            ->get()
            ->keyBy('appointment_plus_employee_id');

        $now = Carbon::now();
        $minBookingTime = (clone $now)->addHours(12); // Minimum 12 hours notice rule

        $slotsGroupedByDate = [];
        $uniqueDates = [];

        foreach ($rawSlots as $slot) {
            $rawDate = (string) ($slot['date'] ?? '');
            if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $rawDate, $m)) {
                $slotDate = "{$m[1]}-{$m[2]}-{$m[3]}";
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
                $slotDate = $rawDate;
            } else {
                continue;
            }

            $startMins = (int) ($slot['start_time'] ?? 0);
            $h = intdiv($startMins, 60);
            $min = $startMins % 60;
            $timeString = sprintf('%02d:%02d:00', $h, $min);
            $timeLabel  = sprintf('%02d:%02d', $h, $min);

            $slotCarbon = Carbon::parse("{$slotDate} {$timeString}");

            // Rule: Slot must be in future & at least 12 hours from now
            if ($slotCarbon->lt($minBookingTime)) {
                continue;
            }

            // Exclude already booked locally
            $isBookedLocally = Appointment::where('appointment_date', $slotDate)
                ->where('start_minutes', $startMins)
                ->where('employee_id', $slot['employee_id'] ?? '')
                ->whereNotIn('booking_status', ['FAILED', 'CANCELLED'])
                ->exists();

            if ($isBookedLocally) {
                continue;
            }

            $empId = (string) ($slot['employee_id'] ?? '');
            $localTeacher = $teacherMap->get($empId);

            // If teacher is hidden or not active, skip
            if ($localTeacher && $localTeacher->profile && !$localTeacher->profile->is_public) {
                continue;
            }

            $slotItem = [
                'date'         => $slotDate,
                'time'         => $timeLabel,
                'start_time'   => $timeString,
                'start_minutes'=> $startMins,
                'teacher_id'   => $localTeacher?->id,
                'employee_id'  => $empId,
                'teacher_name' => $localTeacher?->display_name ?: ($localTeacher?->name ?: 'Instructor'),
                'teacher_photo'=> $localTeacher?->profile?->photo ?: ($localTeacher?->picture_link ?: '/images/default-avatar.svg'),
                'rating_avg'   => (float) ($localTeacher?->profile?->rating_avg ?? 5.0),
            ];

            $slotsGroupedByDate[$slotDate][] = $slotItem;
            $uniqueDates[$slotDate] = true;
        }

        ksort($slotsGroupedByDate);
        $availableDates = array_keys($uniqueDates);
        sort($availableDates);

        return [
            'service_id'       => $service?->id,
            'duration_minutes' => $service?->duration_minutes ?: 50,
            'available_dates'  => $availableDates,
            'slots_by_date'    => $slotsGroupedByDate,
            'total_slots'      => array_sum(array_map('count', $slotsGroupedByDate)),
        ];
    }

    /**
     * Book a Free Trial or Public Lesson.
     * Atomic lock, 1-trial-per-person check, PENDING local record, AP call, CONFIRMED status.
     */
    public function book(array $data): array
    {
        $serviceId   = $data['service_id'];
        $teacherId   = $data['teacher_id'] ?? null;
        $date        = $data['date'];
        $startTime   = $data['start_time']; // HH:MM or HH:MM:SS
        $firstName   = trim($data['first_name']);
        $lastName    = trim($data['last_name'] ?? '');
        $email       = strtolower(trim($data['student_email']));
        $phone       = trim($data['student_phone'] ?? '');
        $notes       = trim($data['notes'] ?? '');

        // Resolve Service
        $service = is_numeric($serviceId)
            ? Service::findOrFail($serviceId)
            : Service::where('appointment_plus_service_id', $serviceId)->firstOrFail();

        $duration = (int) ($service->duration_minutes ?: 50);

        if (strlen($startTime) === 5) {
            $startTime .= ':00';
        }

        $startCarbon = Carbon::parse("{$date} {$startTime}");
        $endCarbon   = (clone $startCarbon)->addMinutes($duration);
        $endTime     = $endCarbon->format('H:i:s');
        $startMinutes = $startCarbon->hour * 60 + $startCarbon->minute;
        $endMinutes   = $endCarbon->hour * 60 + $endCarbon->minute;

        // 1. Guard: At least 12 hours in future
        if ($startCarbon->lt(now()->addHours(12))) {
            throw new RuntimeException('Bookings must be made at least 12 hours in advance.');
        }

        // 2. Guard: Max 14 days in future
        if ($startCarbon->gt(now()->addDays(14)->endOfDay())) {
            throw new RuntimeException('Bookings can only be scheduled within the next 14 days.');
        }

        // 3. Free Trial Rule: 1 trial per email / phone
        if ($service->is_free_trial) {
            $hasExisting = Appointment::query()
                ->where('is_free_trial', true)
                ->where(function ($q) use ($email, $phone) {
                    $q->where('customer_email', $email);
                    if ($phone) {
                        $q->orWhere('customer_phone', $phone);
                    }
                })
                ->whereNotIn('booking_status', ['FAILED'])
                ->exists();

            if ($hasExisting) {
                throw new RuntimeException('This email or phone number has already booked a free trial lesson. Please select a regular course or contact support.');
            }
        }

        // 4. Resolve Teacher
        $teacher = null;
        if ($teacherId && $teacherId !== 'any') {
            $teacher = Teacher::findOrFail($teacherId);
        } else {
            // Find an available teacher for this slot
            $teacher = $this->findAvailableTeacherForSlot(
                service: $service,
                date: $date,
                startMinutes: $startMinutes
            );

            if (!$teacher) {
                throw new RuntimeException('No instructor is available for this time slot. Please choose another slot.');
            }
        }

        // 5. Distributed Lock to prevent race condition
        $slotKey = "{$service->appointment_plus_service_id}:{$teacher->appointment_plus_employee_id}:{$date}:{$startMinutes}";
        $lockKey = "booking:lock:{$slotKey}";
        $lock    = Cache::lock($lockKey, 25);

        return $lock->block(8, function () use (
            $service,
            $teacher,
            $date,
            $startTime,
            $endTime,
            $startMinutes,
            $endMinutes,
            $firstName,
            $lastName,
            $email,
            $phone,
            $notes,
            $slotKey
        ) {
            // Check local duplicate
            $alreadyBooked = Appointment::where('slot_key', $slotKey)
                ->whereNotIn('booking_status', ['FAILED', 'CANCELLED'])
                ->exists();

            if ($alreadyBooked) {
                throw new RuntimeException('This time slot is no longer available. Please select another slot.');
            }

            // Create local appointment in PENDING state
            $localAppt = Appointment::create([
                'appointment_plus_id'    => 'PENDING_' . uniqid(),
                'slot_key'               => $slotKey,
                'is_free_trial'          => (bool) $service->is_free_trial,
                'teacher_id'             => $teacher->id,
                'employee_id'            => $teacher->appointment_plus_employee_id,
                'customer_first_name'    => $firstName,
                'customer_last_name'     => $lastName ?: $firstName,
                'customer_email'         => $email,
                'customer_phone'         => $phone,
                'service_id'             => $service->appointment_plus_service_id,
                'service_name'           => $service->name,
                'appointment_date'       => $date,
                'start_minutes'          => $startMinutes,
                'end_minutes'            => $endMinutes,
                'start_time'             => $startTime,
                'end_time'               => $endTime,
                'status_type'            => 'PENDING',
                'booking_status'         => 'PENDING',
                'status_description'     => 'Booking in progress with AppointmentPlus',
                'appointment_created_at' => now(),
            ]);

            $cId = $teacher->appointment_plus_c_id ?: config('services.appointment_plus.c_id', '2080');
            $apDate = str_replace('-', '', $date);

            try {
                // Find or create customer in AP
                $apCustomerId = $this->client->findOrCreateCustomer(
                    email: $email,
                    firstName: $firstName,
                    lastName: $lastName ?: $firstName,
                    phone: $phone,
                    cId: $cId
                );

                // Book in AP
                $apResult = $this->client->createAppointment([
                    'employee_id' => $teacher->appointment_plus_employee_id,
                    'c_id'        => $cId,
                    'customer_id' => $apCustomerId,
                    'service_id'  => $service->appointment_plus_service_id,
                    'date'        => $apDate,
                    'start_time'  => $startMinutes,
                    'end_time'    => $endMinutes,
                    'notes'       => $notes ?: 'Free Trial Lesson booked via Arab Academy Website',
                ]);

                $apId = $apResult['appt_id'] ?? null;
                if (!$apId) {
                    throw new RuntimeException('AppointmentPlus did not return a valid appointment ID.');
                }

                // Update to CONFIRMED
                $localAppt->update([
                    'appointment_plus_id' => (string) $apId,
                    'customer_id'         => $apCustomerId,
                    'status_type'         => 'CONFIRMED',
                    'booking_status'      => 'CONFIRMED',
                    'status_description'  => 'Confirmed via AppointmentPlus',
                    'raw_data'            => $apResult,
                ]);

                // Invalidate availability caches
                $this->clearAvailabilityCache();

                return [
                    'appointment_id' => $localAppt->id,
                    'confirmation_id'=> (string) $apId,
                    'date'           => $date,
                    'start_time'     => substr($startTime, 0, 5),
                    'end_time'       => substr($endTime, 0, 5),
                    'service_name'   => $service->name,
                    'teacher_name'   => $teacher->display_name ?: $teacher->name,
                    'teacher_photo'  => $teacher->profile?->photo ?: ($teacher->picture_link ?: '/images/default-avatar.svg'),
                    'student_name'   => "{$firstName} {$lastName}",
                    'student_email'  => $email,
                    'status'         => 'CONFIRMED',
                ];

            } catch (Throwable $e) {
                Log::error('[PublicBookingService] Booking failed: ' . $e->getMessage(), [
                    'slotKey' => $slotKey,
                    'email'   => $email,
                ]);

                $localAppt->update([
                    'status_type'        => 'FAILED',
                    'booking_status'     => 'FAILED',
                    'status_description' => 'Failed: ' . $e->getMessage(),
                ]);

                throw new RuntimeException('This slot was just taken or rejected by the scheduling system. Please choose another time.');
            }
        });
    }

    /**
     * Pick an available teacher for a specific slot if student chose "any".
     */
    private function findAvailableTeacherForSlot(Service $service, string $date, int $startMinutes): ?Teacher
    {
        $locationId = config('services.appointment_plus.c_id', '2080');

        try {
            $res = $this->client->getOpenSlots(
                startDate: $date,
                numDays: 1,
                locationId: $locationId,
                serviceId: $service->appointment_plus_service_id,
                showDuplicates: 'no'
            );

            foreach ($res['data'] ?? [] as $slot) {
                if ((int) ($slot['start_time'] ?? -1) === $startMinutes) {
                    $empId = (string) ($slot['employee_id'] ?? '');
                    $teacher = Teacher::where('appointment_plus_employee_id', $empId)
                        ->where('status', 'Active')
                        ->first();
                    if ($teacher) {
                        return $teacher;
                    }
                }
            }
        } catch (Throwable) {
            // fallback to first active public teacher
        }

        return Teacher::where('status', 'Active')
            ->whereHas('profile', fn($q) => $q->where('is_public', true))
            ->first();
    }

    /**
     * Clear availability cache.
     */
    public function clearAvailabilityCache(): void
    {
        // Increment or flush booking availability
        Cache::flush();
    }
}
