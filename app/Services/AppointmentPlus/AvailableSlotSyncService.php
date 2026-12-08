<?php

namespace App\Services\AppointmentPlus;

use App\Models\AvailableSlot;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

class AvailableSlotSyncService
{
    public function __construct(
        private AppointmentPlusClient $client
    ) {
    }

    public function sync(
        string $startDate,
        int $numDays,
        ?string $employeeId = null,
        ?string $locationId = null,
        ?string $serviceId = null
    ): array {
        $response = $this->client->getOpenSlots(
            startDate: $startDate,
            numDays: $numDays,
            locationId: $locationId,
            employeeId: $employeeId,
            serviceId: $serviceId,
            showDuplicates: 'no'
        );

        $items = $response['data'] ?? [];

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use (
            $items,
            &$created,
            &$updated,
            &$skipped
        ) {
            foreach ($items as $item) {
                $result = $this->syncOne($item);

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

    private function syncOne(array $item): string
    {
        $employeeId = $item['employee_id'] ?? null;
        $date = $this->parseDate($item['date'] ?? null);
        $startMinutes = $this->toMinutes(
            $item['start_time'] ?? null
        );

        if (
            ! $employeeId ||
            ! $date ||
            $startMinutes === null
        ) {
            return 'skipped';
        }

        $teacher = Teacher::query()
            ->where(
                'appointment_plus_employee_id',
                $employeeId
            )
            ->first();

        $locationId = $item['location_id']
            ?? $item['c_id']
            ?? null;

        $serviceId = $item['service_id']
            ?? null;

        $appointmentPlusKey = implode('|', [
            $employeeId,
            $date,
            $startMinutes,
            $locationId ?? '',
            $serviceId ?? '',
        ]);

        $data = [
            'appointment_plus_key' => $appointmentPlusKey,

            'employee_id' => $employeeId,

            'teacher_id' => $teacher?->id,

            'location_id' => $locationId,

            'service_id' => $serviceId,

            'room_id' => $item['room_id']
                ?? null,

            'slot_date' => $date,

            'start_minutes' => $startMinutes,

            'start_time' => $this->minutesToTime(
                $startMinutes
            ),

            'timezone' => $item['timezone']
                ?? null,

            'utc_offset' => $item['utc_offset']
                ?? null,

            'timezone_abbreviation'
                => $item['timezone_abbreviation']
                    ?? null,

            'raw_data' => $item,
        ];

        $slot = AvailableSlot::updateOrCreate(
            [
                'appointment_plus_key'
                    => $appointmentPlusKey,
            ],
            $data
        );

        if ($slot->wasRecentlyCreated) {
            return 'created';
        }

        return 'updated';
    }

    private function parseDate(
        ?string $value
    ): ?string {
        if (! $value) {
            return null;
        }

        $value = trim($value);

        if (preg_match('/^\d{8}$/', $value)) {
            return substr($value, 0, 4)
                . '-'
                . substr($value, 4, 2)
                . '-'
                . substr($value, 6, 2);
        }

        return null;
    }

    private function toMinutes(
        mixed $value
    ): ?int {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function minutesToTime(
        ?int $minutes
    ): ?string {
        if ($minutes === null) {
            return null;
        }

        $hours = intdiv($minutes, 60);

        $remainingMinutes = $minutes % 60;

        return sprintf(
            '%02d:%02d:00',
            $hours,
            $remainingMinutes
        );
    }
}