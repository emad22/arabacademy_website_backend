<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class FormSubmissionController extends Controller
{
    /**
     * Handle public form submissions from the website.
     * POST /api/v1/public/forms/submit
     */
    public function submit(Request $request): JsonResponse
    {
        // Simple honeypot anti-spam check
        if ($request->filled('_gotcha') || $request->filled('_honey')) {
            return response()->json([
                'success' => true,
                'message' => 'Thank you for your submission!',
            ]);
        }

        $formType = trim((string) $request->input('form_type', 'general'));
        if (empty($formType)) {
            $formType = 'general';
        }

        // Collect all submitted fields: accept both direct fields or nested 'data' object
        if ($request->has('data') && is_array($request->input('data'))) {
            $fields = $request->input('data');
        } else {
            $fields = $request->except([
                'form_type',
                'page_slug',
                '_gotcha',
                '_honey',
                '_token',
            ]);
        }

        // If JSON body was decoded directly into root or input
        if (empty($fields) && !empty($request->json()->all())) {
            $jsonFields = $request->json()->all();
            unset($jsonFields['form_type'], $jsonFields['page_slug'], $jsonFields['_gotcha'], $jsonFields['_honey'], $jsonFields['_token']);
            $fields = $jsonFields;
        }

        if (empty($fields)) {
            return response()->json([
                'success' => false,
                'message' => 'Please fill in the required form fields.',
            ], 422);
        }

        $pageSlug = $request->input('page_slug') ?? parse_url($request->header('referer', ''), PHP_URL_PATH);
        $pageSlug = ltrim((string) $pageSlug, '/');

        try {
            $submission = FormSubmission::create([
                'form_type'  => $formType,
                'page_slug'  => $pageSlug ?: null,
                'data'       => $fields,
                'status'     => 'new',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);

            // Determine friendly confirmation message based on form_type
            $successMessage = match ($formType) {
                'contact_us', 'contact'  => 'Thank you for contacting us! We have received your message and will get back to you shortly.',
                'newsletter'             => 'Thank you for subscribing to our newsletter!',
                'course_booking', 'booking' => 'Your trial lesson booking has been received! Our team will contact you soon.',
                default                  => 'Thank you! Your information has been submitted successfully.',
            };

            return response()->json([
                'success'    => true,
                'message'    => $successMessage,
                'submission_id' => $submission->id,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not process submission: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Admin: List form submissions with filtering and pagination.
     * GET /api/v1/cms/form-submissions
     */
    public function index(Request $request): JsonResponse
    {
        $query = FormSubmission::query()->latest();

        if ($request->filled('form_type')) {
            $query->where('form_type', $request->query('form_type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('search')) {
            $search = '%' . $request->query('search') . '%';
            $query->where(function ($q) use ($search) {
                $q->where('page_slug', 'like', $search)
                  ->orWhere('data', 'like', $search);
            });
        }

        $submissions = $query->paginate($request->integer('per_page', 20));

        // Counters for quick stats
        $counters = [
            'total'       => FormSubmission::count(),
            'new'         => FormSubmission::where('status', 'new')->count(),
            'contact_us'  => FormSubmission::whereIn('form_type', ['contact_us', 'contact'])->count(),
            'newsletter'  => FormSubmission::where('form_type', 'newsletter')->count(),
            'bookings'    => FormSubmission::whereIn('form_type', ['course_booking', 'booking'])->count(),
        ];

        return response()->json([
            'success'  => true,
            'data'     => $submissions,
            'counters' => $counters,
        ]);
    }

    /**
     * Admin: View submission details.
     * GET /api/v1/cms/form-submissions/{id}
     */
    public function show(int $id): JsonResponse
    {
        $submission = FormSubmission::findOrFail($id);

        // Auto mark as read if new
        if ($submission->status === 'new') {
            $submission->update(['status' => 'read']);
        }

        return response()->json([
            'success' => true,
            'data'    => $submission,
        ]);
    }

    /**
     * Admin: Update submission status.
     * PATCH /api/v1/cms/form-submissions/{id}/status
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'status' => 'required|in:new,read,archived',
        ]);

        $submission = FormSubmission::findOrFail($id);
        $submission->update(['status' => $request->input('status')]);

        return response()->json([
            'success' => true,
            'message' => 'Status updated successfully.',
            'data'    => $submission,
        ]);
    }

    /**
     * Admin: Delete submission.
     * DELETE /api/v1/cms/form-submissions/{id}
     */
    public function destroy(int $id): JsonResponse
    {
        $submission = FormSubmission::findOrFail($id);
        $submission->delete();

        return response()->json([
            'success' => true,
            'message' => 'Submission deleted successfully.',
        ]);
    }
}
