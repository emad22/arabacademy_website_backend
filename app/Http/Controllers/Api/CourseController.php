<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CourseController extends Controller
{
    /**
     * List courses
     */
    public function index(Request $request): JsonResponse
    {
        $query = Course::withCount('lessons');

        $user = $request->user();
        if (!$user || !in_array($user->role, ['admin', 'super_admin'])) {
            $query->where('status', 'published');
        } elseif ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($category = $request->get('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        }

        if ($level = $request->get('level')) {
            if ($level !== 'all') {
                $query->where('level', $level);
            }
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $courses = $query->orderBy('order', 'asc')
                         ->orderBy('id', 'desc')
                         ->paginate($request->get('per_page', 20));

        $categories = Course::distinct()->whereNotNull('category')->pluck('category');

        return response()->json([
            'success'    => true,
            'data'       => $courses->items(),
            'meta'       => [
                'current_page' => $courses->currentPage(),
                'last_page'    => $courses->lastPage(),
                'total'        => $courses->total(),
                'per_page'     => $courses->perPage(),
            ],
            'categories' => $categories,
        ]);
    }

    /**
     * Store new course
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'             => 'required|string|max:255',
            'slug'              => 'nullable|string|max:255|unique:courses,slug',
            'category'          => 'required|string|max:100',
            'level'             => 'required|string|max:50',
            'price'             => 'nullable|numeric|min:0',
            'currency'          => 'nullable|string|max:10',
            'duration_weeks'    => 'nullable|integer|min:1',
            'total_hours'       => 'nullable|integer|min:1',
            'thumbnail_url'     => 'nullable|string|max:1000',
            'description'       => 'nullable|string',
            'overview'          => 'nullable|string',
            'learning_outcomes' => 'nullable|array',
            'target_audience'   => 'nullable|string|max:255',
            'status'            => 'nullable|in:published,draft,archived',
            'is_featured'       => 'nullable|boolean',
            'order'             => 'nullable|integer',
        ]);

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
            // ensure unique slug
            $originalSlug = $validated['slug'];
            $count = 1;
            while (Course::where('slug', $validated['slug'])->exists()) {
                $validated['slug'] = $originalSlug . '-' . $count++;
            }
        }

        $course = Course::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Course created successfully.',
            'data'    => $course,
        ], 201);
    }

    /**
     * Show single course
     */
    public function show(string $slugOrId): JsonResponse
    {
        $course = Course::where('id', $slugOrId)
            ->orWhere('slug', $slugOrId)
            ->with('lessons')
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data'    => $course,
        ]);
    }

    /**
     * Update course
     */
    public function update(Request $request, Course $course): JsonResponse
    {
        $validated = $request->validate([
            'title'             => 'sometimes|required|string|max:255',
            'slug'              => 'sometimes|nullable|string|max:255|unique:courses,slug,' . $course->id,
            'category'          => 'nullable|string|max:100',
            'level'             => 'nullable|string|max:50',
            'price'             => 'nullable|numeric|min:0',
            'currency'          => 'nullable|string|max:10',
            'duration_weeks'    => 'nullable|integer|min:1',
            'total_hours'       => 'nullable|integer|min:1',
            'thumbnail_url'     => 'nullable|string|max:1000',
            'description'       => 'nullable|string',
            'overview'          => 'nullable|string',
            'learning_outcomes' => 'nullable|array',
            'target_audience'   => 'nullable|string|max:255',
            'status'            => 'nullable|in:published,draft,archived',
            'is_featured'       => 'nullable|boolean',
            'order'             => 'nullable|integer',
        ]);

        $course->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Course updated successfully.',
            'data'    => $course,
        ]);
    }

    /**
     * Toggle status or featured
     */
    public function toggleFeatured(Course $course): JsonResponse
    {
        $course->update(['is_featured' => !$course->is_featured]);

        return response()->json([
            'success' => true,
            'message' => 'Featured status updated.',
            'data'    => $course,
        ]);
    }

    /**
     * Delete course
     */
    public function destroy(Course $course): JsonResponse
    {
        $course->delete();

        return response()->json([
            'success' => true,
            'message' => 'Course deleted successfully.',
        ]);
    }
}
