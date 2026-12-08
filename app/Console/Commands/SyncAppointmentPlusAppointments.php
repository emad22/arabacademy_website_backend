<?php

namespace App\Console\Commands;

use App\Services\AppointmentPlus\AppointmentSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncAppointmentPlusAppointments extends Command
{
    protected $signature = 'appointment-plus:sync-appointments
                            {start_date : YYYY-MM-DD}
                            {end_date : YYYY-MM-DD}
                            {--employee_id= : AppointmentPlus employee ID}';

    protected $description =
        'Synchronize appointments from AppointmentPlus';

    public function handle(
        AppointmentSyncService $syncService
    ): int {
        $this->info(
            'Starting AppointmentPlus appointment synchronization...'
        );

        try {
            $filters = [];

            if ($this->option('employee_id')) {
                $filters['employee_id'] =
                    $this->option('employee_id');
            }

            $result = $syncService->sync(
                $this->argument('start_date'),
                $this->argument('end_date'),
                $filters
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
                'Appointment synchronization failed.'
            );

            $this->error(
                $e->getMessage()
            );

            report($e);

            return self::FAILURE;
        }
    }
}