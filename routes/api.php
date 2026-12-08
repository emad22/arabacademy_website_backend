<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\TeacherController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\PageBuilderController;
use App\Http\Controllers\Api\Cms\ShortcodeController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Handle CORS preflight requests for all API routes
Route::options('{any}', fn() => response('', 204))->where('any', '.*');

Route::prefix('v1')->group(function () {
    // ------------------------------------------------------------------
    // Authentication (public, rate-limited)
    // ------------------------------------------------------------------
    Route::post('/auth/login', [\App\Http\Controllers\Api\AuthController::class, 'login'])
        ->middleware('throttle:10,1'); // 10 attempts per minute
    Route::post('/auth/forgot-password', [\App\Http\Controllers\Api\AuthController::class, 'forgotPassword'])
        ->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [\App\Http\Controllers\Api\AuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me',          [\App\Http\Controllers\Api\AuthController::class, 'me']);
        Route::post('/auth/logout',     [\App\Http\Controllers\Api\AuthController::class, 'logout']);
        Route::post('/auth/logout-all', [\App\Http\Controllers\Api\AuthController::class, 'logoutAll']);
    });

    // ------------------------------------------------------------------
    // Public Booking API (Secure, decoupled, sanitized)
    // ------------------------------------------------------------------
    Route::prefix('public/booking')->group(function () {
        Route::get('/services',      [\App\Http\Controllers\Api\PublicBookingController::class, 'services']);
        Route::get('/teachers',      [\App\Http\Controllers\Api\PublicBookingController::class, 'teachers']);
        Route::get('/availability',  [\App\Http\Controllers\Api\PublicBookingController::class, 'availability']);
        Route::post('/',             [\App\Http\Controllers\Api\PublicBookingController::class, 'book'])
            ->middleware('throttle:5,1'); // max 5 bookings per minute per IP
    });

    // ------------------------------------------------------------------
    // Protected Management Modules (Require Sanctum Authentication + Staff/Admin Role)
    // Prevents public or student-role leakage of student/customer PII, notes, raw data.
    // ------------------------------------------------------------------
    Route::middleware(['auth:sanctum', 'role:super_admin|admin|editor|supervisor'])->group(function () {
        // Calendar Management
        Route::get('/calendar/teachers',                               [CalendarController::class, 'teachers']);
        Route::get('/calendar/slots',                                  [CalendarController::class, 'slots']);
        Route::get('/calendar',                                        [CalendarController::class, 'calendar']);
        Route::post('/calendar/book',                                  [CalendarController::class, 'book']);
        Route::match(['put', 'post'], '/calendar/teachers/{teacher}/working-hours', [CalendarController::class, 'updateWorkingHours']);

        // AppointmentPlus Hub
        Route::get('/appointment-plus/status',                         [\App\Http\Controllers\Api\AppointmentPlusStatusController::class, 'status']);
        Route::post('/appointment-plus/sync-all',                       [\App\Http\Controllers\Api\AppointmentPlusStatusController::class, 'syncAll']);

        // Teachers Module
        Route::get('/teachers',                                        [TeacherController::class, 'index']);
        Route::get('/teachers/{teacher}',                              [TeacherController::class, 'show']);
        Route::post('/teachers',                                       [TeacherController::class, 'store']);
        Route::post('/teachers/sync',                                  [TeacherController::class, 'sync']);
        Route::match(['put', 'patch'], '/teachers/{teacher}',          [TeacherController::class, 'update']);
        Route::match(['put', 'post'], '/teachers/{teacher}/working-hours', [TeacherController::class, 'updateWorkingHours']);

        // Customers Module
        Route::get('/customers',                                       [CustomerController::class, 'index']);
        Route::get('/customers/{customer}',                            [CustomerController::class, 'show']);
        Route::post('/customers',                                      [CustomerController::class, 'store']);
        Route::post('/customers/sync',                                 [CustomerController::class, 'sync']);
        Route::match(['put', 'patch'], '/customers/{customer}',        [CustomerController::class, 'update']);

        // Services Module
        Route::get('/services',                                        [ServiceController::class, 'index']);
        Route::get('/services/{service}',                              [ServiceController::class, 'show']);
        Route::post('/services',                                       [ServiceController::class, 'store']);
        Route::post('/services/sync',                                  [ServiceController::class, 'sync']);
        Route::match(['put', 'patch'], '/services/{service}',          [ServiceController::class, 'update']);

        // Locations Module
        Route::get('/locations',                                       [LocationController::class, 'index']);
        Route::get('/locations/{location}',                            [LocationController::class, 'show']);
        Route::post('/locations/sync',                                 [LocationController::class, 'sync']);
    });

    // ------------------------------------------------------------------
    // Public CMS Delivery (Consumed by Next.js Frontend)
    // ------------------------------------------------------------------
    Route::get('/public/pages/{slug}',                    [\App\Http\Controllers\Api\PageController::class, 'publicShow'])
        ->where('slug', '.*'); // support nested slugs like about/team
    Route::get('/public/pages-v4/{slug}',                 [PageBuilderController::class, 'publicShow'])
        ->where('slug', '.*');
    Route::get('/public/menus/{location}',                [\App\Http\Controllers\Api\MenuController::class, 'showByLocation']);
    Route::get('/public/menus/{location}/html',           [\App\Http\Controllers\Api\MenuController::class, 'htmlByLocation']);
    Route::get('/public/posts',                           [\App\Http\Controllers\Api\PostController::class, 'index']);
    Route::get('/public/posts/{slug}',                    [\App\Http\Controllers\Api\PostController::class, 'show']);
    Route::get('/public/posts/{slug}/related',            [\App\Http\Controllers\Api\PostController::class, 'related']);
    Route::get('/public/posts/{slug}/comments',           [\App\Http\Controllers\Api\PostCommentController::class, 'indexForPost']);
    Route::post('/public/posts/{slug}/comments',          [\App\Http\Controllers\Api\PostCommentController::class, 'store'])
        ->middleware('throttle:10,5'); // 10 comments per 5 minutes
    Route::get('/public/post-categories',                 [\App\Http\Controllers\Api\PostController::class, 'categories']);
    Route::get('/public/faqs',                            [\App\Http\Controllers\Api\FaqController::class, 'index']);
    Route::get('/public/testimonials',                    [\App\Http\Controllers\Api\TestimonialController::class, 'index']);
    Route::get('/public/courses',                         [\App\Http\Controllers\Api\CourseController::class, 'index']);
    Route::get('/public/courses/{slug}',                  [\App\Http\Controllers\Api\CourseController::class, 'show']);
    Route::get('/public/coupons/validate',                [\App\Http\Controllers\Api\CouponController::class, 'validateCoupon'])
        ->middleware('throttle:30,1');
    Route::get('/public/settings',                        [\App\Http\Controllers\Api\SettingController::class, 'publicIndex']);
    Route::get('/public/redirects',                       [\App\Http\Controllers\Api\SettingController::class, 'publicRedirects']);
    Route::get('/public/sitemap-data',                    [\App\Http\Controllers\Api\PageController::class, 'publicSitemap']);
    Route::post('/public/forms/submit',                   [\App\Http\Controllers\Api\FormSubmissionController::class, 'submit'])
        ->middleware('throttle:5,1'); // 5 form submissions per minute

    // ------------------------------------------------------------------
    // Admin CMS Management (Protected: requires valid Sanctum token)
    // Spatie 'permission' middleware enforces capability-based access.
    // super_admin bypasses all checks via Gate::before.
    // ------------------------------------------------------------------
    Route::prefix('cms')->middleware(['auth:sanctum'])->group(function () {
        // CMS Dashboard Stats & Quick Draft
        Route::get('/dashboard/stats',                    [\App\Http\Controllers\Api\CmsDashboardController::class, 'stats'])
            ->middleware('permission:pages.view');
        Route::post('/dashboard/quick-draft',             [\App\Http\Controllers\Api\CmsDashboardController::class, 'quickDraft'])
            ->middleware('permission:posts.create');

        // Form Submissions (Messages & Inquiries)
        Route::get('/form-submissions',                   [\App\Http\Controllers\Api\FormSubmissionController::class, 'index'])
            ->middleware('permission:forms.view');
        Route::get('/form-submissions/{id}',              [\App\Http\Controllers\Api\FormSubmissionController::class, 'show'])
            ->middleware('permission:forms.view');
        Route::patch('/form-submissions/{id}/status',     [\App\Http\Controllers\Api\FormSubmissionController::class, 'updateStatus'])
            ->middleware('permission:forms.edit');
        Route::delete('/form-submissions/{id}',           [\App\Http\Controllers\Api\FormSubmissionController::class, 'destroy'])
            ->middleware('permission:forms.delete');

        // Pages & Sections Builder
        Route::get('/pages',                              [\App\Http\Controllers\Api\PageController::class, 'index'])
            ->middleware('permission:pages.view');
        Route::post('/pages',                             [\App\Http\Controllers\Api\PageController::class, 'store'])
            ->middleware('permission:pages.create');
        Route::get('/pages/{page}',                       [\App\Http\Controllers\Api\PageController::class, 'show'])
            ->middleware('permission:pages.view');
        Route::match(['put', 'patch'], '/pages/{page}',   [\App\Http\Controllers\Api\PageController::class, 'update'])
            ->middleware('permission:pages.edit');
        Route::get('/pages/{page}/history',               [\App\Http\Controllers\Api\PageController::class, 'history'])
            ->middleware('permission:pages.view');
        Route::post('/pages/{page}/history/{revision}/restore', [\App\Http\Controllers\Api\PageController::class, 'restoreRevision'])
            ->middleware('permission:pages.restore');
        Route::delete('/pages/{page}',                    [\App\Http\Controllers\Api\PageController::class, 'destroy'])
            ->middleware('permission:pages.delete');
        Route::post('/pages/{id}/duplicate',              [\App\Http\Controllers\Api\PageController::class, 'duplicate'])
            ->middleware('permission:pages.create');
        Route::post('/pages/{id}/sections',               [\App\Http\Controllers\Api\PageController::class, 'saveSections'])
            ->middleware('permission:pages.edit');

        // Page Builder V4 endpoints
        Route::get('/pages/{page}/builder',               [PageBuilderController::class, 'show'])
            ->middleware('permission:pages.view');
        Route::put('/pages/{page}/builder',               [PageBuilderController::class, 'update'])
            ->middleware('permission:pages.edit');
        Route::post('/pages/{page}/publish',              [PageBuilderController::class, 'publish'])
            ->middleware('permission:pages.publish');
        Route::post('/pages/{page}/unpublish',            [PageBuilderController::class, 'unpublish'])
            ->middleware('permission:pages.publish');
        Route::get('/pages/{page}/revisions',             [PageBuilderController::class, 'revisions'])
            ->middleware('permission:pages.view');
        Route::post('/pages/{page}/revisions/{revision}/restore', [PageBuilderController::class, 'restoreRevision'])
            ->middleware('permission:pages.restore');
        Route::post('/pages/{page}/preview-token',        [PageBuilderController::class, 'previewToken'])
            ->middleware('permission:pages.view');

        // Shortcodes
        Route::get('/shortcodes',                         [ShortcodeController::class, 'index'])
            ->middleware('permission:pages.view');
        Route::post('/shortcodes/preview',                [ShortcodeController::class, 'preview'])
            ->middleware('permission:pages.view');
        Route::post('/shortcodes/resolve',                [ShortcodeController::class, 'preview'])
            ->middleware('permission:pages.view');

        // Menus
        Route::get('/menus/link-targets',                 [\App\Http\Controllers\Api\MenuController::class, 'linkTargets'])
            ->middleware('permission:menus.view');
        Route::get('/menus',                              [\App\Http\Controllers\Api\MenuController::class, 'index'])
            ->middleware('permission:menus.view');
        Route::post('/menus',                             [\App\Http\Controllers\Api\MenuController::class, 'store'])
            ->middleware('permission:menus.create');
        Route::get('/menus/{id}',                         [\App\Http\Controllers\Api\MenuController::class, 'show'])
            ->whereNumber('id')
            ->middleware('permission:menus.view');
        Route::match(['put', 'patch'], '/menus/{id}',     [\App\Http\Controllers\Api\MenuController::class, 'update'])
            ->whereNumber('id')
            ->middleware('permission:menus.edit');
        Route::delete('/menus/{id}',                      [\App\Http\Controllers\Api\MenuController::class, 'destroy'])
            ->whereNumber('id')
            ->middleware('permission:menus.delete');
        Route::post('/menus/{id}/items',                  [\App\Http\Controllers\Api\MenuController::class, 'saveItems'])
            ->whereNumber('id')
            ->middleware('permission:menus.edit');

        // Posts / Blog
        Route::get('/posts',                              [\App\Http\Controllers\Api\PostController::class, 'index'])
            ->middleware('permission:posts.view');
        Route::post('/posts',                             [\App\Http\Controllers\Api\PostController::class, 'store'])
            ->middleware('permission:posts.create');
        Route::get('/posts/{slug}',                       [\App\Http\Controllers\Api\PostController::class, 'show'])
            ->middleware('permission:posts.view');
        Route::match(['put', 'patch'], '/posts/{slug}',   [\App\Http\Controllers\Api\PostController::class, 'update'])
            ->middleware('permission:posts.edit');
        Route::delete('/posts/{slug}',                    [\App\Http\Controllers\Api\PostController::class, 'destroy'])
            ->middleware('permission:posts.delete');

        // Post Categories
        Route::get('/post-categories',                                  [\App\Http\Controllers\Api\PostController::class, 'categories'])
            ->middleware('permission:posts.view');
        Route::post('/post-categories',                                 [\App\Http\Controllers\Api\PostController::class, 'storeCategory'])
            ->middleware('permission:posts.create');
        Route::match(['put', 'patch'], '/post-categories/{id}',         [\App\Http\Controllers\Api\PostController::class, 'updateCategory'])
            ->middleware('permission:posts.edit');
        Route::delete('/post-categories/{id}',                          [\App\Http\Controllers\Api\PostController::class, 'destroyCategory'])
            ->middleware('permission:posts.delete');

        // Post Comments Moderation
        Route::get('/comments',                           [\App\Http\Controllers\Api\PostCommentController::class, 'index'])
            ->middleware('permission:posts.edit');
        Route::patch('/comments/{id}/status',             [\App\Http\Controllers\Api\PostCommentController::class, 'updateStatus'])
            ->middleware('permission:posts.edit');
        Route::delete('/comments/{id}',                   [\App\Http\Controllers\Api\PostCommentController::class, 'destroy'])
            ->middleware('permission:posts.delete');

        // FAQs Management
        Route::get('/faqs',                               [\App\Http\Controllers\Api\FaqController::class, 'index'])
            ->middleware('permission:faqs.view');
        Route::post('/faqs',                              [\App\Http\Controllers\Api\FaqController::class, 'store'])
            ->middleware('permission:faqs.create');
        Route::get('/faqs/{faq}',                         [\App\Http\Controllers\Api\FaqController::class, 'show'])
            ->middleware('permission:faqs.view');
        Route::match(['put', 'patch'], '/faqs/{faq}',     [\App\Http\Controllers\Api\FaqController::class, 'update'])
            ->middleware('permission:faqs.edit');
        Route::patch('/faqs/{faq}/toggle-status',         [\App\Http\Controllers\Api\FaqController::class, 'toggleStatus'])
            ->middleware('permission:faqs.edit');
        Route::delete('/faqs/{faq}',                      [\App\Http\Controllers\Api\FaqController::class, 'destroy'])
            ->middleware('permission:faqs.delete');

        // Testimonials Management
        Route::get('/testimonials',                       [\App\Http\Controllers\Api\TestimonialController::class, 'index'])
            ->middleware('permission:testimonials.view');
        Route::post('/testimonials',                      [\App\Http\Controllers\Api\TestimonialController::class, 'store'])
            ->middleware('permission:testimonials.create');
        Route::get('/testimonials/{testimonial}',         [\App\Http\Controllers\Api\TestimonialController::class, 'show'])
            ->middleware('permission:testimonials.view');
        Route::match(['put', 'patch'], '/testimonials/{testimonial}', [\App\Http\Controllers\Api\TestimonialController::class, 'update'])
            ->middleware('permission:testimonials.edit');
        Route::patch('/testimonials/{testimonial}/toggle-status',     [\App\Http\Controllers\Api\TestimonialController::class, 'toggleStatus'])
            ->middleware('permission:testimonials.edit');
        Route::delete('/testimonials/{testimonial}',      [\App\Http\Controllers\Api\TestimonialController::class, 'destroy'])
            ->middleware('permission:testimonials.delete');

        // Courses Management
        Route::get('/courses',                            [\App\Http\Controllers\Api\CourseController::class, 'index'])
            ->middleware('permission:courses.view');
        Route::post('/courses',                           [\App\Http\Controllers\Api\CourseController::class, 'store'])
            ->middleware('permission:courses.create');
        Route::get('/courses/{course}',                   [\App\Http\Controllers\Api\CourseController::class, 'show'])
            ->middleware('permission:courses.view');
        Route::match(['put', 'patch'], '/courses/{course}', [\App\Http\Controllers\Api\CourseController::class, 'update'])
            ->middleware('permission:courses.edit');
        Route::patch('/courses/{course}/toggle-featured', [\App\Http\Controllers\Api\CourseController::class, 'toggleFeatured'])
            ->middleware('permission:courses.edit');
        Route::delete('/courses/{course}',                [\App\Http\Controllers\Api\CourseController::class, 'destroy'])
            ->middleware('permission:courses.delete');
        Route::post('/courses/{course}/scorm-package',   [\App\Http\Controllers\Api\ScormUploadController::class, 'upload'])
            ->middleware('permission:courses.edit');
        Route::delete('/courses/{course}/scorm-package', [\App\Http\Controllers\Api\ScormUploadController::class, 'delete'])
            ->middleware('permission:courses.edit');

        // Lessons Management
        Route::get('/lessons',                            [\App\Http\Controllers\Api\CourseLessonController::class, 'index'])
            ->middleware('permission:courses.view');
        Route::post('/lessons',                           [\App\Http\Controllers\Api\CourseLessonController::class, 'store'])
            ->middleware('permission:courses.create');
        Route::match(['put', 'patch'], '/lessons/{lesson}', [\App\Http\Controllers\Api\CourseLessonController::class, 'update'])
            ->middleware('permission:courses.edit');
        Route::delete('/lessons/{lesson}',                [\App\Http\Controllers\Api\CourseLessonController::class, 'destroy'])
            ->middleware('permission:courses.delete');

        // Coupons Management
        Route::get('/coupons',                            [\App\Http\Controllers\Api\CouponController::class, 'index'])
            ->middleware('permission:coupons.view');
        Route::post('/coupons',                           [\App\Http\Controllers\Api\CouponController::class, 'store'])
            ->middleware('permission:coupons.create');
        Route::match(['put', 'patch'], '/coupons/{coupon}', [\App\Http\Controllers\Api\CouponController::class, 'update'])
            ->middleware('permission:coupons.edit');
        Route::patch('/coupons/{coupon}/toggle-status',   [\App\Http\Controllers\Api\CouponController::class, 'toggleStatus'])
            ->middleware('permission:coupons.edit');
        Route::delete('/coupons/{coupon}',                [\App\Http\Controllers\Api\CouponController::class, 'destroy'])
            ->middleware('permission:coupons.delete');

        // Media Library
        Route::get('/media',                              [\App\Http\Controllers\Api\MediaController::class, 'index'])
            ->middleware('permission:media.view');
        Route::post('/media/upload',                      [\App\Http\Controllers\Api\MediaController::class, 'upload'])
            ->middleware('permission:media.upload');
        Route::delete('/media/{id}',                      [\App\Http\Controllers\Api\MediaController::class, 'destroy'])
            ->middleware('permission:media.delete');

        // Page Templates Library
        Route::get('/templates',                          [\App\Http\Controllers\Api\PageTemplateController::class, 'index'])
            ->middleware('permission:pages.view');
        Route::post('/templates',                         [\App\Http\Controllers\Api\PageTemplateController::class, 'store'])
            ->middleware('permission:pages.create');
        Route::get('/templates/{id}',                     [\App\Http\Controllers\Api\PageTemplateController::class, 'show'])
            ->middleware('permission:pages.view');
        Route::delete('/templates/{id}',                  [\App\Http\Controllers\Api\PageTemplateController::class, 'destroy'])
            ->middleware('permission:pages.delete');
    });

    // ------------------------------------------------------------------
    // Super Admin only: Users, Settings, Setup
    // ------------------------------------------------------------------
    Route::prefix('cms')->middleware(['auth:sanctum', 'permission:users.view'])->group(function () {
        // Users & Roles Management
        Route::get('/users',                              [UserController::class, 'index']);
        Route::get('/users/{id}',                        [UserController::class, 'show']);

        Route::post('/users',                             [UserController::class, 'store'])
            ->middleware('permission:users.create');
        Route::match(['put', 'patch'], '/users/{id}',    [UserController::class, 'update'])
            ->middleware('permission:users.edit');
        Route::patch('/users/{id}/roles',                [UserController::class, 'assignRoles'])
            ->middleware('permission:users.assign-roles');
        Route::patch('/users/{id}/toggle-status',        [UserController::class, 'toggleStatus'])
            ->middleware('permission:users.edit');
        Route::delete('/users/{id}',                     [UserController::class, 'destroy'])
            ->middleware('permission:users.delete');

        // Settings (admin read + write — secrets masked by controller)
        Route::get('/settings',                          [\App\Http\Controllers\Api\SettingController::class, 'adminIndex'])
            ->middleware('permission:settings.view');
        Route::post('/settings',                         [\App\Http\Controllers\Api\SettingController::class, 'update'])
            ->middleware('permission:settings.edit');

        // Setup endpoint — local/staging only, gated by app env
        Route::post('/setup',                            [\App\Http\Controllers\Api\SetupController::class, 'setupCms']);
    });

    // ------------------------------------------------------------------
    // LMS Module (Completely Isolated: for Flutter Mobile App & Student Portal)
    // Zero impact on CMS Marketing Pages, Sections, Builder, or Menus.
    // ------------------------------------------------------------------
    // Student Authentication (Public)
    Route::post('/lms/auth/login', [\App\Http\Controllers\Api\Lms\LmsAuthController::class, 'login'])
        ->middleware('throttle:10,1');
    Route::post('/lms/auth/register', [\App\Http\Controllers\Api\Lms\LmsAuthController::class, 'register'])
        ->middleware('throttle:5,1');

    Route::prefix('lms')->middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me',              [\App\Http\Controllers\Api\Lms\LmsAuthController::class, 'me']);

        // Enrolled Courses & Details
        Route::get('/my-courses',           [\App\Http\Controllers\Api\Lms\LmsCourseController::class, 'myCourses']);
        Route::get('/courses/{id}',         [\App\Http\Controllers\Api\Lms\LmsCourseController::class, 'show']);

        // SCORM / Storyline Player Launch & CMI State Tracking
        Route::get('/courses/{id}/launch',  [\App\Http\Controllers\Api\Lms\LmsScormController::class, 'launch']);
        Route::get('/scorm/{id}/track',     [\App\Http\Controllers\Api\Lms\LmsScormController::class, 'getTrack']);
        Route::post('/scorm/{id}/track',    [\App\Http\Controllers\Api\Lms\LmsScormController::class, 'saveTrack']);

        // Student Certificates
        Route::get('/certificates',         [\App\Http\Controllers\Api\Lms\LmsCertificateController::class, 'index']);
    });
});