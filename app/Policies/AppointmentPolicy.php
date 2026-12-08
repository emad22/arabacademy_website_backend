<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;

/**
 * AppointmentPolicy
 *
 * Handles SCOPE (ownership) checks — WHO can see/touch WHICH appointment.
 * Capability checks (CAN they do the action at all?) happen via permissions.
 *
 * Gate::before() in AppServiceProvider grants super_admin all access automatically.
 */
class AppointmentPolicy
{
    /**
     * View-any: can the user list appointments?
     * - admin/supervisor → yes (all)
     * - teacher          → yes (their own schedule only, filtered in controller)
     * - student/parent   → yes (their own bookings only, filtered in controller)
     */
    public function viewAny(User $user): bool
    {
        return $user->canAny([
            'appointments.view-all',
            'appointments.view-own',
        ]);
    }

    /**
     * View a single appointment.
     * - admin/supervisor: always yes
     * - teacher: only their own sessions
     * - student: only their own bookings
     * - parent: only bookings for their children
     */
    public function view(User $user, Appointment $appointment): bool
    {
        if ($user->can('appointments.view-all')) {
            return true;
        }

        if ($user->can('appointments.view-own')) {
            // Teacher: appointment belongs to their teacher profile
            if ($user->hasRole('teacher') && $appointment->teacher_user_id === $user->id) {
                return true;
            }

            // Student: appointment belongs to them
            if ($user->hasRole('student') && $appointment->student_id !== null) {
                $student = $user->student; // User hasOne Student
                return $student && $appointment->student_id === $student->id;
            }

            // Parent: appointment belongs to one of their children
            if ($user->hasRole('parent')) {
                $childIds = $user->managedStudents()->pluck('students.id');
                return $appointment->student_id !== null
                    && $childIds->contains($appointment->student_id);
            }
        }

        return false;
    }

    /**
     * Create an appointment.
     */
    public function create(User $user): bool
    {
        return $user->can('appointments.create');
    }

    /**
     * Update an appointment.
     * Admin/supervisor: all; teacher: own sessions; student/parent: own (e.g. reschedule).
     */
    public function update(User $user, Appointment $appointment): bool
    {
        if ($user->can('appointments.manage')) {
            return true;
        }

        if ($user->can('appointments.edit')) {
            // Teacher may only edit their own sessions
            if ($user->hasRole('teacher')) {
                return $appointment->teacher_user_id === $user->id;
            }
            return true;
        }

        return false;
    }

    /**
     * Cancel (soft-delete) an appointment.
     */
    public function delete(User $user, Appointment $appointment): bool
    {
        if ($user->can('appointments.manage')) {
            return true;
        }

        // Student/parent can cancel their own booking
        if ($user->can('appointments.cancel')) {
            if ($user->hasRole('student')) {
                $student = $user->student;
                return $student && $appointment->student_id === $student->id;
            }
            if ($user->hasRole('parent')) {
                $childIds = $user->managedStudents()->pluck('students.id');
                return $childIds->contains($appointment->student_id);
            }
            return true;
        }

        return false;
    }

    public function restore(User $user, Appointment $appointment): bool
    {
        return $user->can('appointments.manage');
    }

    public function forceDelete(User $user, Appointment $appointment): bool
    {
        return $user->can('appointments.manage');
    }
}
