<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PageTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PageTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PageTemplate::query();

        if ($cat = $request->get('category')) {
            $query->where('category', $cat);
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $templates = $query->orderBy('updated_at', 'desc')->get();

        return response()->json([
            'success' => true,
            'data' => $templates,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $tpl = PageTemplate::findOrFail($id);
        return response()->json(['success' => true, 'data' => $tpl]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|in:section,widget,block',
            'description' => 'nullable|string',
            'thumbnail_url' => 'nullable|string',
            'tree' => 'required|array',
            'is_global' => 'nullable|boolean',
        ]);

        $slug = Str::slug($validated['name']);
        $original = $slug;
        $n = 2;
        while (PageTemplate::where('slug', $slug)->exists()) {
            $slug = $original . '-' . $n++;
        }

        $tpl = PageTemplate::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'category' => $validated['category'] ?? 'section',
            'description' => $validated['description'] ?? null,
            'thumbnail_url' => $validated['thumbnail_url'] ?? null,
            'tree' => $validated['tree'],
            'user_id' => $request->user()?->id,
            'is_global' => $validated['is_global'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Template saved.',
            'data' => $tpl,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tpl = PageTemplate::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'category' => 'sometimes|string|in:section,widget,block',
            'description' => 'nullable|string',
            'thumbnail_url' => 'nullable|string',
            'tree' => 'sometimes|array',
            'is_global' => 'sometimes|boolean',
        ]);

        $tpl->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Template updated.',
            'data' => $tpl,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $tpl = PageTemplate::findOrFail($id);
        $tpl->delete();
        return response()->json(['success' => true, 'message' => 'Template deleted.']);
    }
}
