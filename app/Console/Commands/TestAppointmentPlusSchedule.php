<?php

namespace App\Console\Commands;

use App\Models\Teacher;
use App\Services\AppointmentPlus\AppointmentPlusClient;
use Illuminate\Console\Command;
use Throwable;

class TestAppointmentPlusSchedule extends Command
{
    protected $signature = 'appointment-plus:test-schedule
                            {employee_id=18187 : AppointmentPlus employee ID}
                            {c_id=2080 : AppointmentPlus location ID}
                            {--weekday= : 1 Sunday - 7 Saturday}';

    protected $description = 'Test AppointmentPlus Staff/GetSchedules endpoint';

    public function handle(
        AppointmentPlusClient $client
    ): int {
        $employeeId = $this->argument('employee_id');
        $cId = $this->argument('c_id');

        $weekday = $this->option('weekday');

        if ($weekday !== null) {
            $weekday = (int) $weekday;

            if ($weekday < 1 || $weekday > 7) {
                $this->error(
                    'Weekday must be between 1 and 7.'
                );

                return self::FAILURE;
            }
        }

        $this->info(
            "Getting schedule for employee {$employeeId} at location {$cId}..."
        );

        if ($weekday !== null) {
            $this->info(
                "Weekday: {$weekday}"
            );
        }

        try {
            $response = $client->getStaffSchedule(
                $employeeId,
                $cId,
                $weekday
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
                'Schedule request failed.'
            );

            $this->error(
                $e->getMessage()
            );

            report($e);

            return self::FAILURE;
        }
    }
}
