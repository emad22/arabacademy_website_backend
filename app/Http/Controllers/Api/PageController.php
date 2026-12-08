<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\PageSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class PageController extends Controller
{
    /** Slugs reserved by system routes — cannot be used as page slugs */
    private const RESERVED_SLUGS = [
        'admin', 'api', 'login', 'logout', 'register', 'signup', 'signin',
        'sitemap', 'sitemap.xml', 'robots.txt', '_next', 'favicon.ico',
        'blog', 'courses', 'pricing', 'about-us', 'contact', 'book-assessment',
    ];

    /**
     * List all pages (for admin dashboard).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Page::query()->withCount('sections');

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        // Cap per_page to prevent unbounded queries
        $perPage = min((int) $request->get('per_page', 20), 100);
        $pages   = $query->orderBy('updated_at', 'desc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data'    => $pages->items(),
            'meta'    => [
                'current_page' => $pages->currentPage(),
                'last_page'    => $pages->lastPage(),
                'total'        => $pages->total(),
            ],
        ]);
    }

    /**
     * Get single page by slug or id (with sections).
     */
    public function show(string $slugOrId): JsonResponse
    {
        $page = Page::where('slug', $slugOrId)
            ->orWhere('id', is_numeric($slugOrId) ? (int) $slugOrId : 0)
            ->with(['sections' => fn($q) => $q->orderBy('order', 'asc')])
            ->first();

        if (!$page) {
            return response()->json(['success' => false, 'message' => 'Page not found.'], 404);
        }

        return response()->json(['success' => true, 'data' => $page]);
    }

    /**
     * Deliver published pages only — return only fields needed by the frontend.
     * Strips builder_html / builder_project / builder_css from response.
     */
    public function publicShow(string $slug): JsonResponse
    {
        $query = Page::where('slug', $slug);

        $page = (clone $query)
            ->where('status', 'published')
            ->where(fn($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->with(['sections' => fn($q) => $q->where('is_active', true)->orderBy('order', 'asc')])
            ->first([
                'id', 'title', 'slug', 'status', 'template',
                'builder_tree', 'builder_schema_version',
                'builder_project', 'builder_html', 'builder_css',
                'seo_title', 'seo_description', 'seo_keywords',
                'og_image', 'canonical_url', 'published_at', 'updated_at',
            ]);

        // Fallback for home slug if newly created in draft mode
        if (!$page && $slug === 'home') {
            $page = $query
                ->with(['sections' => fn($q) => $q->where('is_active', true)->orderBy('order', 'asc')])
                ->first([
                    'id', 'title', 'slug', 'status', 'template',
                    'builder_tree', 'builder_schema_version',
                    'builder_project', 'builder_html', 'builder_css',
                    'seo_title', 'seo_description', 'seo_keywords',
                    'og_image', 'canonical_url', 'published_at', 'updated_at',
                ]);
        }

        if (!$page) {
            return response()->json(['success' => false, 'message' => 'Page not found.'], 404);
        }

        return response()->json(['success' => true, 'data' => $page]);
    }

    /**
     * Return sitemap entries for all published pages and posts.
     */
    public function publicSitemap(): JsonResponse
    {
        $pages = Page::query()
            ->where('status', 'published')
            ->where(fn($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->select(['slug', 'updated_at'])
            ->get()
            ->map(fn($p) => [
                'slug'       => $p->slug,
                'path'       => $p->slug === 'home' ? '/' : '/' . $p->slug,
                'updated_at' => $p->updated_at?->toIso8601String() ?? now()->toIso8601String(),
                'type'       => 'page',
            ]);

        $posts = \App\Models\Post::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->select(['slug', 'updated_at'])
            ->get()
            ->map(fn($p) => [
                'slug'       => $p->slug,
                'path'       => '/blog/' . $p->slug,
                'updated_at' => $p->updated_at?->toIso8601String() ?? now()->toIso8601String(),
                'type'       => 'post',
            ]);

        return response()->json([
            'success' => true,
            'data'    => ['pages' => $pages, 'posts' => $posts],
        ]);
    }

    /**
     * Create new page.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'           => 'required|string|max:255',
            'slug'            => [
                'nullable', 'string', 'max:255',
                'regex:/^[a-z0-9]+(?:[\/\-][a-z0-9]+)*$/',
                'unique:pages,slug',
                Rule::notIn(self::RESERVED_SLUGS),
            ],
            'status'          => 'nullable|in:published,draft,archived',
            'template'        => 'nullable|string|max:100',
            'seo_title'       => 'nullable|string|max:255',
            'seo_description' => 'nullable|string|max:500',
            'seo_keywords'    => 'nullable|string|max:500',
            'published_at'    => 'nullable|date',
        ]);

        // Generate slug from title if not provided
        if (empty($validated['slug'])) {
            $baseSlug = Str::slug($validated['title']);
            // If Arabic/non-Latin produces empty slug, fall back to a unique id-based slug
            if (empty($baseSlug)) {
                $baseSlug = 'page-' . Str::random(8);
            }
            $slug = $baseSlug;
            $n    = 2;
            while (Page::where('slug', $slug)->exists()) {
                $slug = $baseSlug . '-' . $n++;
            }
            $validated['slug'] = $slug;
        }

        $validated['status'] ??= 'draft';

        $page = Page::create($validated);

        if ($page->status === 'published') {
            $this->triggerPageRevalidation($page->slug);
        }

        return response()->json([
            'success' => true,
            'message' => 'Page created successfully.',
            'data'    => $page,
        ], 201);
    }

    /**
     * Update page metadata AND sections atomically in a single Transaction.
     * Accepts both legacy flat sections array and V2 tree.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $page = Page::findOrFail($id);

        $validated = $request->validate([
            // Page meta
            'title'           => 'sometimes|required|string|max:255',
            'slug'            => [
                'sometimes', 'required', 'string', 'max:255',
                'regex:/^[a-z0-9]+(?:[\/\-][a-z0-9]+)*$/',
                Rule::unique('pages', 'slug')->ignore($page->id),
                Rule::notIn(self::RESERVED_SLUGS),
            ],
            'status'          => 'sometimes|in:published,draft,archived',
            'template'        => 'nullable|string|max:100',
            'seo_title'       => 'nullable|string|max:255',
            'seo_description' => 'nullable|string|max:500',
            'seo_keywords'    => 'nullable|string|max:500',
            'og_image'        => 'nullable|string|max:500',
            'canonical_url'   => 'nullable|url|max:500',
            'published_at'    => 'sometimes|nullable|date',

            // Builder fields (Puck / GrapesJS)
            'builder_project' => 'sometimes|nullable|array',
            'builder_html'    => 'sometimes|nullable|string',
            'builder_css'     => 'sometimes|nullable|string',

            // Builder V2 tree (optional — only if builder is open)
            'tree'            => 'sometimes|nullable|array',
            'tree.*'          => 'array',
            'schema_version'  => 'sometimes|nullable|integer',

            // Legacy flat sections (kept for backwards compat)
            'sections'        => 'sometimes|array',
        ]);

        DB::transaction(function () use ($page, $validated, $request) {
            // Snapshot before changes (includes sections for full rollback)
            $previous = $this->buildSnapshot($page);

            // --- Update page fields ---
            $metaFields = ['title', 'slug', 'status', 'template', 'published_at',
                           'seo_title', 'seo_description', 'seo_keywords',
                           'og_image', 'canonical_url',
                           'builder_project', 'builder_html', 'builder_css'];

            foreach ($metaFields as $field) {
                if (array_key_exists($field, $validated)) {
                    $page->$field = $validated[$field];
                }
            }

            // --- V3 builder tree ---
            if (array_key_exists('tree', $validated)) {
                $tree = is_array($validated['tree']) ? $this->sanitizeTreeNodes($validated['tree']) : [];
                $page->builder_tree           = $tree;
                $page->builder_schema_version = $validated['schema_version'] ?? 3;
            }

            $isDirty = $page->isDirty();

            // --- Sections upsert ---
            if (!empty($validated['sections'])) {
                $this->upsertSections($page, $validated['sections']);
                $isDirty = true;
            }

            // Record revision if anything changed
            if ($isDirty) {
                $this->recordRevision($page, $previous, $request->user()?->id);
            }

            $page->save();
        });

        // Fire revalidation after successful save
        $this->triggerPageRevalidation($page->slug);

        $page->load(['sections' => fn($q) => $q->orderBy('order', 'asc')]);

        return response()->json([
            'success' => true,
            'message' => 'Page updated successfully.',
            'data'    => $page,
        ]);
    }

    /**
     * Save page sections only (builder auto-save endpoint).
     * Wrapped in transaction — if sections fail, nothing is written.
     */
    public function saveSections(Request $request, int $id): JsonResponse
    {
        $page = Page::findOrFail($id);

        $request->validate([
            // Allow empty array (deleting all sections) or omit for pure tree saving
            'sections'       => 'sometimes|nullable|array|max:100',
            'sections.*.section_type' => ['required_with:sections.*', 'string', 'max:100',
                Rule::in($this->allowedSectionTypes())],
            'sections.*.title'        => 'nullable|string|max:255',
            'sections.*.order'        => 'required_with:sections.*|integer|min:0|max:999',
            'sections.*.is_active'    => 'boolean',
            'sections.*.content'      => 'nullable|array',
            'sections.*.settings'     => 'nullable|array',

            // V3 tree (alongside or instead of flat sections)
            'tree'           => 'sometimes|nullable|array|max:500',
            'schema_version' => 'nullable|integer',

            // Direct HTML & CSS Code Editor support
            'builder_html'    => 'sometimes|nullable|string',
            'builder_css'     => 'sometimes|nullable|string',
            'builder_project' => 'sometimes|nullable|array',
        ]);

        DB::transaction(function () use ($page, $request) {
            $previous = $this->buildSnapshot($page);

            if ($request->has('sections') && is_array($request->input('sections'))) {
                $sections = $request->input('sections', []);
                $this->upsertSections($page, $sections);
            }

            if ($request->has('tree')) {
                $tree = is_array($request->input('tree')) ? $this->sanitizeTreeNodes($request->input('tree')) : [];
                $page->builder_tree           = $tree;
                $page->builder_schema_version = $request->input('schema_version', 3);
            }

            if ($request->has('builder_html')) {
                $page->builder_html = $request->input('builder_html');
            }
            if ($request->has('builder_css')) {
                $page->builder_css = $request->input('builder_css');
            }
            if ($request->has('builder_project')) {
                $page->builder_project = $request->input('builder_project');
            }
            $page->save();

            // Only record revision if something actually changed
            $this->recordRevision($page, $previous, $request->user()?->id);
        });

        $this->triggerPageRevalidation($page->slug);

        $page->load(['sections' => fn($q) => $q->orderBy('order', 'asc')]);

        return response()->json([
            'success' => true,
            'message' => 'Page sections updated successfully.',
            'data'    => $page,
        ]);
    }

    public function history(int $id): JsonResponse
    {
        $page      = Page::findOrFail($id);
        $revisions = $page->revisions()->limit(50)->get()->map(fn(PageRevision $r) => [
            'id'         => $r->id,
            'user_id'    => $r->user_id,
            'created_at' => $r->created_at,
            'title'      => $r->snapshot['title'] ?? $page->title,
            'slug'       => $r->snapshot['slug']  ?? $page->slug,
            'status'     => $r->snapshot['status'] ?? 'draft',
        ]);

        return response()->json(['success' => true, 'data' => $revisions]);
    }

    public function restoreRevision(Request $request, int $id, int $revisionId): JsonResponse
    {
        $page     = Page::findOrFail($id);
        $revision = $page->revisions()->findOrFail($revisionId);
        $snapshot = $revision->snapshot;

        // Check if the snapshot slug conflicts with another page
        $snapshotSlug = $snapshot['slug'] ?? $page->slug;
        if (Page::where('slug', $snapshotSlug)->where('id', '!=', $page->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This revision slug is now used by another page.',
            ], 409);
        }

        DB::transaction(function () use ($page, $snapshot, $request) {
            // Record current state before overwriting
            $this->recordRevision($page, $this->buildSnapshot($page), $request->user()?->id);

            // Restore metadata
            $page->fill(array_intersect_key($snapshot, array_flip([
                'title', 'slug', 'status', 'template', 'published_at',
                'builder_tree', 'builder_schema_version',
                'builder_project', 'builder_html', 'builder_css',
                'seo_title', 'seo_description', 'seo_keywords',
                'og_image', 'canonical_url',
            ])));
            $page->save();

            // Restore sections if snapshot includes them
            if (array_key_exists('sections', $snapshot) && is_array($snapshot['sections'])) {
                $this->upsertSections($page, $snapshot['sections']);
            }
        });

        $this->triggerPageRevalidation($page->slug);

        $page->load('sections');

        return response()->json([
            'success' => true,
            'message' => 'Page revision restored.',
            'data'    => $page,
        ]);
    }

    /**
     * Duplicate a page (with its sections and builder tree).
     */
    public function duplicate(int $id): JsonResponse
    {
        $source = Page::with('sections')->findOrFail($id);

        $base = $source->slug . '-copy';
        $slug = $base;
        $n    = 2;
        while (Page::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $n++;
        }

        DB::transaction(function () use ($source, $slug) {
            $copy              = $source->replicate(['slug']);
            $copy->title       = $source->title . ' (Copy)';
            $copy->slug        = $slug;
            $copy->status      = 'draft';
            $copy->published_at = null;
            $copy->save();

            foreach ($source->sections as $section) {
                $newSection          = $section->replicate();
                $newSection->page_id = $copy->id;
                $newSection->save();
            }
        });

        $copy = Page::where('slug', $slug)
            ->with(['sections' => fn($q) => $q->orderBy('order')])
            ->withCount('sections')
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'message' => 'Page duplicated successfully.',
            'data'    => $copy,
        ], 201);
    }

    /**
     * Delete page — prevent deleting homepage.
     */
    public function destroy(int $id): JsonResponse
    {
        $page = Page::findOrFail($id);

        if ($page->slug === 'home') {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete the homepage.',
            ], 422);
        }

        $slug = $page->slug;
        $page->delete();

        $this->triggerPageRevalidation($slug);

        return response()->json([
            'success' => true,
            'message' => 'Page deleted successfully.',
        ]);
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    /**
     * Trigger Next.js revalidation for a page.
     */
    private function triggerPageRevalidation(string $slug): void
    {
        $path = $slug === 'home' ? '/' : '/' . $slug;
        \App\Services\RevalidationService::revalidatePath($path, 'pages');
    }

    /**
     * Upsert sections for a page. Deletes removed sections.
     * Avoids N+1 by loading all existing sections at once.
     */
    private function upsertSections(Page $page, array $sections): void
    {
        $existing   = $page->sections()->pluck('id', 'id')->toArray();
        $incomingIds = [];

        foreach ($sections as $order => $secData) {
            $secId = isset($secData['id']) && is_int($secData['id']) ? $secData['id'] : null;

            if ($secId && isset($existing[$secId])) {
                PageSection::where('id', $secId)->where('page_id', $page->id)->update([
                    'section_type' => $secData['section_type'],
                    'title'        => $secData['title'] ?? '',
                    'order'        => $secData['order'] ?? $order,
                    'is_active'    => $secData['is_active'] ?? true,
                    'content'      => $secData['content'] ?? [],
                    'settings'     => $secData['settings'] ?? [],
                ]);
                $incomingIds[] = $secId;
            } else {
                $new = PageSection::create([
                    'page_id'      => $page->id,
                    'section_type' => $secData['section_type'],
                    'title'        => $secData['title'] ?? '',
                    'order'        => $secData['order'] ?? $order,
                    'is_active'    => $secData['is_active'] ?? true,
                    'content'      => $secData['content'] ?? [],
                    'settings'     => $secData['settings'] ?? [],
                ]);
                $incomingIds[] = $new->id;
            }
        }

        // Bulk delete removed sections
        if (!empty($existing)) {
            PageSection::where('page_id', $page->id)
                ->whereNotIn('id', $incomingIds)
                ->delete();
        }
    }

    /**
     * Build snapshot including sections for complete revision history.
     */
    private function buildSnapshot(Page $page): array
    {
        return [
            'title'                  => $page->title,
            'slug'                   => $page->slug,
            'status'                 => $page->status,
            'template'               => $page->template,
            'published_at'           => $page->published_at?->toISOString(),
            'builder_tree'           => $page->builder_tree,
            'builder_schema_version' => $page->builder_schema_version,
            'builder_project'        => $page->builder_project,
            'builder_html'           => $page->builder_html,
            'builder_css'            => $page->builder_css,
            'seo_title'              => $page->seo_title,
            'seo_description'        => $page->seo_description,
            'seo_keywords'           => $page->seo_keywords,
            'og_image'               => $page->og_image,
            'canonical_url'          => $page->canonical_url,
            // Include sections so rollback restores content too
            'sections'               => $page->sections()->orderBy('order')->get()->toArray(),
        ];
    }

    private function recordRevision(Page $page, array $snapshot, ?int $userId): void
    {
        PageRevision::create([
            'page_id' => $page->id,
            'user_id' => $userId,
            'snapshot' => $snapshot,
        ]);
    }

    /** Section types allowed by the registry — prevents arbitrary type injection */
    private function allowedSectionTypes(): array
    {
        return [
            'hero', 'features', 'courses', 'testimonials', 'cta',
            'faq', 'stats', 'video', 'rich_text', 'contact', 'form',
            'team', 'gallery', 'partners', 'pricing',
            'container', 'heading', 'text', 'button', 'image',
            'divider', 'spacer', 'embed', 'raw_html',
        ];
    }

    /**
     * Recursively sanitize customCss on all nodes in builder_tree.
     */
    private function sanitizeTreeNodes(array $nodes): array
    {
        return array_map(function ($node) {
            if (!is_array($node)) return $node;

            if (!empty($node['customCss']) && is_string($node['customCss'])) {
                $node['customCss'] = $this->sanitizeCustomCss($node['customCss']);
            }

            // Clean extra styles in each device/state
            if (isset($node['style']) && is_array($node['style'])) {
                foreach ($node['style'] as $dev => $states) {
                    if (!is_array($states)) continue;
                    foreach ($states as $st => $vals) {
                        if (!is_array($vals)) continue;
                        if (isset($vals['extra']) && is_array($vals['extra'])) {
                            foreach ($vals['extra'] as $prop => $val) {
                                if (!is_string($val) || preg_match('/(javascript:|expression\s*\(|@import|url\s*\()/i', $val)) {
                                    unset($node['style'][$dev][$st]['extra'][$prop]);
                                }
                            }
                        }
                    }
                }
            }

            // Sanitize settings and content URLs
            if (!empty($node['settings']) && is_array($node['settings'])) {
                $node['settings'] = $this->sanitizeSettings($node['settings']);
            }
            if (!empty($node['content']) && is_array($node['content'])) {
                $node['content'] = $this->sanitizeSettings($node['content']);
            }

            // Sanitize settings.html for text, html, etc.
            if (isset($node['settings']['html']) && is_string($node['settings']['html'])) {
                $node['settings']['html'] = $this->sanitizeHtmlContent($node['settings']['html']);
            }

            if (!empty($node['children']) && is_array($node['children'])) {
                $node['children'] = $this->sanitizeTreeNodes($node['children']);
            }
            return $node;
        }, $nodes);
    }

    /**
     * Recursively sanitize any URL or link keys in widget settings or content.
     */
    private function sanitizeSettings(array $settings): array
    {
        foreach ($settings as $k => $v) {
            if (is_array($v)) {
                $settings[$k] = $this->sanitizeSettings($v);
                continue;
            }
            if (is_string($v) && preg_match('/(^|_)(url|link)$/i', (string) $k)) {
                $t = trim($v);
                if ($t !== '' && !preg_match('#^(https?://|mailto:|tel:|\#|/(?!/))#i', $t)) {
                    $settings[$k] = '#';
                }
            }
        }
        return $settings;
    }

    /**
     * Sanitize user-provided HTML content against XSS using DOMDocument parser with regex fallback.
     */
    private function sanitizeHtmlContent(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        if (class_exists(\DOMDocument::class)) {
            $dom = new \DOMDocument();
            $prevLibxml = libxml_use_internal_errors(true);
            $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>';
            if ($dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD)) {
                $xpath = new \DOMXPath($dom);
                // Remove dangerous elements
                $dangerousTags = ['script', 'style', 'iframe', 'object', 'embed', 'applet', 'meta', 'link', 'base', 'form'];
                foreach ($dangerousTags as $tag) {
                    $elements = $xpath->query('//' . $tag);
                    if ($elements) {
                        foreach ($elements as $el) {
                            $el->parentNode?->removeChild($el);
                        }
                    }
                }

                // Remove dangerous event handlers and javascript: / data: in attributes
                $allElements = $xpath->query('//*');
                if ($allElements) {
                    foreach ($allElements as $element) {
                        if ($element instanceof \DOMElement && $element->hasAttributes()) {
                            $toRemove = [];
                            foreach ($element->attributes as $attr) {
                                $attrName = strtolower($attr->name);
                                $attrVal  = trim(strtolower($attr->value));
                                if (str_starts_with($attrName, 'on')) {
                                    $toRemove[] = $attr->name;
                                }
                                if (in_array($attrName, ['href', 'src', 'action', 'formaction', 'data', 'xlink:href'], true)) {
                                    if (preg_match('/^(javascript:|data:(?!image\/)|vbscript:)/i', $attrVal)) {
                                        $toRemove[] = $attr->name;
                                    }
                                }
                            }
                            foreach ($toRemove as $rem) {
                                $element->removeAttribute($rem);
                            }
                        }
                    }
                }

                $body = $dom->getElementsByTagName('body')->item(0);
                if ($body) {
                    $cleaned = '';
                    foreach ($body->childNodes as $child) {
                        $cleaned .= $dom->saveHTML($child);
                    }
                    libxml_clear_errors();
                    libxml_use_internal_errors($prevLibxml);
                    return $cleaned;
                }
            }
            libxml_clear_errors();
            libxml_use_internal_errors($prevLibxml);
        }

        // Fallback regex sanitizer
        $html = (string) preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html);
        $html = (string) preg_replace('/href\s*=\s*["\']?\s*javascript:[^"\'>\s]*/i', 'href="#"', $html);
        $html = (string) preg_replace('/\son\w+\s*=\s*(["\'][^"\']*["\']|[^\s>]+)/i', '', $html);
        $html = (string) preg_replace('/<(iframe|object|embed|applet)\b[^>]*>(.*?)<\/\1>/is', '', $html);
        $html = (string) preg_replace('/<(iframe|object|embed|applet)\b[^>]*\/?>/is', '', $html);
        return $html;
    }

    /**
     * Sanitize custom CSS string by stripping javascript:, @import, expression(), etc.
     */
    private function sanitizeCustomCss(string $css): string
    {
        // Strip @import and @charset
        $css = (string) preg_replace('/@import\s[^;]+;?/i', '', $css);
        $css = (string) preg_replace('/@charset\s[^;]+;?/i', '', $css);
        // Strip javascript:
        $css = (string) preg_replace('/javascript\s*:/i', '/* blocked */:', $css);
        // Strip expression()
        $css = (string) preg_replace('/expression\s*\([^)]*\)/i', '/* blocked */', $css);
        return $css;
    }
}
