<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageForm;
use App\Models\PageRevision;
use App\Services\Builder\TreeSanitizer;
use App\Services\Builder\TreeValidator;
use App\Services\Shortcodes\ShortcodeRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PageBuilderController extends Controller
{
    public function __construct(
        protected TreeSanitizer    $sanitizer,
        protected TreeValidator    $validator,
        protected ShortcodeRegistry $shortcodeRegistry,
    ) {}

    // -------------------------------------------------------------------------
    // GET /api/v1/cms/pages/{page}/builder
    // -------------------------------------------------------------------------

    public function show(Page $page): JsonResponse
    {
        // Prefer builder_doc (v4); fall back to legacy draft_tree
        if (!empty($page->builder_doc)) {
            $doc = is_array($page->builder_doc)
                ? $page->builder_doc
                : json_decode($page->builder_doc, true);
        } else {
            // Migrate legacy on-the-fly (read-only — not saved here)
            $doc = $this->buildLegacyDoc($page);
        }

        return response()->json([
            'data' => [
                'id'           => $page->id,
                'title'        => $page->title,
                'slug'         => $page->slug,
                'doc'          => $doc,
                'version'      => (int) ($page->builder_version ?: 1),
                'is_published' => !is_null($page->published_tree),
                'seo'          => [
                    'seo_title'       => $page->seo_title ?? '',
                    'seo_description' => $page->seo_description ?? '',
                    'seo_keywords'    => $page->seo_keywords ?? '',
                    'og_image'        => $page->og_image ?? '',
                ],
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // PUT /api/v1/cms/pages/{page}/builder
    // -------------------------------------------------------------------------

    public function update(Request $request, Page $page): JsonResponse
    {
        $request->validate([
            'doc'          => 'required|array',
            'base_version' => 'required|integer',
            'save_type'    => 'nullable|in:autosave,manual',
        ]);

        $doc         = $request->input('doc');
        $baseVersion = (int) $request->input('base_version');
        $saveType    = $request->input('save_type', 'autosave');

        // --- Optimistic locking on builder_version ---
        $currentVersion = (int) ($page->builder_version ?: 1);
        if ($baseVersion !== $currentVersion) {
            // Return current doc so the client can merge
            $latestDoc = !empty($page->builder_doc)
                ? (is_array($page->builder_doc) ? $page->builder_doc : json_decode($page->builder_doc, true))
                : $this->buildLegacyDoc($page);

            return response()->json([
                'message' => 'Conflict: the page has been modified by another session.',
                'data'    => [
                    'version' => $currentVersion,
                    'doc'     => $latestDoc,
                ],
            ], 409);
        }

        // --- Structural validation ---
        $validationErrors = $this->validator->validate($doc);
        if (!empty($validationErrors)) {
            return response()->json([
                'message' => 'Validation error in builder document.',
                'errors'  => ['doc' => $validationErrors],
            ], 422);
        }

        // --- Permission: custom-code nodes ---
        $canCustomCode = $request->user()?->can('pages.custom_code')
                      || $request->user()?->can('pages.raw_html')
                      ?: false;

        // --- Sanitize tree ---
        $tree = $doc['tree'] ?? [];
        try {
            $sanitizedTree = $this->sanitizer->sanitizeTree($tree, $canCustomCode);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => 'Sanitization error.',
                'errors'  => ['doc' => [$e->getMessage()]],
            ], 422);
        }

        // --- Sanitize page-level code fields ---
        $pageCode = $doc['page'] ?? [];
        $sanitizedPage = [
            'css'       => $this->sanitizer->sanitizePageCss((string) ($pageCode['css']       ?? '')),
            'js'        => (string) ($pageCode['js']        ?? ''),  // JS kept as-is (requires custom_code)
            'head'      => (string) ($pageCode['head']      ?? ''),
            'bodyClass' => preg_replace('/[<>"\'`]/', '', (string) ($pageCode['bodyClass'] ?? '')),
        ];

        // JS/head only if user has custom-code permission
        if (!$canCustomCode) {
            $sanitizedPage['js']   = '';
            $sanitizedPage['head'] = '';
        }

        $rawSettings = is_array($doc['settings'] ?? null) ? $doc['settings'] : [];
        $dir = (string) ($rawSettings['dir'] ?? 'ltr');
        $sanitizedSettings = [
            'dir'        => in_array($dir, ['ltr', 'rtl'], true) ? $dir : 'ltr',
            'lang'       => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($rawSettings['lang'] ?? 'en')) ?: 'en',
            'fontFamily' => isset($rawSettings['fontFamily']) ? mb_substr(preg_replace('/[<>"\'`]/', '', (string) $rawSettings['fontFamily']), 0, 120) : '',
            'customCss'  => $this->sanitizer->sanitizePageCss((string) ($rawSettings['customCss'] ?? $sanitizedPage['css'])),
        ];

        $sanitizedDoc = [
            'schemaVersion' => 4,
            'tree'          => $sanitizedTree,
            'page'          => $sanitizedPage,
            'settings'      => $sanitizedSettings,
        ];

        $newVersion = $currentVersion + 1;

        $page->builder_doc     = $sanitizedDoc;
        $page->builder_version = $newVersion;
        // Mirror to draft_tree for backward compat
        $page->draft_tree      = $sanitizedTree;
        $page->schema_version  = 4;
        $page->doc_hash        = hash('sha256', json_encode($sanitizedDoc));
        $page->save();

        // Create revision only on explicit manual save (not every autosave)
        if ($saveType === 'manual') {
            $this->createRevision($page, $newVersion, 'manual', null, $request->user()?->id);
        }

        return response()->json([
            'success' => true,
            'data'    => ['version' => $newVersion],
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/cms/pages/{page}/publish
    // -------------------------------------------------------------------------

    public function publish(Request $request, Page $page): JsonResponse
    {
        $canCustomCode = $request->user()?->can('pages.custom_code')
                      || $request->user()?->can('pages.raw_html')
                      ?: false;

        // Use builder_doc if available, otherwise fall back to draft_tree
        $doc = !empty($page->builder_doc)
            ? (is_array($page->builder_doc) ? $page->builder_doc : json_decode($page->builder_doc, true))
            : ['schemaVersion' => 4, 'tree' => $page->draft_tree ?: [], 'page' => ['css' => '', 'js' => '', 'head' => '', 'bodyClass' => '']];

        $tree = $doc['tree'] ?? [];

        // Validate + sanitize before publishing
        $validationErrors = $this->validator->validate($doc);
        if (!empty($validationErrors)) {
            return response()->json([
                'message' => 'Cannot publish: document has validation errors.',
                'errors'  => ['doc' => $validationErrors],
            ], 422);
        }

        try {
            $sanitizedTree = $this->sanitizer->sanitizeTree($tree, $canCustomCode);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => 'Cannot publish invalid builder tree.',
                'errors'  => ['doc' => [$e->getMessage()]],
            ], 422);
        }

        $newVersion = ((int) ($page->builder_version ?: 1)) + 1;

        $page->published_tree  = $sanitizedTree;
        $page->builder_version = $newVersion;
        $page->published_at    = now();
        $page->status          = 'published';
        $page->save();

        // Snapshot revision of type 'publish'
        $this->createRevision($page, $newVersion, 'publish', 'Published', $request->user()?->id);

        // Extract & upsert form definitions
        $forms = $this->sanitizer->extractForms($sanitizedTree);
        foreach ($forms as $form) {
            PageForm::updateOrCreate(
                ['form_key' => $form['form_key']],
                [
                    'page_id'    => $page->id,
                    'node_id'    => $form['node_id'],
                    'definition' => $form['definition'],
                ]
            );
        }

        // Flush cache for this page slug and trigger Next.js ISR revalidation
        Cache::forget("page:{$page->slug}");
        if (Cache::supportsTags()) {
            Cache::tags(["page:{$page->slug}"])->flush();
        }

        try {
            $path = $page->slug === 'home' ? '/' : "/{$page->slug}";
            \App\Services\RevalidationService::revalidatePath($path, 'pages');
        } catch (\Throwable $e) {
            // Non-fatal: Next.js revalidation failure should not fail publish
        }

        return response()->json([
            'success' => true,
            'message' => 'Page published successfully.',
            'data'    => ['version' => $newVersion],
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/cms/pages/{page}/unpublish
    // -------------------------------------------------------------------------

    public function unpublish(Page $page): JsonResponse
    {
        $page->published_tree = null;
        $page->status         = 'draft';
        $page->save();

        Cache::forget("page:{$page->slug}");
        if (Cache::supportsTags()) {
            Cache::tags(["page:{$page->slug}"])->flush();
        }

        return response()->json(['message' => 'Page unpublished successfully.']);
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/cms/pages/{page}/revisions
    // -------------------------------------------------------------------------

    public function revisions(Page $page): JsonResponse
    {
        $revisions = PageRevision::where('page_id', $page->id)
            ->latest()
            ->take(50)
            ->with('user:id,name')
            ->get();

        $data = $revisions->map(fn ($rev) => [
            'id'         => $rev->id,
            'version'    => $rev->version,
            'kind'       => $rev->type ?: 'manual',
            'note'       => $rev->label,
            'created_at' => $rev->created_at?->toISOString(),
            'created_by' => $rev->user?->name,
        ]);

        return response()->json(['data' => $data]);
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/cms/pages/{page}/revisions/{revision}/restore
    // -------------------------------------------------------------------------

    public function restoreRevision(Page $page, PageRevision $revision): JsonResponse
    {
        if ((int) $revision->page_id !== (int) $page->id) {
            abort(404, 'Revision not found for this page.');
        }

        // Revisions store the full builder_doc since M1
        $doc = $revision->doc;
        if (is_string($doc)) {
            $doc = json_decode($doc, true);
        }

        // Fallback for old revisions that only stored the tree under 'root'
        if (!isset($doc['tree']) && isset($doc['root'])) {
            $doc = [
                'schemaVersion' => 4,
                'tree'          => $doc['root'],
                'page'          => ['css' => '', 'js' => '', 'head' => '', 'bodyClass' => ''],
            ];
        }

        $newVersion = ((int) ($page->builder_version ?: 1)) + 1;

        $page->builder_doc     = $doc;
        $page->draft_tree      = $doc['tree'] ?? [];
        $page->builder_version = $newVersion;
        $page->save();

        return response()->json([
            'message' => 'Revision restored into draft.',
            'data'    => ['version' => $newVersion],
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/cms/pages/{page}/preview-token
    // -------------------------------------------------------------------------

    public function previewToken(Page $page): JsonResponse
    {
        $token = Str::random(64);
        Cache::put("builder_preview_{$token}", $page->id, now()->addMinutes(60));

        return response()->json([
            'token'      => $token,
            'expires_in' => 3600,
        ]);
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/public/pages-v4/{slug}
    // -------------------------------------------------------------------------

    public function publicShow(string $slug, Request $request): JsonResponse
    {
        $previewToken = $request->query('preview');
        $isPreview    = false;
        $page         = null;

        if ($previewToken) {
            $previewPageId = Cache::get("builder_preview_{$previewToken}");
            if ($previewPageId) {
                $page      = Page::find($previewPageId);
                $isPreview = true;
            }
        }

        if (!$page) {
            $page = Page::where('slug', $slug)->first();
        }

        if (!$page) {
            return response()->json(['message' => 'Page not found'], 404);
        }

        // For preview: use draft (builder_doc.tree or draft_tree)
        // For public: use published_tree
        if ($isPreview) {
            $doc = !empty($page->builder_doc)
                ? (is_array($page->builder_doc) ? $page->builder_doc : json_decode($page->builder_doc, true))
                : null;
            $tree = $doc['tree'] ?? ($page->draft_tree ?: []);
        } else {
            if (is_null($page->published_tree)) {
                return response()->json(['message' => 'Page not published'], 404);
            }
            $tree = $page->published_tree;

            // Also expose the builder_doc page-level code for public rendering
            $doc = !empty($page->builder_doc)
                ? (is_array($page->builder_doc) ? $page->builder_doc : json_decode($page->builder_doc, true))
                : null;
        }

        $shortcodesMap = $this->shortcodeRegistry->collectFromTree($tree ?: []);

        return response()->json([
            'page' => [
                'id'    => $page->id,
                'slug'  => $page->slug,
                'title' => $page->title,
                'seo'   => [
                    'title'       => $page->seo_title ?: $page->title,
                    'description' => $page->seo_description,
                    'keywords'    => $page->seo_keywords,
                    'og_image'    => $page->og_image,
                ],
                'page_code' => [
                    'css'       => $doc['page']['css']       ?? '',
                    'head'      => $doc['page']['head']      ?? '',
                    'bodyClass' => $doc['page']['bodyClass'] ?? '',
                ],
                'settings' => $doc['settings'] ?? [
                    'dir'        => 'ltr',
                    'lang'       => 'en',
                    'fontFamily' => '',
                    'customCss'  => $doc['page']['css'] ?? '',
                ],
            ],
            'tree'       => $tree ?: [],
            'shortcodes' => $shortcodesMap ?: new \stdClass(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Build a v4 PageDoc structure from legacy draft_tree columns (migration on read).
     */
    protected function buildLegacyDoc(Page $page): array
    {
        return [
            'schemaVersion' => 4,
            'tree'          => $page->draft_tree ?: [],
            'page'          => [
                'css'       => '',
                'js'        => '',
                'head'      => '',
                'bodyClass' => '',
            ],
        ];
    }

    /**
     * Create a page revision and prune old ones beyond the last 50.
     */
    protected function createRevision(Page $page, int $version, string $type, ?string $label, ?int $userId): void
    {
        $doc = !empty($page->builder_doc)
            ? (is_array($page->builder_doc) ? $page->builder_doc : json_decode($page->builder_doc, true))
            : $this->buildLegacyDoc($page);

        PageRevision::create([
            'page_id'  => $page->id,
            'user_id'  => $userId,
            'version'  => $version,
            'type'     => $type,
            'label'    => $label,
            'doc'      => $doc,
            'snapshot' => method_exists($page, 'revisionSnapshot') ? $page->revisionSnapshot() : [],
        ]);

        // Prune revisions beyond last 50
        $oldIds = PageRevision::where('page_id', $page->id)
            ->latest()
            ->skip(50)
            ->take(100)
            ->pluck('id');

        if ($oldIds->isNotEmpty()) {
            PageRevision::whereIn('id', $oldIds)->delete();
        }
    }
}
