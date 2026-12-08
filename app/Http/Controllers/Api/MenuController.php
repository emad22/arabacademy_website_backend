<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MenuController extends Controller
{
    /**
     * Maximum nesting depth we persist / return.
     * mega(1) → column(2) → link(3) → sub-link(4)
     */
    private const MAX_DEPTH = 4;

    // =========================================================================
    // MENU CRUD
    // =========================================================================

    /** List all menus (without items — for admin list view). */
    public function index(): JsonResponse
    {
        $menus = Menu::withCount('allItems')->get();

        return response()->json(['success' => true, 'data' => $menus]);
    }

    /**
     * Unified link-picker targets endpoint: pages, courses, blog categories.
     * Accessible by anyone with menus.view permission.
     */
    public function linkTargets(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $targets = [];

        // 1. Pages
        if (class_exists(\App\Models\Page::class)) {
            $pages = \App\Models\Page::query()
                ->where('status', 'published')
                ->when($q !== '', fn ($query) => $query->where('title', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%"))
                ->orderBy('title')
                ->limit(20)
                ->get(['id', 'title', 'slug']);

            foreach ($pages as $p) {
                $targets[] = [
                    'type'     => 'page',
                    'id'       => $p->id,
                    'title'    => $p->title,
                    'url'      => '/' . ltrim($p->slug, '/'),
                    'subtitle' => 'Page',
                    'group'    => 'Pages',
                ];
            }
        }

        // 2. Courses
        if (class_exists(\App\Models\Course::class)) {
            $courses = \App\Models\Course::query()
                ->where('status', 'published')
                ->when($q !== '', fn ($query) => $query->where('title', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%"))
                ->orderBy('title')
                ->limit(20)
                ->get(['id', 'title', 'slug']);

            foreach ($courses as $c) {
                $targets[] = [
                    'type'     => 'course',
                    'id'       => $c->id,
                    'title'    => $c->title,
                    'url'      => '/courses/' . ltrim($c->slug, '/'),
                    'subtitle' => 'Course',
                    'group'    => 'Courses',
                ];
            }
        }

        // 3. Post Categories
        if (class_exists(\App\Models\PostCategory::class)) {
            $categories = \App\Models\PostCategory::query()
                ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%"))
                ->orderBy('name')
                ->limit(20)
                ->get(['id', 'name', 'slug']);

            foreach ($categories as $cat) {
                $targets[] = [
                    'type'     => 'category',
                    'id'       => $cat->id,
                    'title'    => $cat->name,
                    'url'      => '/blog/category/' . ltrim($cat->slug, '/'),
                    'subtitle' => 'Blog Category',
                    'group'    => 'Blog Categories',
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data'    => $targets,
        ]);
    }

    /** Store a new menu. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:120',
            'location'  => 'required|string|unique:menus,location',
            'is_active' => 'boolean',
        ]);

        $menu = Menu::create($validated);

        return response()->json(['success' => true, 'data' => $menu], 201);
    }

    /**
     * Get a single menu WITH the full item tree (all items, including inactive).
     * Used by the admin editor.
     */
    public function show(int $id): JsonResponse
    {
        $menu = Menu::findOrFail($id);
        $menu->setRelation('items', $this->buildTree($menu->id, includeInactive: true));

        return response()->json(['success' => true, 'data' => $menu]);
    }

    /**
     * Get a menu by location WITH active-only item tree.
     * Cached with automatic invalidation on mutation.
     * Used by Next.js header / footer AND the embed JS widget.
     *
     * Cache-Control: public, max-age=60 so the browser / CDN caches
     * the response for 60 seconds — changes appear in under a minute.
     */
    public function showByLocation(string $location): JsonResponse
    {
        $cacheKey = "menu:location:{$location}";

        $menu = Cache::remember($cacheKey, 3600, function () use ($location) {
            $record = Menu::where('location', $location)
                ->where('is_active', true)
                ->first();

            if (!$record) {
                return null;
            }

            $record->setRelation('items', $this->buildTree($record->id, includeInactive: false));
            return $record;
        });

        if (!$menu) {
            return response()->json([
                'success' => false,
                'message' => 'Menu location not found.',
                'data'    => null,
            ], 404)->header('Cache-Control', 'public, max-age=30');
        }

        return response()
            ->json(['success' => true, 'data' => $menu])
            ->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=120');
    }

    /**
     * Return a minimal semantic HTML snapshot of a public menu.
     *
     * Useful for embedding in emails, static pages, or SEO-focused contexts
     * where JavaScript is unavailable or undesirable (Method B).
     *
     * GET /api/v1/public/menus/{location}/html
     * Content-Type: text/html
     */
    public function htmlByLocation(string $location): \Illuminate\Http\Response
    {
        $cacheKey = "menu:location:{$location}";

        $menu = Cache::remember($cacheKey, 3600, function () use ($location) {
            $record = Menu::where('location', $location)
                ->where('is_active', true)
                ->first();
            if (!$record) {
                return null;
            }
            $record->setRelation('items', $this->buildTree($record->id, includeInactive: false));
            return $record;
        });

        if (!$menu) {
            return response('<nav class="aa-menu aa-menu--empty"></nav>', 404)
                ->header('Content-Type', 'text/html; charset=utf-8')
                ->header('Cache-Control', 'public, max-age=30');
        }

        $html = '<nav class="aa-menu" dir="ltr">' . $this->renderHtmlItems($menu->items->toArray()) . '</nav>';

        return response($html)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=120');
    }

    /**
     * Recursively render menu items as safe semantic HTML.
     * All output is escaped with e() — no XSS risk.
     */
    private function renderHtmlItems(array $items, int $depth = 0): string
    {
        if (empty($items) || $depth > self::MAX_DEPTH) {
            return '';
        }

        $safeUrlPattern = '~^(/(?!/)|#|https?://|mailto:|tel:)~i';
        $out = '<ul class="aa-menu__list aa-menu__list--depth-' . $depth . '">';

        foreach ($items as $item) {
            $title    = e($item['title'] ?? '');
            $rawUrl   = $item['url'] ?? '#';
            $url      = preg_match($safeUrlPattern, $rawUrl) ? e($rawUrl) : '#';
            $target   = ($item['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener noreferrer"' : '';
            $isActive = !empty($item['is_active']);
            $badge    = isset($item['badge']) ? ' <span class="aa-menu__badge">' . e($item['badge']) . '</span>' : '';
            $children = $item['children'] ?? [];

            if (!$isActive) continue;

            if (!empty($item['is_heading'])) {
                $out .= '<li class="aa-menu__item aa-menu__item--heading"><span class="aa-menu__label">' . $title . $badge . '</span>';
            } else {
                $out .= '<li class="aa-menu__item"><a class="aa-menu__link" href="' . $url . '"' . $target . '>' . $title . $badge . '</a>';
            }

            if (!empty($children)) {
                $out .= $this->renderHtmlItems($children, $depth + 1);
            }

            $out .= '</li>';
        }

        return $out . '</ul>';
    }

    /** Update menu meta (name, location, is_active). */
    public function update(Request $request, int $id): JsonResponse
    {
        $menu = Menu::findOrFail($id);

        $validated = $request->validate([
            'name'      => 'sometimes|required|string|max:120',
            'location'  => 'sometimes|required|string|unique:menus,location,' . $menu->id,
            'is_active' => 'sometimes|boolean',
        ]);

        $oldLocation = $menu->location;
        $menu->update($validated);

        Cache::forget("menu:location:{$oldLocation}");
        Cache::forget("menu:location:{$menu->location}");

        if (class_exists(\App\Services\RevalidationService::class)) {
            \App\Services\RevalidationService::revalidateTag('menus');
            \App\Services\RevalidationService::revalidateTag('menu-' . $menu->location);
        }

        return response()->json([
            'success' => true,
            'message' => 'Menu updated successfully.',
            'data'    => $menu,
        ]);
    }

    /** Delete a menu (protected locations are blocked). */
    public function destroy(int $id): JsonResponse
    {
        $menu = Menu::findOrFail($id);

        if ($menu->location === 'header_main') {
            return response()->json([
                'success' => false,
                'message' => 'The main header navigation menu cannot be deleted.',
            ], 422);
        }

        $location = $menu->location;
        $menu->delete();

        Cache::forget("menu:location:{$location}");

        if (class_exists(\App\Services\RevalidationService::class)) {
            \App\Services\RevalidationService::revalidateTag('menus');
            \App\Services\RevalidationService::revalidateTag('menu-' . $location);
        }

        return response()->json(['success' => true, 'message' => 'Menu deleted successfully.']);
    }

    // =========================================================================
    // SAVE ITEMS  (replaces the old flat 2-level saveItems)
    // =========================================================================

    /**
     * Save / sync the full menu-item tree for a given menu.
     *
     * Accepts payload:
     * {
     *   "items": [
     *     {
     *       "id": 5,                   // nullable → create new
     *       "title": "Products",
     *       "url": "#",
     *       "display_type": "mega",    // link | dropdown | mega
     *       "order": 1,
     *       "settings": { "columns": 4, "featured": { … } },
     *       "children": [
     *         {
     *           "title": "Men", "is_heading": true, "url": "#",
     *           "children": [
     *             { "title": "Shirts", "url": "/men/shirts", "icon": "shirt" }
     *           ]
     *         }
     *       ]
     *     }
     *   ]
     * }
     *
     * All DB work runs in a single transaction so either everything saves or nothing.
     */
    public function saveItems(Request $request, int $menuId): JsonResponse
    {
        $menu = Menu::findOrFail($menuId);

        $request->validate([
            'items'   => 'present|array',
            'items.*' => 'array',
        ]);

        $rawItems = $request->input('items', []);

        // 1. Validate items hierarchy (title, display_type, type)
        if ($validationError = $this->validateItemsHierarchy($rawItems)) {
            return response()->json([
                'success' => false,
                'message' => $validationError,
            ], 422);
        }

        // 2. Validate that linked resources exist
        if ($linkTargetError = $this->validateLinkTargets($rawItems)) {
            return response()->json([
                'success' => false,
                'message' => $linkTargetError,
            ], 422);
        }

        // 3. Validate tree depth — reject > MAX_DEPTH with 422 instead of silent data drop
        if ($this->calculateMaxDepth($rawItems) > self::MAX_DEPTH) {
            return response()->json([
                'success' => false,
                'message' => 'Menu nesting cannot exceed ' . self::MAX_DEPTH . ' levels.',
            ], 422);
        }

        // 3. IDOR Prevention — reject if any item ID belongs to another menu
        $submittedIds = $this->collectItemIds($rawItems);
        if (!empty($submittedIds)) {
            $hasForeignItems = MenuItem::whereIn('id', $submittedIds)
                ->where('menu_id', '!=', $menu->id)
                ->exists();

            if ($hasForeignItems) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Payload contains items belonging to another menu.',
                ], 422);
            }
        }

        // 4. IDOR Prevention — reject if any explicit parent_id belongs to another menu
        $submittedParentIds = $this->collectExplicitParentIds($rawItems);
        if (!empty($submittedParentIds)) {
            $hasForeignParents = MenuItem::whereIn('id', $submittedParentIds)
                ->where('menu_id', '!=', $menu->id)
                ->exists();

            if ($hasForeignParents) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Payload specifies a parent_id from another menu.',
                ], 422);
            }
        }

        $savedIds = [];

        DB::transaction(function () use ($rawItems, $menu, &$savedIds) {
            foreach ($rawItems as $index => $itemData) {
                $this->persistItem($menu->id, $itemData, null, $index + 1, 1, $savedIds);
            }

            // Delete items that were not included in this save (strictly scoped to this menu)
            MenuItem::where('menu_id', $menu->id)
                ->whereNotIn('id', $savedIds)
                ->delete();
        });

        // 3. Invalidate cache and trigger revalidation AFTER transaction commits
        DB::afterCommit(function () use ($menu) {
            Cache::forget("menu:location:{$menu->location}");

            if (class_exists(\App\Services\RevalidationService::class)) {
                \App\Services\RevalidationService::revalidateTag('menus');
                \App\Services\RevalidationService::revalidateTag('menu-' . $menu->location);
            }
        });

        // Reload full tree for the response
        $menu->setRelation('items', $this->buildTree($menu->id, includeInactive: true));

        return response()->json([
            'success' => true,
            'message' => 'Menu items updated successfully.',
            'data'    => $menu,
        ]);
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * Allowed URL prefix:
     * - Absolute local paths starting with a single slash (/(?!/)) — disallowing protocol-relative (//evil.com)
     * - In-page anchors (#)
     * - Full http/https URLs (https://)
     * - Contact schemes (mailto:, tel:)
     */
    private const SAFE_URL_PATTERN = '~^(/(?!/)|#|https?://|mailto:|tel:)~i';

    /**
     * Allowed Image URL prefix:
     * - Strict whitelist: single-slash local paths or https://
     * - Disallows data:image (preventing SVG XSS vectors) and //evil.com
     */
    private const SAFE_IMAGE_PATTERN = '~^(/(?!/)|https://)~i';

    /**
     * Validate the menu items hierarchy for required titles, allowed display types, and allowed item types.
     */
    private function validateItemsHierarchy(array $items): ?string
    {
        $allowedDisplayTypes = ['link', 'dropdown', 'mega', 'courses_mega'];
        $allowedTypes = ['page', 'course', 'category', 'custom', 'external'];

        foreach ($items as $item) {
            if (!isset($item['title']) || trim((string) $item['title']) === '') {
                return 'Every menu item must have a title.';
            }
            if (isset($item['display_type']) && !in_array($item['display_type'], $allowedDisplayTypes, true)) {
                return "Invalid display_type '{$item['display_type']}'.";
            }
            if (isset($item['type']) && $item['type'] !== '' && !in_array($item['type'], $allowedTypes, true)) {
                return "Invalid item type '{$item['type']}'.";
            }
            if (!empty($item['children']) && is_array($item['children'])) {
                $childError = $this->validateItemsHierarchy($item['children']);
                if ($childError) {
                    return $childError;
                }
            }
        }
        return null;
    }

    /**
     * Validate that any provided linkable_id references an existing record.
     */
    private function validateLinkTargets(array $items): ?string
    {
        $linkables = ['page' => [], 'course' => [], 'category' => []];
        $this->collectLinkables($items, $linkables);

        if (!empty($linkables['page']) && class_exists(\App\Models\Page::class)) {
            $uniquePageIds = array_values(array_unique($linkables['page']));
            $existingCount = \App\Models\Page::whereIn('id', $uniquePageIds)->count();
            if ($existingCount !== count($uniquePageIds)) {
                return 'One or more linked pages do not exist.';
            }
        }

        if (!empty($linkables['course']) && class_exists(\App\Models\Course::class)) {
            $uniqueCourseIds = array_values(array_unique($linkables['course']));
            $existingCount = \App\Models\Course::whereIn('id', $uniqueCourseIds)->count();
            if ($existingCount !== count($uniqueCourseIds)) {
                return 'One or more linked courses do not exist.';
            }
        }

        if (!empty($linkables['category']) && class_exists(\App\Models\PostCategory::class)) {
            $uniqueCatIds = array_values(array_unique($linkables['category']));
            $existingCount = \App\Models\PostCategory::whereIn('id', $uniqueCatIds)->count();
            if ($existingCount !== count($uniqueCatIds)) {
                return 'One or more linked categories do not exist.';
            }
        }

        return null;
    }

    private function collectLinkables(array $items, array &$linkables): void
    {
        foreach ($items as $item) {
            $type = $item['type'] ?? 'custom';
            $linkableId = isset($item['linkable_id']) && is_numeric($item['linkable_id']) ? (int) $item['linkable_id'] : null;
            if ($linkableId && isset($linkables[$type])) {
                $linkables[$type][] = $linkableId;
            }
            if (!empty($item['children']) && is_array($item['children'])) {
                $this->collectLinkables($item['children'], $linkables);
            }
        }
    }

    /**
     * Calculate the maximum depth of an item hierarchy.
     */
    private function calculateMaxDepth(array $items, int $currentDepth = 1): int
    {
        $max = empty($items) ? 0 : $currentDepth;
        foreach ($items as $item) {
            if (!empty($item['children']) && is_array($item['children'])) {
                $childDepth = $this->calculateMaxDepth($item['children'], $currentDepth + 1);
                if ($childDepth > $max) {
                    $max = $childDepth;
                }
            }
        }
        return $max;
    }

    /**
     * Recursively collect all existing item IDs submitted in the payload.
     */
    private function collectItemIds(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            if (isset($item['id']) && is_numeric($item['id'])) {
                $ids[] = (int) $item['id'];
            }
            if (!empty($item['children']) && is_array($item['children'])) {
                $ids = array_merge($ids, $this->collectItemIds($item['children']));
            }
        }
        return $ids;
    }

    /**
     * Recursively collect all explicit parent_id values submitted in the payload.
     */
    private function collectExplicitParentIds(array $items): array
    {
        $parentIds = [];
        foreach ($items as $item) {
            if (isset($item['parent_id']) && is_numeric($item['parent_id']) && (int) $item['parent_id'] > 0) {
                $parentIds[] = (int) $item['parent_id'];
            }
            if (!empty($item['children']) && is_array($item['children'])) {
                $parentIds = array_merge($parentIds, $this->collectExplicitParentIds($item['children']));
            }
        }
        return $parentIds;
    }

    /**
     * Sanitize a single URL value: replace disallowed protocols with '#'.
     */
    private function sanitizeUrl(mixed $value): string
    {
        $url = trim((string) ($value ?? '#'));
        if ($url === '' || $url === '#') {
            return $url;
        }
        return preg_match(self::SAFE_URL_PATTERN, $url) ? $url : '#';
    }

    /**
     * Sanitize image URLs with strict whitelist.
     */
    private function sanitizeImageUrl(mixed $value): string
    {
        $url = trim((string) ($value ?? ''));
        if ($url === '' || $url === '#') {
            return $url;
        }
        return preg_match(self::SAFE_IMAGE_PATTERN, $url) ? $url : '';
    }

    /**
     * Recursively walk a settings array and sanitize every field that
     * looks like a URL (key ends in url, link, href — case-insensitive) or image.
     * Covers viewAllLink, button_url, promo_btn_link, image, promo_image, etc.
     */
    private function sanitizeSettingsUrls(mixed $settings): mixed
    {
        if (!is_array($settings)) {
            return $settings;
        }
        foreach ($settings as $key => $value) {
            if (is_array($value)) {
                $settings[$key] = $this->sanitizeSettingsUrls($value);
            } elseif (is_string($value)) {
                $lowerKey = strtolower((string) $key);
                if (preg_match('/(url|link|href)$/i', $lowerKey)) {
                    $settings[$key] = $this->sanitizeUrl($value);
                } elseif (preg_match('/(image|img|logo|banner)$/i', $lowerKey)) {
                    $settings[$key] = $this->sanitizeImageUrl($value);
                }
            }
        }
        return $settings;
    }

    /**
     * Recursively persist one item and its children.
     *
     * @param  int    $menuId
     * @param  array  $data       Raw item data from the request
     * @param  int|null $parentId DB id of the parent (null for top-level)
     * @param  int    $order      1-based position among siblings
     * @param  int    $depth      Current nesting depth (starts at 1)
     * @param  array  &$savedIds  Accumulated list of persisted IDs
     */
    private function persistItem(
        int $menuId,
        array $data,
        ?int $parentId,
        int $order,
        int $depth,
        array &$savedIds
    ): void {
        if ($depth > self::MAX_DEPTH) {
            return; // silently cap at max depth
        }

        $id = isset($data['id']) && is_numeric($data['id']) ? (int) $data['id'] : null;

        // Sanitize item URL — strips disallowed protocols (javascript:, data:, vbscript: …)
        $rawUrl = $this->sanitizeUrl($data['url'] ?? '#');

        // Sanitize all URLs embedded inside settings JSON
        $settings = null;
        if ($parentId === null && isset($data['settings'])) {
            $settings = $this->sanitizeSettingsUrls($data['settings']);
        }

        $attributes = [
            'menu_id'      => $menuId,
            'parent_id'    => $parentId,
            'title'        => $data['title'] ?? '',
            'url'          => $rawUrl,
            'type'         => $data['type'] ?? 'custom',
            'linkable_id'  => isset($data['linkable_id']) && is_numeric($data['linkable_id']) ? (int) $data['linkable_id'] : null,
            'display_type' => ($parentId === null) ? ($data['display_type'] ?? 'link') : 'link',
            'target'       => in_array($data['target'] ?? '', ['_blank', '_self']) ? $data['target'] : '_self',
            'icon'         => $data['icon']      ?? null,
            'image'        => $data['image']     ?? null,
            'description'  => $data['description'] ?? null,
            'badge'        => $data['badge']     ?? null,
            'css_class'    => $data['css_class'] ?? null,
            'is_heading'   => (bool) ($data['is_heading'] ?? false),
            'is_active'    => isset($data['is_active']) ? (bool) $data['is_active'] : true,
            'order'        => $order,
            'settings'     => $settings,
        ];

        // Upsert: update if this item belongs to this menu, otherwise create
        if ($id && MenuItem::where('id', $id)->where('menu_id', $menuId)->exists()) {
            $item = MenuItem::find($id);
            $item->update($attributes);
        } else {
            $item = MenuItem::create($attributes);
        }

        $savedIds[] = $item->id;

        // Recurse into children
        if (!empty($data['children']) && is_array($data['children'])) {
            foreach (array_values($data['children']) as $childIndex => $childData) {
                $this->persistItem(
                    $menuId,
                    $childData,
                    $item->id,
                    $childIndex + 1,
                    $depth + 1,
                    $savedIds
                );
            }
        }
    }

    /**
     * Build the full item tree from a flat DB query.
     *
     * Loads all items in one query and assembles them in PHP — avoids N+1.
     *
     * @param  bool $includeInactive  false → active items only (Next.js)
     *                                true  → all items (admin editor)
     * @return \Illuminate\Support\Collection
     */
    private function buildTree(int $menuId, bool $includeInactive = false)
    {
        $query = MenuItem::where('menu_id', $menuId)->orderBy('order');

        if (!$includeInactive) {
            $query->where('is_active', true);
        }

        $allItems = $query->get()->keyBy('id');

        // Dynamically resolve target slugs for page, course, and category links
        $pageIds   = $allItems->where('type', 'page')->pluck('linkable_id')->filter()->unique();
        $courseIds = $allItems->where('type', 'course')->pluck('linkable_id')->filter()->unique();
        $catIds    = $allItems->where('type', 'category')->pluck('linkable_id')->filter()->unique();

        $pages = $pageIds->isNotEmpty() && class_exists(\App\Models\Page::class)
            ? \App\Models\Page::whereIn('id', $pageIds)->get(['id', 'title', 'slug', 'status'])->keyBy('id')
            : collect();
        $courses = $courseIds->isNotEmpty() && class_exists(\App\Models\Course::class)
            ? \App\Models\Course::whereIn('id', $courseIds)->get(['id', 'title', 'slug', 'status'])->keyBy('id')
            : collect();
        $categories = $catIds->isNotEmpty() && class_exists(\App\Models\PostCategory::class)
            ? \App\Models\PostCategory::whereIn('id', $catIds)->get(['id', 'name', 'slug'])->keyBy('id')
            : collect();

        $allItems = $allItems->filter(function ($item) use ($pages, $courses, $categories, $includeInactive) {
            $isBroken = false;
            if ($item->type === 'page' && $item->linkable_id) {
                $page = $pages->get($item->linkable_id);
                if ($page) {
                    if (!$includeInactive && $page->status !== 'published') {
                        return false; // hide unpublished pages from public visitors
                    }
                    $item->url = '/' . ltrim($page->slug, '/');
                } else {
                    $isBroken = true;
                }
            } elseif ($item->type === 'course' && $item->linkable_id) {
                $course = $courses->get($item->linkable_id);
                if ($course) {
                    if (!$includeInactive && $course->status !== 'published') {
                        return false; // hide unpublished courses from public visitors
                    }
                    $item->url = '/courses/' . ltrim($course->slug, '/');
                } else {
                    $isBroken = true;
                }
            } elseif ($item->type === 'category' && $item->linkable_id) {
                $cat = $categories->get($item->linkable_id);
                if ($cat) {
                    $item->url = '/blog/category/' . ltrim($cat->slug, '/');
                } else {
                    $isBroken = true;
                }
            }

            if ($isBroken) {
                if (!$includeInactive) {
                    return false; // hide broken links from public visitors (prevent 404s)
                }
                $item->is_broken = true;
            }

            return true;
        });

        // Index children under their parent
        $children = [];
        foreach ($allItems as $item) {
            if ($item->parent_id && isset($allItems[$item->parent_id])) {
                $children[$item->parent_id][] = $item;
            }
        }

        // Attach children recursively
        $attach = function ($item) use (&$attach, &$children) {
            $item->setRelation('children', collect($children[$item->id] ?? [])->each($attach));
            return $item;
        };

        // Return only root items (parent_id is null)
        return $allItems
            ->filter(fn ($item) => is_null($item->parent_id))
            ->values()
            ->each($attach);
    }
}
