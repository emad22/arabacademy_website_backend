<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PostController extends Controller
{
    /**
     * List posts (public & admin).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Post::with(['category', 'author:id,name,avatar'])
            ->withCount(['comments' => function ($q) {
                $q->where('status', 'approved');
            }]);

        if (!$request->user() || $request->user()->role !== 'admin') {
            $query->where('status', 'published')
                  ->whereNotNull('published_at')
                  ->where('published_at', '<=', now());
        } elseif ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($cat = $request->get('category')) {
            $query->whereHas('category', function ($q) use ($cat) {
                $q->where('slug', $cat)->orWhere('id', $cat);
            });
        }

        if ($search = $request->get('search')) {
            $query->where('title', 'like', "%{$search}%");
        }

        $posts = $query->orderBy('published_at', 'desc')->paginate($request->get('per_page', 12));

        return response()->json([
            'success' => true,
            'data'    => $posts->items(),
            'meta'    => [
                'current_page' => $posts->currentPage(),
                'last_page'    => $posts->lastPage(),
                'total'        => $posts->total(),
            ],
        ]);
    }

    /**
     * Show single post by slug.
     */
    public function show(string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)
            ->with(['category', 'author:id,name,avatar'])
            ->firstOrFail();

        $post->increment('views_count');
        $post->loadCount(['comments' => function ($q) {
            $q->where('status', 'approved');
        }]);

        return response()->json(['success' => true, 'data' => $post]);
    }

    /**
     * Get related posts for an article by category.
     */
    public function related(string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        $related = Post::where('id', '!=', $post->id)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->when($post->category_id, function ($q) use ($post) {
                $q->where('category_id', $post->category_id);
            })
            ->with(['category', 'author:id,name,avatar'])
            ->orderBy('published_at', 'desc')
            ->limit(4)
            ->get();

        if ($related->count() < 4) {
            $excludeIds = $related->pluck('id')->push($post->id)->all();
            $fillers = Post::whereNotIn('id', $excludeIds)
                ->where('status', 'published')
                ->whereNotNull('published_at')
                ->where('published_at', '<=', now())
                ->with(['category', 'author:id,name,avatar'])
                ->orderBy('published_at', 'desc')
                ->limit(4 - $related->count())
                ->get();
            $related = $related->concat($fillers);
        }

        return response()->json(['success' => true, 'data' => $related]);
    }

    /**
     * Create new post.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'           => 'required|string|max:255',
            'slug'            => 'nullable|string|unique:posts,slug',
            'excerpt'         => 'nullable|string',
            'content'         => 'nullable|string',
            'featured_image'  => 'nullable|string',
            'category_id'     => 'nullable|exists:post_categories,id',
            'status'          => 'nullable|in:draft,published',
            'seo_title'       => 'nullable|string|max:255',
            'seo_description' => 'nullable|string',
            'author_name'     => 'nullable|string|max:255',
            'meta_keywords'   => 'nullable|string|max:500',
            'canonical_url'   => 'nullable|string|max:500',
            'schema_markup'   => 'nullable|string',
            'sort_order'      => 'nullable|integer',
            'show_on_homepage'=> 'nullable|boolean',
            'published_at'    => 'nullable|date',
            'builder_project' => 'nullable|array',
            'builder_html'    => 'nullable|string',
            'builder_css'     => 'nullable|string',
            'builder_tree'    => 'nullable|array',
        ]);

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
        }

        $validated['author_id'] = $request->user()?->id;
        if (empty($validated['published_at']) && ($validated['status'] ?? 'draft') === 'published') {
            $validated['published_at'] = now();
        }

        $post = Post::create($validated);
        $post->load(['category', 'author:id,name,avatar']);
        \App\Services\RevalidationService::revalidatePath('/blog/' . $post->slug, 'posts');

        return response()->json(['success' => true, 'data' => $post], 201);
    }

    /**
     * Update existing post.
     */
    public function update(Request $request, string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'title'           => 'sometimes|string|max:255',
            'slug'            => 'sometimes|string|unique:posts,slug,' . $post->id,
            'excerpt'         => 'nullable|string',
            'content'         => 'nullable|string',
            'featured_image'  => 'nullable|string',
            'category_id'     => 'nullable|exists:post_categories,id',
            'status'          => 'nullable|in:draft,published',
            'seo_title'       => 'nullable|string|max:255',
            'seo_description' => 'nullable|string',
            'author_name'     => 'nullable|string|max:255',
            'meta_keywords'   => 'nullable|string|max:500',
            'canonical_url'   => 'nullable|string|max:500',
            'schema_markup'   => 'nullable|string',
            'sort_order'      => 'nullable|integer',
            'show_on_homepage'=> 'nullable|boolean',
            'published_at'    => 'nullable|date',
            'builder_project' => 'nullable|array',
            'builder_html'    => 'nullable|string',
            'builder_css'     => 'nullable|string',
            'builder_tree'    => 'nullable|array',
        ]);

        if (
            isset($validated['status']) &&
            $validated['status'] === 'published' &&
            $post->status !== 'published'
        ) {
            $validated['published_at'] = now();
        }

        $post->update($validated);
        $post->load(['category', 'author:id,name,avatar']);
        \App\Services\RevalidationService::revalidatePath('/blog/' . $post->slug, 'posts');

        return response()->json(['success' => true, 'data' => $post]);
    }

    /**
     * Delete a post.
     */
    public function destroy(string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        $post->delete();
        \App\Services\RevalidationService::revalidatePath('/blog/' . $slug, 'posts');

        return response()->json(['success' => true, 'message' => 'Post deleted.']);
    }

    /**
     * List all categories.
     */
    public function categories(): JsonResponse
    {
        $categories = PostCategory::orderBy('name')->get();

        return response()->json(['success' => true, 'data' => $categories]);
    }

    /**
     * Create a new category.
     */
    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:100',
            'slug'        => 'nullable|string|unique:post_categories,slug',
            'description' => 'nullable|string',
            'image'       => 'nullable|string|max:500',
        ]);

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $category = PostCategory::create($validated);

        return response()->json(['success' => true, 'data' => $category], 201);
    }

    /**
     * Update an existing category.
     */
    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $category = PostCategory::findOrFail($id);

        $validated = $request->validate([
            'name'        => 'sometimes|string|max:100',
            'slug'        => 'sometimes|string|unique:post_categories,slug,' . $category->id,
            'description' => 'nullable|string',
            'image'       => 'nullable|string|max:500',
        ]);

        if (isset($validated['name']) && empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $category->update($validated);

        return response()->json(['success' => true, 'data' => $category]);
    }

    /**
     * Delete a category.
     */
    public function destroyCategory(int $id): JsonResponse
    {
        $category = PostCategory::findOrFail($id);

        // Nullify posts using this category
        Post::where('category_id', $id)->update(['category_id' => null]);

        $category->delete();

        return response()->json(['success' => true, 'message' => 'Category deleted. Posts have been uncategorized.']);
    }
}
