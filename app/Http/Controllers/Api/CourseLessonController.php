<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseLesson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CourseLessonController extends Controller
{
    /**
     * List lessons (optionally filtered by course)
     */
    public function index(Request $request): JsonResponse
    {
        $query = CourseLesson::with('course:id,title,slug');

        if ($courseId = $request->get('course_id')) {
            $query->where('course_id', $courseId);
        }

        if ($search = $request->get('search')) {
            $query->where('title', 'like', "%{$search}%");
        }

        $lessons = $query->orderBy('order', 'asc')
                         ->orderBy('id', 'asc')
                         ->get();

        $courses = Course::select('id', 'title')->orderBy('title')->get();

        return response()->json([
            'success' => true,
            'data'    => $lessons,
            'courses' => $courses,
        ]);
    }

    /**
     * Store new lesson
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id'        => 'required|exists:courses,id',
            'title'            => 'required|string|max:255',
            'slug'             => 'nullable|string|max:255',
            'order'            => 'nullable|integer',
            'duration_minutes' => 'nullable|integer|min:1',
            'video_url'        => 'nullable|string|max:1000',
            'content'          => 'nullable|string',
            'is_free_preview'  => 'nullable|boolean',
            'status'           => 'nullable|in:published,draft',
        ]);

        if (empty($validated['order'])) {
            $maxOrder = CourseLesson::where('course_id', $validated['course_id'])->max('order') ?? 0;
            $validated['order'] = $maxOrder + 1;
        }

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']) . '-' . Str::random(4);
        }

        $lesson = CourseLesson::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Lesson created successfully.',
            'data'    => $lesson->load('course:id,title'),
        ], 201);
    }

    /**
     * Update lesson
     */
    public function update(Request $request, CourseLesson $lesson): JsonResponse
    {
        $validated = $request->validate([
            'course_id'        => 'sometimes|required|exists:courses,id',
            'title'            => 'sometimes|required|string|max:255',
            'slug'             => 'nullable|string|max:255',
            'order'            => 'nullable|integer',
            'duration_minutes' => 'nullable|integer|min:1',
            'video_url'        => 'nullable|string|max:1000',
            'content'          => 'nullable|string',
            'is_free_preview'  => 'nullable|boolean',
            'status'           => 'nullable|in:published,draft',
        ]);

        $lesson->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Lesson updated successfully.',
            'data'    => $lesson->load('course:id,title'),
        ]);
    }

    /**
     * Delete lesson
     */
    public function destroy(CourseLesson $lesson): JsonResponse
    {
        $lesson->delete();

        return response()->json([
            'success' => true,
            'message' => 'Lesson deleted successfully.',
        ]);
    }
}
