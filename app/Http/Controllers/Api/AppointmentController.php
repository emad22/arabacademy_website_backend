<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AppointmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'start_date' => [
                    'required',
                    'date_format:Y-m-d',
                ],

                'end_date' => [
                    'required',
                    'date_format:Y-m-d',
                    'after_or_equal:start_date',
                ],

                'teacher_id' => [
                    'nullable',
                    'integer',
                    'exists:teachers,id',
                ],
            ]);

            $query = Appointment::query()
                ->with('teacher')
                ->whereBetween(
                    'appointment_date',
                    [
                        $validated['start_date'],
                        $validated['end_date'],
                    ]
                )
                ->orderBy('appointment_date')
                ->orderBy('start_minutes');

            if (! empty($validated['teacher_id'])) {
                $query->where(
                    'teacher_id',
                    $validated['teacher_id']
                );
            }

            $appointments = $query->get();

            return response()->json([
                'success' => true,

                'data' => $appointments->map(
                    function (Appointment $appointment) {
                        return [
                            'id' => $appointment->id,

                            'appointment_plus_id'
                                => $appointment->appointment_plus_id,

                            'global_id'
                                => $appointment->global_id,

                            'teacher' => [
                                'id'
                                    => $appointment->teacher?->id,

                                'employee_id'
                                    => $appointment->employee_id,

                                'name'
                                    => $appointment->teacher?->display_name
                                    ?: $appointment->teacher?->full_name,
                            ],

                            'student' => [
                                'customer_id'
                                    => $appointment->customer_id,

                                'first_name'
                                    => $appointment->customer_first_name,

                                'middle_name'
                                    => $appointment->customer_middle_name,

                                'last_name'
                                    => $appointment->customer_last_name,

                                'name'
                                    => $appointment->customer_name,

                                'email'
                                    => $appointment->customer_email,
                            ],

                            'service' => [
                                'id'
                                    => $appointment->service_id,

                                'name'
                                    => $appointment->service_name,
                            ],

                            'date'
                                => $appointment->appointment_date
                                    ?->format('Y-m-d'),

                            'start_time'
                                => $appointment->start_time,

                            'end_time'
                                => $appointment->end_time,

                            'status' => [
                                'id'
                                    => $appointment->status_id,

                                'description'
                                    => $appointment->status_description,

                                'type'
                                    => $appointment->status_type,
                            ],

                            'recurrence_id'
                                => $appointment->recurrence_id,

                            'timezone' => [
                                'name'
                                    => $appointment->timezone,

                                'utc_offset'
                                    => $appointment->utc_offset,

                                'abbreviation'
                                    => $appointment->timezone_abbreviation,
                            ],
                        ];
                    }
                )->values(),

                'meta' => [
                    'count' => $appointments->count(),
                    'source' => 'AppointmentPlus',
                    'storage' => 'local_cache',
                ],
            ]);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load appointments.',
                'error' => config('app.debug')
                    ? $e->getMessage()
                    : null,
            ], 500);
        }
    }
}