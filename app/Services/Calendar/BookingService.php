<?php

namespace App\Services\Calendar;

use App\Models\Appointment;
use App\Models\AvailableSlot;
use App\Models\Teacher;
use App\Services\AppointmentPlus\AppointmentPlusClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class BookingService
{
    public function __construct(
        private AppointmentPlusClient $client
    ) {
    }

    /**
     * Book an appointment both in AppointmentPlus and locally.
     * Enforces atomic distributed locking, slot availability, and past-date guards.
     * NEVER marks an appointment as CONFIRMED without positive AppointmentPlus confirmation.
     *
     * @throws RuntimeException on validation error, slot conflict, or AP rejection
     */
    public function book(array $params): array
    {
        $teacher = Teacher::findOrFail($params['teacher_id']);

        $date      = $params['date'];       // YYYY-MM-DD
        $startTime = $params['start_time']; // HH:MM:SS or HH:MM
        $duration  = (int) ($params['duration_minutes'] ?? 60);

        // Normalize start/end times
        if (strlen($startTime) === 5) {
            $startTime .= ':00';
        }

        $startCarbon = Carbon::parse("$date $startTime");
        $endCarbon   = (clone $startCarbon)->addMinutes($duration);
        $endTime     = $endCarbon->format('H:i:s');

        // 1. Guard: Cannot book in the past
        if ($startCarbon->isPast()) {
            throw new RuntimeException('Cannot book an appointment slot in the past.');
        }

        $startMinutes = $startCarbon->hour * 60 + $startCarbon->minute;
        $endMinutes   = $endCarbon->hour * 60 + $endCarbon->minute;

        // 2. Concurrency Lock: Prevent race condition & double-booking
        $lockKey = "booking:teacher:{$teacher->id}:{$date}:{$startMinutes}";
        $lock = Cache::lock($lockKey, 20);

        return $lock->block(6, function () use (
            $teacher,
            $date,
            $startTime,
            $endTime,
            $startCarbon,
            $endCarbon,
            $startMinutes,
            $endMinutes,
            $params
        ) {
            // 3. Verify slot availability locally
            $alreadyBooked = Appointment::where('teacher_id', $teacher->id)
                ->where('appointment_date', $date)
                ->where('start_minutes', $startMinutes)
                ->whereNotIn('status_type', ['CANCELLED', 'cancelled', '3'])
                ->exists();

            if ($alreadyBooked) {
                throw new RuntimeException('This time slot is already booked for this teacher. Please select another slot.');
            }

            // 4. Clean student names (avoid forced "Student" surname for single Arabic names)
            $firstName = trim($params['first_name'] ?? '');
            $lastName  = trim($params['last_name'] ?? '');
            if (!$firstName) {
                $fullName = trim($params['student_name'] ?? '');
                $nameParts = preg_split('/\s+/', $fullName, 2);
                $firstName = $nameParts[0] ?? 'Student';
                $lastName  = $nameParts[1] ?? '';
            }

            $cId = $teacher->appointment_plus_c_id ?? $teacher->location_id ?? config('services.appointment_plus.c_id', '2080');
            $serviceId = $params['service_id'] ?? config('services.appointment_plus.default_service_id', '19573');
            $apDate = $startCarbon->format('Ymd');

            // 5. Direct AppointmentPlus API Call (Primary Source of Truth)
            // If AP fails or rejects, we MUST NOT mark confirmed!
            try {
                $studentEmail = strtolower(trim($params['student_email']));

                $apCustomerId = $this->client->findOrCreateCustomer(
                    email: $studentEmail,
                    firstName: $firstName,
                    lastName: $lastName ?: $firstName, // AP requires a surname
                    phone: $params['student_phone'] ?? null,
                    cId: $cId
                );

                $payload = [
                    'employee_id' => $teacher->appointment_plus_employee_id,
                    'c_id'        => $cId,
                    'customer_id' => $apCustomerId,
                    'service_id'  => $serviceId,
                    'date'        => $apDate,
                    'start_time'  => $startMinutes,
                    'end_time'    => $endMinutes,
                    'notes'       => $params['notes'] ?? 'Booked via Arab Academy Website',
                ];

                $apResult = $this->client->createAppointment($payload);
                $appointmentPlusId = $apResult['appt_id'] ?? null;

                if (!$appointmentPlusId) {
                    $errorDetail = $apResult['response_description'] ?? 'AppointmentPlus rejected the booking.';
                    throw new RuntimeException("AppointmentPlus booking rejected: {$errorDetail}");
                }
            } catch (Throwable $e) {
                Log::error('[BookingService] AppointmentPlus call failed:', [
                    'teacher_id' => $teacher->id,
                    'date'       => $date,
                    'start_time' => $startTime,
                    'error'      => $e->getMessage(),
                ]);

                // Reject booking: Never create fake confirmed bookings
                throw new RuntimeException("Booking could not be confirmed with the scheduling system: " . $e->getMessage());
            }

            // 6. Only persist in MySQL AFTER AppointmentPlus has verified and confirmed the reservation
            return DB::transaction(function () use (
                $teacher,
                $date,
                $startTime,
                $endTime,
                $startMinutes,
                $endMinutes,
                $firstName,
                $lastName,
                $params,
                $appointmentPlusId,
                $apResult,
                $apCustomerId
            ) {
                $appointment = Appointment::create([
                    'appointment_plus_id'    => (string) $appointmentPlusId,
                    'teacher_id'             => $teacher->id,
                    'employee_id'            => $teacher->appointment_plus_employee_id,
                    'customer_id'            => $apCustomerId,
                    'location_id'            => $teacher->appointment_plus_c_id,
                    'customer_first_name'    => $firstName,
                    'customer_last_name'     => $lastName,
                    'customer_email'         => strtolower(trim($params['student_email'])),
                    'service_name'           => $params['service_name'] ?? 'Arabic Lesson',
                    'appointment_date'       => $date,
                    'start_minutes'          => $startMinutes,
                    'end_minutes'            => $endMinutes,
                    'start_time'             => $startTime,
                    'end_time'               => $endTime,
                    'status_type'            => 'CONFIRMED',
                    'status_description'     => 'Confirmed via AppointmentPlus',
                    'appointment_created_at' => now(),
                    'raw_data'               => $apResult,
                ]);

                // Remove booked slot from available_slots table
                AvailableSlot::where('teacher_id', $teacher->id)
                    ->where('slot_date', $date)
                    ->where(function ($q) use ($startTime) {
                        $q->where('start_time', $startTime)
                          ->orWhere('start_time', 'like', substr($startTime, 0, 5) . '%');
                    })
                    ->delete();

                return [
                    'appointment' => [
                        'id'                  => $appointment->id,
                        'appointment_plus_id' => $appointment->appointment_plus_id,
                        'date'                => $date,
                        'start_time'          => $startTime,
                        'end_time'            => $endTime,
                        'teacher'             => [
                            'id'   => $teacher->id,
                            'name' => $teacher->name,
                        ],
                        'student'             => [
                            'name'  => trim("$firstName $lastName"),
                            'email' => strtolower(trim($params['student_email'])),
                        ],
                        'status'              => 'CONFIRMED',
                    ],
                    'appointment_plus_synced' => true,
                ];
            });
        });
    }
}
