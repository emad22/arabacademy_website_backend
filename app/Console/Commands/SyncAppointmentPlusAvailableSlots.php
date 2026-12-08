<?php

namespace App\Console\Commands;

use App\Services\AppointmentPlus\AvailableSlotSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncAppointmentPlusAvailableSlots extends Command
{
    protected $signature =
        'appointment-plus:sync-slots
        {start_date : YYYY-MM-DD}
        {num_days : Number of days}
        {--employee_id= : AppointmentPlus employee ID}
        {--location_id= : AppointmentPlus location ID}
        {--service_id= : AppointmentPlus service ID}';

    protected $description =
        'Synchronize available appointment slots from AppointmentPlus';

    public function handle(
        AvailableSlotSyncService $syncService
    ): int {
        $this->info(
            'Starting AppointmentPlus available slots synchronization...'
        );

        try {
            $result = $syncService->sync(
                startDate: $this->argument('start_date'),
                numDays: (int) $this->argument('num_days'),
                employeeId: $this->option('employee_id'),
                locationId: $this->option('location_id'),
                serviceId: $this->option('service_id'),
            );

            $this->newLine();

            $this->info(
                'Synchronization completed.'
            );

            $this->table(
                [
                    'Total',
                    'Created',
                    'Updated',
                    'Skipped',
                ],
                [[
                    $result['total'],
                    $result['created'],
                    $result['updated'],
                    $result['skipped'],
                ]]
            );

            return self::SUCCESS;

        } catch (Throwable $e) {
            $this->error(
                'Available slots synchronization failed.'
            );

            $this->error(
                $e->getMessage()
            );

            report($e);

            return self::FAILURE;
        }
    }
}