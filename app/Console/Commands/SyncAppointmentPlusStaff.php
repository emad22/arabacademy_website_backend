<?php

namespace App\Console\Commands;

use App\Services\AppointmentPlus\StaffSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncAppointmentPlusStaff extends Command
{
    protected $signature = 'appointment-plus:sync-staff
                            {--status= : active or inactive}';

    protected $description = 'Synchronize staff members from AppointmentPlus';

    public function handle( StaffSyncService $syncService ): int {
        $this->info('Starting AppointmentPlus staff synchronization...');

        try {
            $filters = [];

            if ($this->option('status')) {
                $filters['status'] = $this->option('status');
            }

            $result = $syncService->sync($filters);

            $this->newLine();

            $this->info('Synchronization completed.');

            $this->table(
                [
                    'Total',
                    'Created',
                    'Updated',
                ],
                [[
                    $result['total'],
                    $result['created'],
                    $result['updated'],
                ]]
            );

            return self::SUCCESS;

        } catch (Throwable $e) {
            $this->error(
                'Staff synchronization failed.'
            );

            $this->error(
                $e->getMessage()
            );

            report($e);

            return self::FAILURE;
        }
    }
}