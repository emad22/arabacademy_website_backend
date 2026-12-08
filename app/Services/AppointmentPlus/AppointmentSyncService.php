<?php

namespace App\Services\AppointmentPlus;

use App\Models\Appointment;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

class AppointmentSyncService
{
    public function __construct( private AppointmentPlusClient $client ) {
    }

    public function sync( string $startDate, string $endDate, array $filters = [] ): array {
        $response = $this->client->getAppointments(
            $startDate,
            $endDate,
            $filters
        );

        $items = $response['data'] ?? [];

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ( $items, &$created, &$updated, &$skipped ) {
            foreach ($items as $item) {
                $result = $this->syncOne(
                    $item
                );

                if ($result === 'created') {
                    $created++;
                } elseif ($result === 'updated') {
                    $updated++;
                } else {
                    $skipped++;
                }
            }
        });

        return [
            'total' => count($items),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    private function syncOne( array $item ): string {
        $appointmentPlusId =
            $item['appt_id'] ?? null;

        if (! $appointmentPlusId) {
            return 'skipped';
        }

        $employeeId =
            $item['employee_id'] ?? null;

        $teacher = null;

        if ($employeeId) {
            $teacher = Teacher::query()
                ->where(
                    'appointment_plus_employee_id',
                    $employeeId
                )
                ->first();
        }

        $date = $this->parseDate(
            $item['date'] ?? null
        );

        if (! $date) {
            return 'skipped';
        }

        $startMinutes =
            $this->toMinutes(
                $item['start_time'] ?? null
            );

        $endMinutes =
            $this->toMinutes(
                $item['end_time'] ?? null
            );

        $data = [
            'appointment_plus_id'
                => $appointmentPlusId,

            'global_id'
                => $item['globalId'] ?? null,

            'teacher_id'
                => $teacher?->id,

            'employee_id'
                => $employeeId,

            'location_id'
                => $item['location_id']
                ?? $item['c_id']
                ?? null,

            'customer_id'
                => $item['customer_id'] ?? null,

            'customer_first_name'
                => $item['first_name'] ?? null,

            'customer_middle_name'
                => $item['middle_name'] ?? null,

            'customer_last_name'
                => $item['last_name'] ?? null,

            'customer_email'
                => $item['email'] ?? null,

            'service_id'
                => $item['service_id'] ?? null,

            'service_name'
                => $item['service'] ?? null,

            'appointment_date'
                => $date,

            'start_minutes'
                => $startMinutes,

            'end_minutes'
                => $endMinutes,

            'start_time'
                => $this->minutesToTime($startMinutes),

            'end_time'
                => $this->minutesToTime($endMinutes),

            'status_id'
                => $item['status_id'] ?? null,

            'status_description'
                => $item['appt_status_description']
                ?? null,

            'status_type'
                => $item['appt_status_type']
                ?? null,

            'recurrence_id'
                => $item['recur_id'] ?? null,

            'type_id'
                => $item['type_id'] ?? null,

            'spots'
                => $item['spots'] ?? null,

            'cost'
                => $this->toDecimal(
                    $item['cost'] ?? null
                ),

            'tip'
                => $this->toDecimal(
                    $item['tip'] ?? null
                ),

            'appointment_created_at'
                => $this->parseDateTime(
                    $item['createTimestamp'] ?? null
                ),

            'appointment_updated_at'
                => $this->parseDateTime(
                    $item['lastUpdateTimestamp'] ?? null
                ),

            'timezone'
                => $item['time_zone']['ianaTimeZone']
                ?? null,

            'utc_offset'
                => $item['time_zone']['utcOffset']
                ?? null,

            'timezone_abbreviation'
                => $item['time_zone']['abbreviation']
                ?? null,

            'raw_data'
                => $item,
        ];

        $appointment = Appointment::updateOrCreate(
            [
                'appointment_plus_id'
                    => $appointmentPlusId,
            ],
            $data
        );

        if ($appointment->wasRecentlyCreated) {
            return 'created';
        }

        return 'updated';
    }

    private function parseDate( ?string $value ): ?string {
        if (! $value) {
            return null;
        }

        $value = trim($value);

        if (preg_match(
            '/^\d{8}$/',
            $value
        )) {
            return substr($value, 0, 4)
                . '-'
                . substr($value, 4, 2)
                . '-'
                . substr($value, 6, 2);
        }

        return null;
    }

    private function parseDateTime( ?string $value ): ?string {
        if (! $value) {
            return null;
        }

        return date(
            'Y-m-d H:i:s',
            strtotime($value)
        );
    }

    private function toMinutes( mixed $value ): ?int {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function minutesToTime( ?int $minutes ): ?string {
        if ($minutes === null) {
            return null;
        }

        $hours = intdiv(
            $minutes,
            60
        );

        $remainingMinutes =
            $minutes % 60;

        return sprintf(
            '%02d:%02d:00',
            $hours,
            $remainingMinutes
        );
    }

    private function toDecimal( mixed $value ): ?float {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }
}