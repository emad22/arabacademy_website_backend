<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\AppointmentPlus\CustomerSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class CustomerController extends Controller
{
    /**
     * List all customers with search + filter support.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Customer::query();

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $s = trim($request->search);
            // Properly grouped orWhere so folder filter isn't broken
            $query->where(function ($q) use ($s) {
                $q->where('first_name',  'like', "%{$s}%")
                  ->orWhere('last_name',  'like', "%{$s}%")
                  ->orWhere('email',      'like', "%{$s}%")
                  ->orWhere('cell_phone', 'like', "%{$s}%")
                  ->orWhere('appointment_plus_customer_id', 'like', "%{$s}%");
            });
        }

        // Cap per_page to prevent unbounded queries
        $perPage   = min((int) $request->get('per_page', 50), 200);
        $customers = $query->orderBy('ap_created_at', 'desc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data'    => $customers->items(),
            'meta'    => [
                'total'        => $customers->total(),
                'per_page'     => $customers->perPage(),
                'current_page' => $customers->currentPage(),
                'last_page'    => $customers->lastPage(),
            ],
        ]);
    }

    /**
     * Get single customer by ID.
     */
    public function show(int|string $id): JsonResponse
    {
        $customer = Customer::where('id', $id)
            ->orWhere('appointment_plus_customer_id', $id)
            ->firstOrFail();

        return response()->json(['success' => true, 'data' => $customer]);
    }

    /**
     * Create a new customer locally.
     * Note: AP c_id should come from AP sync, not be hardcoded.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'first_name'  => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name'   => ['required', 'string', 'max:100'],
            'email'       => ['nullable', 'email', 'max:150'],
            'cell_phone'  => ['nullable', 'string', 'max:50'],
            'work_phone'  => ['nullable', 'string', 'max:50'],
            'home_phone'  => ['nullable', 'string', 'max:50'],
            'address'     => ['nullable', 'string', 'max:500'],
            'city'        => ['nullable', 'string', 'max:100'],
            'country'     => ['nullable', 'string', 'max:100'],
            'birth_date'  => ['nullable', 'date'],
            'gender'      => ['nullable', 'in:male,female,other'],
            'notes'       => ['nullable', 'string', 'max:2000'],
            'status'      => ['nullable', 'in:Active,Inactive'],
        ]);

        $customer = Customer::create(array_merge($validated, [
            // appointment_plus_c_id should be populated by AP sync, not hardcoded
            'status' => $validated['status'] ?? 'Active',
        ]));

        return response()->json([
            'success' => true,
            'message' => 'Customer created successfully.',
            'data'    => $customer,
        ], 201);
    }

    /**
     * Update a customer.
     */
    public function update(Request $request, int|string $id): JsonResponse
    {
        $customer = Customer::where('id', $id)
            ->orWhere('appointment_plus_customer_id', $id)
            ->firstOrFail();

        $validated = $request->validate([
            // 'sometimes' means only validate/update if key is present in request
            'first_name'  => ['sometimes', 'required', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name'   => ['sometimes', 'required', 'string', 'max:100'],
            'email'       => ['sometimes', 'nullable', 'email', 'max:150'],
            'cell_phone'  => ['sometimes', 'nullable', 'string', 'max:50'],
            'work_phone'  => ['sometimes', 'nullable', 'string', 'max:50'],
            'home_phone'  => ['sometimes', 'nullable', 'string', 'max:50'],
            'address'     => ['sometimes', 'nullable', 'string', 'max:500'],
            'city'        => ['sometimes', 'nullable', 'string', 'max:100'],
            'country'     => ['sometimes', 'nullable', 'string', 'max:100'],
            'birth_date'  => ['sometimes', 'nullable', 'date'],
            'gender'      => ['sometimes', 'nullable', 'in:male,female,other'],
            'notes'       => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status'      => ['sometimes', 'nullable', 'in:Active,Inactive'],
        ]);

        $customer->fill($validated)->save();

        return response()->json([
            'success' => true,
            'message' => 'Customer updated successfully.',
            'data'    => $customer,
        ]);
    }

    /**
     * Trigger sync from AppointmentPlus.
     */
    public function sync(CustomerSyncService $syncService): JsonResponse
    {
        try {
            $summary = $syncService->sync();
            return response()->json([
                'success' => true,
                'message' => 'Customers synced from AppointmentPlus.',
                'data'    => $summary,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Sync failed. Check server logs for details.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
