<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Testimonial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TestimonialController extends Controller
{
    /**
     * List Testimonials
     */
    public function index(Request $request): JsonResponse
    {
        $query = Testimonial::query();

        $user = $request->user();
        if (!$user || !in_array($user->role, ['admin', 'super_admin'])) {
            $query->where('is_active', true);
        } elseif ($request->has('status') && $request->status !== 'all') {
            $isActive = $request->status === 'active';
            $query->where('is_active', $isActive);
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('role', 'like', "%{$search}%")
                  ->orWhere('content', 'like', "%{$search}%");
            });
        }

        $testimonials = $query->orderBy('order', 'asc')
                              ->orderBy('id', 'desc')
                              ->get();

        return response()->json([
            'success' => true,
            'data'    => $testimonials,
        ]);
    }

    /**
     * Store a testimonial
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'       => 'required|string|max:255',
            'role'       => 'nullable|string|max:100',
            'avatar_url' => 'nullable|string|max:1000',
            'content'    => 'required|string',
            'rating'     => 'nullable|integer|min:1|max:5',
            'order'      => 'nullable|integer',
            'is_active'  => 'nullable|boolean',
        ]);

        if (!isset($validated['order'])) {
            $maxOrder = Testimonial::max('order') ?? 0;
            $validated['order'] = $maxOrder + 1;
        }

        $testimonial = Testimonial::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Testimonial created successfully.',
            'data'    => $testimonial,
        ], 201);
    }

    /**
     * Show a testimonial
     */
    public function show(Testimonial $testimonial): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => $testimonial,
        ]);
    }

    /**
     * Update a testimonial
     */
    public function update(Request $request, Testimonial $testimonial): JsonResponse
    {
        $validated = $request->validate([
            'name'       => 'sometimes|required|string|max:255',
            'role'       => 'nullable|string|max:100',
            'avatar_url' => 'nullable|string|max:1000',
            'content'    => 'sometimes|required|string',
            'rating'     => 'nullable|integer|min:1|max:5',
            'order'      => 'nullable|integer',
            'is_active'  => 'nullable|boolean',
        ]);

        $testimonial->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Testimonial updated successfully.',
            'data'    => $testimonial,
        ]);
    }

    /**
     * Toggle status
     */
    public function toggleStatus(Testimonial $testimonial): JsonResponse
    {
        $testimonial->update([
            'is_active' => !$testimonial->is_active,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Status updated.',
            'data'    => $testimonial,
        ]);
    }

    /**
     * Delete a testimonial
     */
    public function destroy(Testimonial $testimonial): JsonResponse
    {
        $testimonial->delete();

        return response()->json([
            'success' => true,
            'message' => 'Testimonial deleted successfully.',
        ]);
    }
}
