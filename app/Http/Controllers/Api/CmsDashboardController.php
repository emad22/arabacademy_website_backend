<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\PostComment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CmsDashboardController extends Controller
{
    /**
     * Get aggregated CMS stats and recent activities.
     */
    public function stats(): JsonResponse
    {
        $postsCount = Post::count();
        $publishedPosts = Post::where('status', 'published')->count();
        $pagesCount = Page::count();
        $categoriesCount = PostCategory::count();
        $submissionsCount = FormSubmission::count();
        $newSubmissions = FormSubmission::where('status', 'new')->count();
        $usersCount = User::count();
        $totalViews = Post::sum('views_count');

        $commentsCount = 0;
        $pendingComments = 0;
        if (class_exists(PostComment::class)) {
            $commentsCount = PostComment::count();
            $pendingComments = PostComment::where('status', 'pending')->count();
        }

        // Recent Posts
        $recentPosts = Post::with(['category', 'author:id,name'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        // Recent Form Submissions
        $recentSubmissions = FormSubmission::orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        // Recent Comments
        $recentComments = [];
        if (class_exists(PostComment::class)) {
            $recentComments = PostComment::with('post:id,title,slug')
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get();
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'stats' => [
                    'posts' => [
                        'total'     => $postsCount,
                        'published' => $publishedPosts,
                        'drafts'    => $postsCount - $publishedPosts,
                        'views'     => $totalViews,
                    ],
                    'pages' => [
                        'total' => $pagesCount,
                    ],
                    'categories' => [
                        'total' => $categoriesCount,
                    ],
                    'submissions' => [
                        'total' => $submissionsCount,
                        'new'   => $newSubmissions,
                    ],
                    'comments' => [
                        'total'   => $commentsCount,
                        'pending' => $pendingComments,
                    ],
                    'users' => [
                        'total' => $usersCount,
                    ],
                ],
                'recent_posts'       => $recentPosts,
                'recent_submissions' => $recentSubmissions,
                'recent_comments'    => $recentComments,
            ],
        ]);
    }

    /**
     * Quick Draft: Save a fast blog post draft.
     */
    public function quickDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'   => 'required|string|max:255',
            'excerpt' => 'nullable|string',
            'content' => 'nullable|string',
        ]);

        $post = Post::create([
            'title'        => $validated['title'],
            'slug'         => Str::slug($validated['title']) . '-' . rand(100, 999),
            'excerpt'      => $validated['excerpt'] ?? null,
            'content'      => $validated['content'] ?? ($validated['excerpt'] ? "<p>{$validated['excerpt']}</p>" : ''),
            'status'       => 'draft',
            'author_id'    => $request->user()?->id,
            'author_name'  => $request->user()?->name ?? 'Admin',
            'published_at' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Draft saved successfully!',
            'data'    => $post,
        ], 201);
    }
}
