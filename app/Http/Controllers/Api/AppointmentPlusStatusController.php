<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Service;
use App\Models\Teacher;
use App\Services\AppointmentPlus\AppointmentPlusClient;
use App\Services\AppointmentPlus\AppointmentSyncService;
use App\Services\AppointmentPlus\CustomerSyncService;
use App\Services\AppointmentPlus\LocationSyncService;
use App\Services\AppointmentPlus\ServiceSyncService;
use App\Services\AppointmentPlus\StaffSyncService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AppointmentPlusStatusController extends Controller
{
    public function __construct(
        private AppointmentPlusClient $apClient,
    ) {
    }

    /**
     * Get AppointmentPlus connection status, credentials info, and local sync counts.
     */
    public function status(): JsonResponse
    {
        $siteId = config('services.appointment_plus.site_id');
        $baseUrl = config('services.appointment_plus.base_url');

        $isConfigured = !empty($siteId) && !empty($baseUrl);

        // Check live connection
        $connectionOk = false;
        $connectionLatencyMs = null;
        $connectionError = null;

        if ($isConfigured) {
            $start = microtime(true);
            try {
                // Test a light ping or getStaff to verify credentials
                $staff = $this->apClient->getStaff();
                $connectionLatencyMs = round((microtime(true) - $start) * 1000);
                $connectionOk = is_array($staff);
            } catch (Throwable $e) {
                $connectionError = $e->getMessage();
            }
        }

        // Database counts
        $counts = [
            'teachers' => [
                'total'  => Teacher::count(),
                'active' => Teacher::where('status', 'active')->count(),
                'synced' => Teacher::whereNotNull('appointment_plus_employee_id')->count(),
            ],
            'customers' => [
                'total'  => Customer::count(),
                'synced' => Customer::whereNotNull('appointment_plus_customer_id')->count(),
            ],
            'services' => [
                'total'  => Service::count(),
                'active' => Service::where('status', 'active')->count(),
                'synced' => Service::whereNotNull('appointment_plus_service_id')->count(),
            ],
            'locations' => [
                'total'  => Location::count(),
                'synced' => Location::whereNotNull('appointment_plus_location_id')->count(),
            ],
            'appointments' => [
                'total'    => Appointment::count(),
                'upcoming' => Appointment::where('appointment_date', '>=', Carbon::today()->toDateString())->count(),
                'synced'   => Appointment::whereNotNull('appointment_plus_id')->count(),
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'configured' => $isConfigured,
                'site_id' => $siteId ? substr($siteId, 0, 4) . '***' : null,
                'base_url' => $baseUrl,
                'connected' => $connectionOk,
                'latency_ms' => $connectionLatencyMs,
                'error' => $connectionError,
                'counts' => $counts,
                'last_checked' => Carbon::now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Trigger a full sync of all modules.
     */
    public function syncAll(Request $request): JsonResponse
    {
        $results = [];

        // 1. Sync Teachers / Staff
        try {
            $staffSync = app(StaffSyncService::class);
            $results['teachers'] = $staffSync->sync();
        } catch (Throwable $e) {
            $results['teachers'] = ['error' => $e->getMessage()];
        }

        // 2. Sync Customers
        try {
            $customerSync = app(CustomerSyncService::class);
            $results['customers'] = $customerSync->sync();
        } catch (Throwable $e) {
            $results['customers'] = ['error' => $e->getMessage()];
        }

        // 3. Sync Services
        try {
            $serviceSync = app(ServiceSyncService::class);
            $results['services'] = $serviceSync->sync();
        } catch (Throwable $e) {
            $results['services'] = ['error' => $e->getMessage()];
        }

        // 4. Sync Locations
        try {
            $locationSync = app(LocationSyncService::class);
            $results['locations'] = $locationSync->sync();
        } catch (Throwable $e) {
            $results['locations'] = ['error' => $e->getMessage()];
        }

        // 5. Sync Appointments for current month (today - 7 days to + 30 days)
        try {
            $appointmentSync = app(AppointmentSyncService::class);
            $start = Carbon::today()->subDays(7)->toDateString();
            $end = Carbon::today()->addDays(30)->toDateString();
            $results['appointments'] = $appointmentSync->sync($start, $end);
        } catch (Throwable $e) {
            $results['appointments'] = ['error' => $e->getMessage()];
        }

        return response()->json([
            'success' => true,
            'message' => 'AppointmentPlus synchronization completed.',
            'data' => $results,
        ]);
    }
}
