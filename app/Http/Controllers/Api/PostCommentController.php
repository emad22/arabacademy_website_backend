<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostCommentController extends Controller
{
    /**
     * Get approved comments for a specific post (public).
     */
    public function indexForPost(string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        $comments = PostComment::where('post_id', $post->id)
            ->where('status', 'approved')
            ->whereNull('parent_id')
            ->with(['replies'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $comments,
            'count'   => PostComment::where('post_id', $post->id)->where('status', 'approved')->count(),
        ]);
    }

    /**
     * Submit a new comment on a post (public).
     */
    public function store(Request $request, string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'author_name'  => 'required|string|max:100',
            'author_email' => 'required|email|max:150',
            'content'      => 'required|string|max:2000',
            'parent_id'    => 'nullable|exists:post_comments,id',
        ]);

        $validated['post_id'] = $post->id;
        $validated['status'] = 'approved'; // auto-approve by default, editable in admin

        $comment = PostComment::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Thank you! Your comment has been posted.',
            'data'    => $comment,
        ], 201);
    }

    /**
     * List all comments with filters (admin).
     */
    public function index(Request $request): JsonResponse
    {
        $query = PostComment::with('post:id,title,slug');

        if ($status = $request->get('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('author_name', 'like', "%{$search}%")
                  ->orWhere('author_email', 'like', "%{$search}%")
                  ->orWhere('content', 'like', "%{$search}%");
            });
        }

        $comments = $query->orderBy('created_at', 'desc')->paginate($request->get('per_page', 20));

        $stats = [
            'all'      => PostComment::count(),
            'approved' => PostComment::where('status', 'approved')->count(),
            'pending'  => PostComment::where('status', 'pending')->count(),
            'spam'     => PostComment::where('status', 'spam')->count(),
        ];

        return response()->json([
            'success' => true,
            'data'    => $comments->items(),
            'meta'    => [
                'current_page' => $comments->currentPage(),
                'last_page'    => $comments->lastPage(),
                'total'        => $comments->total(),
            ],
            'stats'   => $stats,
        ]);
    }

    /**
     * Update comment status (admin).
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $comment = PostComment::findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:approved,pending,spam',
        ]);

        $comment->update(['status' => $validated['status']]);

        return response()->json([
            'success' => true,
            'message' => "Comment marked as {$validated['status']}.",
            'data'    => $comment,
        ]);
    }

    /**
     * Delete comment (admin).
     */
    public function destroy(int $id): JsonResponse
    {
        $comment = PostComment::findOrFail($id);
        $comment->delete();

        return response()->json([
            'success' => true,
            'message' => 'Comment deleted successfully.',
        ]);
    }
}
