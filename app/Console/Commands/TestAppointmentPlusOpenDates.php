<?php

namespace App\Console\Commands;

use App\Services\AppointmentPlus\AppointmentPlusClient;
use Illuminate\Console\Command;
use Throwable;

class TestAppointmentPlusOpenDates extends Command
{
    protected $signature = 'appointment-plus:test-open-dates
                            {employee_id=18187 : AppointmentPlus employee ID}
                            {c_id=2080 : AppointmentPlus location ID}
                            {start_date=2026-10-01 : Start date YYYY-MM-DD}
                            {num_days=30 : Number of days to check}';

    protected $description = 'Test AppointmentPlus Staff/GetOpenDates endpoint';

    public function handle( AppointmentPlusClient $client ): int {
        $employeeId = $this->argument('employee_id');
        $cId = $this->argument('c_id');
        $startDate = $this->argument('start_date');
        $numDays = (int) $this->argument('num_days');

        if ($numDays <= 0) {
            $this->error('num_days must be greater than 0.');

            return self::FAILURE;
        }

        $this->info(
            "Getting open dates for employee {$employeeId} at location {$cId}..."
        );

        $this->info(
            "Start date: {$startDate}"
        );

        $this->info(
            "Number of days: {$numDays}"
        );

        try {
            $response = $client->getOpenDates(
                $employeeId,
                $cId,
                $startDate,
                $numDays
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
                'Open dates request failed.'
            );

            $this->error(
                $e->getMessage()
            );

            report($e);

            return self::FAILURE;
        }
    }
}

