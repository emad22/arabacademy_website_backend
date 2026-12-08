<?php

namespace App\Console\Commands;

use App\Services\AppointmentPlus\AppointmentPlusClient;
use Illuminate\Console\Command;
use Throwable;

class TestAppointmentPlusOpenSlots extends Command
{
    protected $signature = 'appointment-plus:test-open-slots
                            {employee_id=18187 : AppointmentPlus employee ID}
                            {location_id=2080 : AppointmentPlus location ID}
                            {start_date=2026-10-01 : Start date YYYY-MM-DD}
                            {num_days=7 : Number of days}';

    protected $description = 'Test AppointmentPlus Appointments/GetOpenSlots endpoint';

    public function handle(
        AppointmentPlusClient $client
    ): int {
        $employeeId = $this->argument('employee_id');
        $locationId = $this->argument('location_id');
        $startDate = $this->argument('start_date');
        $numDays = (int) $this->argument('num_days');

        if ($numDays <= 0) {
            $this->error('num_days must be greater than 0.');

            return self::FAILURE;
        }

        $this->info(
            "Getting open slots for employee {$employeeId}..."
        );

        $this->info(
            "Location: {$locationId}"
        );

        $this->info(
            "Start date: {$startDate}"
        );

        $this->info(
            "Number of days: {$numDays}"
        );

        try {
            $response = $client->getOpenSlots(
                startDate: $startDate,
                numDays: $numDays,
                locationId: $locationId,
                employeeId: $employeeId,
                showDuplicates: 'no'
            );

            $this->newLine();

            $this->info(
                'HTTP Status: '.$response['status']
            );

            $this->info(
                'Content-Type: '.$response['content_type']
            );

            $this->newLine();

            $this->line($response['body']);

            return self::SUCCESS;

        } catch (Throwable $e) {
            $this->error(
                'Open slots request failed.'
            );

            $this->error(
                $e->getMessage()
            );

            report($e);

            return self::FAILURE;
        }
    }
}
