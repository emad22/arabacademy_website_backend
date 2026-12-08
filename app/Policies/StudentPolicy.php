<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

/**
 * StudentPolicy
 *
 * Enforces capability (permissions) + ownership scope:
 * - Admin / Supervisor: view-all, create, edit, delete
 * - Teacher: view students assigned to their classes
 * - Student: view/update their own profile
 * - Parent: view/update their managed children's profiles
 *
 * super_admin automatically bypasses via Gate::before.
 */
class StudentPolicy
{
    /**
     * Determine whether the user can view any students.
     */
    public function viewAny(User $user): bool
    {
        return $user->canAny([
            'students.view-all',
            'students.view-own',
        ]);
    }

    /**
     * Determine whether the user can view a specific student.
     */
    public function view(User $user, Student $student): bool
    {
        if ($user->can('students.view-all')) {
            return true;
        }

        if ($user->can('students.view-own')) {
            // Student viewing self
            if ($user->hasRole('student') && $student->user_id === $user->id) {
                return true;
            }

            // Parent viewing their linked child
            if ($user->hasRole('parent')) {
                return $user->managedStudents()->where('students.id', $student->id)->exists();
            }
        }

        return false;
    }

    /**
     * Determine whether the user can create students.
     */
    public function create(User $user): bool
    {
        return $user->can('students.create');
    }

    /**
     * Determine whether the user can update the student.
     */
    public function update(User $user, Student $student): bool
    {
        if ($user->can('students.edit')) {
            return true;
        }

        // Student editing own profile
        if ($user->hasRole('student') && $student->user_id === $user->id) {
            return true;
        }

        // Parent editing their child
        if ($user->hasRole('parent') && $user->managedStudents()->where('students.id', $student->id)->exists()) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the student.
     */
    public function delete(User $user, Student $student): bool
    {
        return $user->can('students.delete');
    }

    /**
     * Determine whether the user can restore the student.
     */
    public function restore(User $user, Student $student): bool
    {
        return $user->can('students.delete');
    }

    /**
     * Determine whether the user can permanently delete the student.
     */
    public function forceDelete(User $user, Student $student): bool
    {
        return $user->can('students.delete');
    }
}
