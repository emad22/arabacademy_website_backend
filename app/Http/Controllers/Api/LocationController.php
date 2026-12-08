<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Services\AppointmentPlus\LocationSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class LocationController extends Controller
{
    /**
     * List all locations.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Location::query();

            if ($request->filled('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->filled('search')) {
                $s = trim($request->search);
                $query->where(function ($q) use ($s) {
                    $q->where('name',    'like', "%{$s}%")
                      ->orWhere('city',  'like', "%{$s}%")
                      ->orWhere('email', 'like', "%{$s}%");
                });
            }

            $locations = $query->orderBy('sort_order')->orderBy('name')->get();

            return response()->json([
                'success' => true,
                'data'    => $locations,
                'meta'    => ['count' => $locations->count()],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Failed to load locations.'], 500);
        }
    }

    /**
     * Get single location.
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $location = Location::where('id', $id)
                ->orWhere('appointment_plus_location_id', $id)
                ->firstOrFail();

            return response()->json(['success' => true, 'data' => $location]);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Location not found.'], 404);
        }
    }

    /**
     * Sync locations from AppointmentPlus.
     */
    public function sync(LocationSyncService $syncService): JsonResponse
    {
        try {
            $summary = $syncService->sync();
            return response()->json([
                'success' => true,
                'message' => 'Locations synced from AppointmentPlus.',
                'data'    => $summary,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Sync failed: ' . $e->getMessage()], 500);
        }
    }
}
