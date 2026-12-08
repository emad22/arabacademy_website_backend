<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FaqController extends Controller
{
    /**
     * List FAQs (Admin with filters, or public active only)
     */
    public function index(Request $request): JsonResponse
    {
        $query = Faq::query();

        // If not authenticated admin, return only active
        $user = $request->user();
        if (!$user || !in_array($user->role, ['admin', 'super_admin'])) {
            $query->where('is_active', true);
        } elseif ($request->has('status') && $request->status !== 'all') {
            $isActive = $request->status === 'active';
            $query->where('is_active', $isActive);
        }

        if ($category = $request->get('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('question', 'like', "%{$search}%")
                  ->orWhere('answer', 'like', "%{$search}%");
            });
        }

        $faqs = $query->orderBy('order', 'asc')
                      ->orderBy('id', 'desc')
                      ->get();

        $categories = Faq::distinct()->whereNotNull('category')->pluck('category');

        return response()->json([
            'success'    => true,
            'data'       => $faqs,
            'categories' => $categories,
        ]);
    }

    /**
     * Store a new FAQ
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question'  => 'required|string|max:500',
            'answer'    => 'required|string',
            'category'  => 'nullable|string|max:100',
            'order'     => 'nullable|integer',
            'is_active' => 'nullable|boolean',
        ]);

        if (!isset($validated['order'])) {
            $maxOrder = Faq::max('order') ?? 0;
            $validated['order'] = $maxOrder + 1;
        }

        $faq = Faq::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'FAQ created successfully.',
            'data'    => $faq,
        ], 201);
    }

    /**
     * Show a single FAQ
     */
    public function show(Faq $faq): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => $faq,
        ]);
    }

    /**
     * Update an FAQ
     */
    public function update(Request $request, Faq $faq): JsonResponse
    {
        $validated = $request->validate([
            'question'  => 'sometimes|required|string|max:500',
            'answer'    => 'sometimes|required|string',
            'category'  => 'nullable|string|max:100',
            'order'     => 'nullable|integer',
            'is_active' => 'nullable|boolean',
        ]);

        $faq->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'FAQ updated successfully.',
            'data'    => $faq,
        ]);
    }

    /**
     * Toggle status (active/inactive)
     */
    public function toggleStatus(Faq $faq): JsonResponse
    {
        $faq->update([
            'is_active' => !$faq->is_active,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Status updated.',
            'data'    => $faq,
        ]);
    }

    /**
     * Delete an FAQ
     */
    public function destroy(Faq $faq): JsonResponse
    {
        $faq->delete();

        return response()->json([
            'success' => true,
            'message' => 'FAQ deleted successfully.',
        ]);
    }
}
