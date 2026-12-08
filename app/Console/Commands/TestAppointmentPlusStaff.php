<?php

namespace App\Console\Commands;

use App\Services\AppointmentPlus\AppointmentPlusClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class TestAppointmentPlusStaff extends Command
{
    protected $signature = 'appointment-plus:test-staff
                            {--status= : Filter by active or inactive}
                            {--first-name= : Search by first name}
                            {--last-name= : Search by last name}';

    protected $description = 'Test retrieving staff from AppointmentPlus';

    public function handle(AppointmentPlusClient $client): int
    {
        $filters = array_filter([
            'status' => $this->option('status'),
            'first_name_search' => $this->option('first-name'),
            'last_name_search' => $this->option('last-name'),
        ], fn ($value) => $value !== null && $value !== '');

        try {
            $this->info('Connecting to AppointmentPlus...');

            $staff = $client->getStaff($filters);

            $this->info('Request completed successfully.');

            $this->line(
                json_encode(
                    $staff,
                    JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                )
            );

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::error('AppointmentPlus GetStaff failed', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            $this->error('AppointmentPlus request failed.');
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}