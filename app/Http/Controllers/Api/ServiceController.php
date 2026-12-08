<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\AppointmentPlus\ServiceSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class ServiceController extends Controller
{
    /**
     * List all services with optional search and filter.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Service::query();

            if ($request->filled('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->filled('category')) {
                $query->where('category', $request->category);
            }

            if ($request->filled('search')) {
                $s = trim($request->search);
                $query->where(function ($q) use ($s) {
                    $q->where('name',        'like', "%{$s}%")
                      ->orWhere('description','like', "%{$s}%")
                      ->orWhere('category',   'like', "%{$s}%");
                });
            }

            $services = $query->orderBy('sort_order')->orderBy('name')->get();

            return response()->json([
                'success' => true,
                'data'    => $services,
                'meta'    => ['count' => $services->count()],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Failed to load services.'], 500);
        }
    }

    /**
     * Get single service by ID.
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $service = Service::where('id', $id)
                ->orWhere('appointment_plus_service_id', $id)
                ->firstOrFail();

            return response()->json(['success' => true, 'data' => $service]);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Service not found.'], 404);
        }
    }

    /**
     * Create a new service.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name'                 => ['required', 'string', 'max:200'],
                'description'          => ['nullable', 'string', 'max:2000'],
                'duration_minutes'     => ['nullable', 'integer', 'min:1'],
                'price'                => ['nullable', 'numeric', 'min:0'],
                'currency'             => ['nullable', 'string', 'max:10'],
                'color'                => ['nullable', 'string', 'max:20'],
                'category'             => ['nullable', 'string', 'max:100'],
                'allow_online_booking' => ['nullable', 'boolean'],
                'buffer_time_minutes'  => ['nullable', 'integer', 'min:0'],
                'sort_order'           => ['nullable', 'integer'],
                'status'               => ['nullable', 'in:Active,Inactive'],
            ]);

            $service = Service::create(array_merge($validated, [
                'appointment_plus_c_id' => '2080',
                'status' => $validated['status'] ?? 'Active',
            ]));

            return response()->json([
                'success' => true,
                'message' => 'Service created successfully.',
                'data'    => $service,
            ], 201);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Update a service.
     */
    public function update(Request $request, int|string $id): JsonResponse
    {
        try {
            $service = Service::where('id', $id)
                ->orWhere('appointment_plus_service_id', $id)
                ->firstOrFail();

            $validated = $request->validate([
                'name'                 => ['nullable', 'string', 'max:200'],
                'description'          => ['nullable', 'string', 'max:2000'],
                'duration_minutes'     => ['nullable', 'integer', 'min:1'],
                'price'                => ['nullable', 'numeric', 'min:0'],
                'color'                => ['nullable', 'string', 'max:20'],
                'category'             => ['nullable', 'string', 'max:100'],
                'allow_online_booking' => ['nullable', 'boolean'],
                'buffer_time_minutes'  => ['nullable', 'integer', 'min:0'],
                'sort_order'           => ['nullable', 'integer'],
                'status'               => ['nullable', 'in:Active,Inactive'],
            ]);

            $service->fill($validated)->save();

            return response()->json([
                'success' => true,
                'message' => 'Service updated.',
                'data'    => $service,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Sync services from AppointmentPlus.
     */
    public function sync(ServiceSyncService $syncService): JsonResponse
    {
        try {
            $summary = $syncService->sync();
            return response()->json([
                'success' => true,
                'message' => 'Services synced from AppointmentPlus.',
                'data'    => $summary,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Sync failed: ' . $e->getMessage()], 500);
        }
    }
}
