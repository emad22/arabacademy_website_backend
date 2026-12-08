<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Booking\PublicBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class PublicBookingController extends Controller
{
    public function __construct(
        private PublicBookingService $bookingService
    ) {}

    /**
     * GET /api/v1/public/booking/services
     * Returns services available for public booking / free trial.
     */
    public function services(): JsonResponse
    {
        try {
            $services = $this->bookingService->getServices();

            return response()->json([
                'success' => true,
                'data'    => $services,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to fetch booking services.',
            ], 500);
        }
    }

    /**
     * GET /api/v1/public/booking/teachers?service={id}
     * Returns public teacher profiles (strictly sanitized).
     */
    public function teachers(Request $request): JsonResponse
    {
        try {
            $serviceId = $request->query('service');
            $teachers = $this->bookingService->getTeachers(
                serviceId: $serviceId ? (int) $serviceId : null
            );

            return response()->json([
                'success' => true,
                'data'    => $teachers,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to fetch teachers.',
            ], 500);
        }
    }

    /**
     * GET /api/v1/public/booking/availability?service=&teacher=&from=&days=14
     * Returns open dates and slots (cached 60s).
     */
    public function availability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service' => ['required'],
            'teacher' => ['nullable'],
            'from'    => ['nullable', 'date_format:Y-m-d'],
            'days'    => ['nullable', 'integer', 'min:1', 'max:14'],
        ]);

        try {
            $result = $this->bookingService->getAvailability(
                serviceId: $validated['service'],
                teacherId: $validated['teacher'] ?? null,
                fromDate:  $validated['from'] ?? null,
                days:      (int) ($validated['days'] ?? 14)
            );

            return response()->json([
                'success' => true,
                'data'    => $result,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Unable to load open slots from scheduling system.',
            ], 500);
        }
    }

    /**
     * POST /api/v1/public/booking
     * Books a lesson slot atomically with AppointmentPlus.
     */
    public function book(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_id'    => ['required'],
            'teacher_id'    => ['nullable'],
            'date'          => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time'    => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'first_name'    => ['required', 'string', 'max:100'],
            'last_name'     => ['nullable', 'string', 'max:100'],
            'student_email' => ['required', 'email:rfc,dns', 'max:150'],
            'student_phone' => ['required', 'string', 'max:30'],
            'notes'         => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $booking = $this->bookingService->book($validated);

            return response()->json([
                'success' => true,
                'message' => 'Your lesson has been confirmed successfully!',
                'data'    => $booking,
            ], 201);

        } catch (RuntimeException $e) {
            // Conflict (slot taken) or business rule violation (e.g. duplicate free trial)
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 409);

        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred while booking. Please try again.',
                'error'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
