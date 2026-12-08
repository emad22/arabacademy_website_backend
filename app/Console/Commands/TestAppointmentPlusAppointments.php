<?php

namespace App\Console\Commands;

use App\Services\AppointmentPlus\AppointmentPlusClient;
use Illuminate\Console\Command;
use Throwable;

class TestAppointmentPlusAppointments extends Command
{
    protected $signature = 'appointment-plus:test-appointments
                            {start_date=2026-10-01 : Start date YYYY-MM-DD}
                            {end_date=2026-10-01 : End date YYYY-MM-DD}
                            {--employee_id= : AppointmentPlus employee ID}
                            {--location_id= : AppointmentPlus location ID}';

    protected $description = 'Test AppointmentPlus Appointments/GetAppointments endpoint';

    public function handle(
        AppointmentPlusClient $client
    ): int {
        $startDate = $this->argument('start_date');
        $endDate = $this->argument('end_date');

        $employeeId = $this->option('employee_id');
        $locationId = $this->option('location_id');

        $filters = [];

        if ($employeeId !== null) {
            $filters['employee_id'] = $employeeId;
        }

        if ($locationId !== null) {
            $filters['c_id'] = $locationId;
        }

        $this->info(
            "Getting appointments from {$startDate} to {$endDate}..."
        );

        if ($employeeId !== null) {
            $this->info(
                "Employee: {$employeeId}"
            );
        }

        if ($locationId !== null) {
            $this->info(
                "Location: {$locationId}"
            );
        }

        try {
            $response = $client->getAppointments(
                $startDate,
                $endDate,
                $filters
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
                'Appointments request failed.'
            );

            $this->error(
                $e->getMessage()
            );

            report($e);

            return self::FAILURE;
        }
    }
}
