<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles & permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // ─────────────────────────────────────────────────────────────────────
        // 1. DEFINE ALL PERMISSIONS  (resource.action)
        // ─────────────────────────────────────────────────────────────────────
        $permissions = [

            // ── CMS / Pages ──────────────────────────────────────────────────
            'pages.view',
            'pages.create',
            'pages.edit',
            'pages.delete',
            'pages.publish',       // publish / unpublish
            'pages.restore',       // restore revision

            // ── CMS / Menus ──────────────────────────────────────────────────
            'menus.view',
            'menus.create',
            'menus.edit',
            'menus.delete',

            // ── CMS / Posts & Blog ───────────────────────────────────────────
            'posts.view',
            'posts.create',
            'posts.edit',
            'posts.delete',

            // ── CMS / FAQs ───────────────────────────────────────────────────
            'faqs.view',
            'faqs.create',
            'faqs.edit',
            'faqs.delete',

            // ── CMS / Testimonials ───────────────────────────────────────────
            'testimonials.view',
            'testimonials.create',
            'testimonials.edit',
            'testimonials.delete',

            // ── CMS / Courses & Lessons ──────────────────────────────────────
            'courses.view',
            'courses.create',
            'courses.edit',
            'courses.delete',

            // ── CMS / Coupons ────────────────────────────────────────────────
            'coupons.view',
            'coupons.create',
            'coupons.edit',
            'coupons.delete',

            // ── CMS / Forms & Inquiries ──────────────────────────────────────
            'forms.view',
            'forms.edit',
            'forms.delete',

            // ── Media Library ────────────────────────────────────────────────
            'media.view',
            'media.upload',
            'media.delete',

            // ── Settings ─────────────────────────────────────────────────────
            'settings.view',
            'settings.edit',

            // ── Users ────────────────────────────────────────────────────────
            'users.view',
            'users.create',
            'users.edit',
            'users.delete',
            'users.assign-roles',  // ONLY super_admin

            // ── Appointments (booking system) ─────────────────────────────────
            'appointments.view-all',   // see every booking
            'appointments.view-own',   // teacher sees own schedule
            'appointments.create',
            'appointments.edit',
            'appointments.cancel',
            'appointments.manage',     // full CRUD (admin+)

            // ── Students ─────────────────────────────────────────────────────
            'students.view-all',
            'students.view-own',       // student sees their own record
            'students.create',
            'students.edit',
            'students.delete',

            // ── Teachers ─────────────────────────────────────────────────────
            'teachers.view',
            'teachers.create',
            'teachers.edit',
            'teachers.delete',

            // ── Financial / Payments ─────────────────────────────────────────
            // Note: supervisor has NO financial permissions (by design)
            'payments.view',
            'payments.create',
            'payments.edit',
            'payments.refund',

            // ── Reports & Analytics ──────────────────────────────────────────
            'reports.view',
            'reports.export',

            // ── Academic Quality (Supervisor-specific) ───────────────────────
            'academic.view',
            'academic.edit',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        // ─────────────────────────────────────────────────────────────────────
        // 2. CREATE ROLES & ASSIGN PERMISSIONS
        // ─────────────────────────────────────────────────────────────────────

        // ── super_admin ──────────────────────────────────────────────────────
        // Gets ALL permissions via Gate::before bypass — no explicit permissions needed.
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        // ── admin ────────────────────────────────────────────────────────────
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->syncPermissions([
            'pages.view', 'pages.create', 'pages.edit', 'pages.delete', 'pages.publish', 'pages.restore',
            'menus.view', 'menus.create', 'menus.edit', 'menus.delete',
            'posts.view', 'posts.create', 'posts.edit', 'posts.delete',
            'faqs.view', 'faqs.create', 'faqs.edit', 'faqs.delete',
            'testimonials.view', 'testimonials.create', 'testimonials.edit', 'testimonials.delete',
            'courses.view', 'courses.create', 'courses.edit', 'courses.delete',
            'coupons.view', 'coupons.create', 'coupons.edit', 'coupons.delete',
            'forms.view', 'forms.edit', 'forms.delete',
            'media.view', 'media.upload', 'media.delete',
            'settings.view', 'settings.edit',
            'users.view', 'users.create', 'users.edit', 'users.delete',
            // Note: users.assign-roles is NOT here — super_admin only
            'appointments.view-all', 'appointments.create', 'appointments.edit',
            'appointments.cancel', 'appointments.manage',
            'students.view-all', 'students.create', 'students.edit', 'students.delete',
            'teachers.view', 'teachers.create', 'teachers.edit', 'teachers.delete',
            'payments.view', 'payments.create', 'payments.edit', 'payments.refund',
            'reports.view', 'reports.export',
            'academic.view', 'academic.edit',
        ]);

        // ── editor ───────────────────────────────────────────────────────────
        $editor = Role::firstOrCreate(['name' => 'editor', 'guard_name' => 'web']);
        $editor->syncPermissions([
            'pages.view', 'pages.create', 'pages.edit', 'pages.publish', 'pages.restore',
            'menus.view', 'menus.create', 'menus.edit',
            'posts.view', 'posts.create', 'posts.edit',
            'faqs.view', 'faqs.create', 'faqs.edit',
            'testimonials.view', 'testimonials.create', 'testimonials.edit',
            'courses.view', 'courses.create', 'courses.edit',
            'forms.view',
            'media.view', 'media.upload',
        ]);

        // ── supervisor (Academic/Quality — NO financial access) ──────────────
        $supervisor = Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);
        $supervisor->syncPermissions([
            'appointments.view-all',
            'students.view-all',
            'teachers.view',
            'reports.view', 'reports.export',
            'academic.view', 'academic.edit',
        ]);

        // ── teacher ──────────────────────────────────────────────────────────
        $teacher = Role::firstOrCreate(['name' => 'teacher', 'guard_name' => 'web']);
        $teacher->syncPermissions([
            'appointments.view-own',
            'students.view-all',    // sees students in their classes (scope via policy)
        ]);

        // ── student ──────────────────────────────────────────────────────────
        $student = Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);
        $student->syncPermissions([
            'appointments.view-own',
            'students.view-own',
        ]);

        // ── parent / guardian ────────────────────────────────────────────────
        $parent = Role::firstOrCreate(['name' => 'parent', 'guard_name' => 'web']);
        $parent->syncPermissions([
            'appointments.view-own',   // sees their children's bookings (scope via policy)
            'students.view-own',
            'payments.view',           // sees payments for their children
        ]);

        $this->command->info('✅  Roles & permissions seeded successfully.');
    }
}
