<?php

namespace App\Services\Builder;

use InvalidArgumentException;

/**
 * TreeSanitizer v4 — compact node format
 *
 * Node shape (spec §5.1):
 *   { id, type, p, s:{d,t,m}, sh?, m?, cls?, eid?, ch }
 */
class TreeSanitizer
{
    public const MAX_DEPTH       = 12;
    public const MAX_NODE_COUNT  = 3000;
    public const MAX_JSON_BYTES  = 2097152; // 2 MB

    /** Widget types allowed in the v4 tree */
    public const ALLOWED_NODE_TYPES = [
        // Layout
        'section', 'row', 'column', 'box',
        // Typography / Content
        'heading', 'text', 'rich_text', 'button', 'icon',
        // Media
        'image', 'video', 'gallery', 'slider', 'map',
        // Interactive
        'tabs', 'accordion', 'faq',
        // Data / Dynamic
        'shortcode', 'courses_grid',
        // Embeds / Code
        'embed', 'html', 'custom-html', 'code',
        // UI blocks
        'spacer', 'divider', 'list',
        'icon_box', 'iconbox', 'counter', 'counters',
        'progress', 'quote', 'alert',
        'social', 'social_links',
        'pricing', 'testimonials', 'testimonial',
        'table', 'form', 'newsletter',
    ];

    public const ALLOWED_IFRAME_HOSTS = [
        'youtube.com', 'www.youtube.com',
        'youtube-nocookie.com', 'www.youtube-nocookie.com',
        'player.vimeo.com',
        'google.com', 'www.google.com', 'maps.google.com',
    ];

    /**
     * Short style keys used in the v4 compact format.
     * Value is the max length of the CSS value string allowed.
     */
    public const STYLE_SHORT_KEYS = [
        'dp'  => 50,   // display
        'fd'  => 50,   // flex-direction
        'jc'  => 50,   // justify-content
        'ai'  => 50,   // align-items
        'gap' => 100,
        'pos' => 50,   // position
        'zi'  => 20,   // z-index
        'ov'  => 50,   // overflow
        'padding' => 200,
        'margin'  => 200,
        'w'   => 100,  // width
        'mw'  => 100,  // max-width / min-width
        'h'   => 100,  // height
        'mh'  => 100,  // max-height / min-height
        'color' => 100,
        'fs'  => 50,   // font-size
        'fw'  => 50,   // font-weight
        'ff'  => 200,  // font-family
        'lh'  => 50,   // line-height
        'ls'  => 50,   // letter-spacing
        'ta'  => 50,   // text-align
        'tt'  => 50,   // text-transform
        'td'  => 50,   // text-decoration
        'bg'  => 200,  // background-color
        'bi'  => 500,  // background-image (url)
        'bsz' => 100,  // background-size
        'bpos'=> 100,  // background-position
        'bw'  => 100,  // border-width
        'bs'  => 50,   // border-style
        'bc'  => 100,  // border-color
        'br'  => 200,  // border-radius
        'sh'  => 300,  // box-shadow
        'op'  => 20,   // opacity
        'fl'  => 50,   // float
        'tf'  => 300,  // transform
        'tr'  => 300,  // transition
        'cur' => 50,   // cursor
        'hide'=> 10,   // visibility/display toggle ('1'/'0')
        'css' => 4000, // raw declarations (sanitized)
    ];

    // -------------------------------------------------------------------------
    // Public entry points
    // -------------------------------------------------------------------------

    /**
     * Sanitize an entire v4 PageDoc or legacy tree array.
     *
     * @param  array  $tree           Root node array (PageDoc.tree)
     * @param  bool   $canCustomCode  User has pages.custom_code / pages.raw_html
     * @return array  Sanitized tree
     * @throws InvalidArgumentException
     */
    public function sanitizeTree(array $tree, bool $canCustomCode = false): array
    {
        $json = json_encode($tree);
        if ($json === false || strlen($json) > self::MAX_JSON_BYTES) {
            throw new InvalidArgumentException(
                'Tree JSON exceeds maximum allowed size of 2 MB.'
            );
        }

        $nodeCount = 0;
        $this->verifyLimits($tree, 1, $nodeCount);

        return $this->sanitizeNodes($tree, $canCustomCode);
    }

    /**
     * Sanitize page-level CSS/JS/head strings (PageDoc.page.*).
     * Rejects dangerous patterns; returns cleaned string.
     */
    public function sanitizePageCss(string $css): string
    {
        return $this->sanitizeWidgetCss($css);
    }

    // -------------------------------------------------------------------------
    // Internal recursive helpers
    // -------------------------------------------------------------------------

    protected function verifyLimits(array $nodes, int $depth, int &$count): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException(
                'Tree exceeds maximum nesting depth of ' . self::MAX_DEPTH . '.'
            );
        }

        foreach ($nodes as $node) {
            $count++;
            if ($count > self::MAX_NODE_COUNT) {
                throw new InvalidArgumentException(
                    'Tree exceeds maximum allowed node count of ' . self::MAX_NODE_COUNT . '.'
                );
            }

            // Support both v4 compact ('ch') and legacy ('children')
            $children = $node['ch'] ?? $node['children'] ?? [];
            if (!empty($children) && is_array($children)) {
                $this->verifyLimits($children, $depth + 1, $count);
            }
        }
    }

    protected function sanitizeNodes(array $nodes, bool $canCustomCode): array
    {
        $sanitized = [];

        foreach ($nodes as $node) {
            if (!is_array($node) || empty($node['id']) || empty($node['type'])) {
                continue;
            }

            $type = (string) $node['type'];
            if (!in_array($type, self::ALLOWED_NODE_TYPES, true)) {
                throw new InvalidArgumentException("Disallowed widget type: {$type}");
            }

            // Custom-code types require the pages.custom_code permission
            if (in_array($type, ['embed', 'html', 'code', 'custom-html'], true) && !$canCustomCode) {
                throw new InvalidArgumentException(
                    "Permission 'pages.custom_code' required to save '{$type}' widget."
                );
            }

            $isRichFormat = !array_key_exists('p', $node)
                && !array_key_exists('s', $node)
                && !array_key_exists('ch', $node)
                && (array_key_exists('props', $node) || array_key_exists('style', $node) || array_key_exists('children', $node));

            if ($isRichFormat) {
                $cleanNode = [
                    'id'    => substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $node['id']), 0, 32),
                    'type'  => $type,
                    'props' => $this->sanitizeProps($type, is_array($node['props'] ?? null) ? $node['props'] : [], $canCustomCode),
                    'style' => $this->sanitizeRichStyleBlock(is_array($node['style'] ?? null) ? $node['style'] : []),
                ];

                if (isset($node['name']) && is_string($node['name']) && $node['name'] !== '') {
                    $cleanNode['name'] = mb_substr(strip_tags($node['name']), 0, 120);
                }
                if (isset($node['customCss']) && is_string($node['customCss']) && $node['customCss'] !== '') {
                    $cleanNode['customCss'] = $this->sanitizeWidgetCss($node['customCss']);
                }
                if (!empty($node['motion']) && is_array($node['motion'])) {
                    $cleanNode['motion'] = $this->sanitizeRichMotion($node['motion']);
                }
                if (!empty($node['hidden']) && is_array($node['hidden'])) {
                    $hidden = [];
                    foreach (['desktop', 'tablet', 'mobile'] as $bp) {
                        if (isset($node['hidden'][$bp])) {
                            $hidden[$bp] = (bool) $node['hidden'][$bp];
                        }
                    }
                    if (!empty($hidden)) {
                        $cleanNode['hidden'] = $hidden;
                    }
                }
                if (isset($node['anchorId']) && is_string($node['anchorId']) && $node['anchorId'] !== '') {
                    $cleanNode['anchorId'] = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $node['anchorId']), 0, 100);
                }
                if (isset($node['className']) && is_string($node['className']) && $node['className'] !== '') {
                    $cleanNode['className'] = substr(preg_replace('/[<>"\'`]/', '', $node['className']), 0, 500);
                }

                $children = $node['children'] ?? [];
                if (!empty($children) && is_array($children)) {
                    $cleanNode['children'] = $this->sanitizeNodes($children, $canCustomCode);
                }

                $sanitized[] = $cleanNode;
                continue;
            }

            $cleanNode = [
                'id'   => substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $node['id']), 0, 32),
                'type' => $type,
                'p'    => $this->sanitizeProps($type, $node['p'] ?? $node['props'] ?? [], $canCustomCode),
                's'    => $this->sanitizeStyleBlock($node['s'] ?? $node['style'] ?? []),
                'ch'   => [],
            ];

            // Hover style (node-level, not nested inside 's')
            if (!empty($node['sh']) && is_array($node['sh'])) {
                $cleanNode['sh'] = $this->sanitizeStyleMap($node['sh']);
            }

            // Motion
            if (!empty($node['m']) && is_array($node['m'])) {
                $cleanNode['m'] = $this->sanitizeMotionV4($node['m']);
            }

            // Extra CSS classes
            if (isset($node['cls']) && $node['cls'] !== '') {
                $cleanNode['cls'] = substr(
                    preg_replace('/[<>"\'`]/', '', (string) $node['cls']),
                    0, 500
                );
            }

            // Element id attribute
            if (isset($node['eid']) && $node['eid'] !== '') {
                $cleanNode['eid'] = substr(
                    preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $node['eid']),
                    0, 100
                );
            }

            // Children
            $children = $node['ch'] ?? $node['children'] ?? [];
            if (!empty($children) && is_array($children)) {
                $cleanNode['ch'] = $this->sanitizeNodes($children, $canCustomCode);
            }

            $sanitized[] = $cleanNode;
        }

        return $sanitized;
    }

    // -------------------------------------------------------------------------
    // Style sanitization
    // -------------------------------------------------------------------------

    /**
     * Sanitize rich style block: {desktop, tablet, mobile} -> {normal, hover} -> camelCase CSS props.
     */
    protected function sanitizeRichStyleBlock(array $style): array
    {
        $clean = [];
        foreach (['desktop', 'tablet', 'mobile'] as $bp) {
            if (empty($style[$bp]) || !is_array($style[$bp])) {
                continue;
            }
            $bpClean = [];
            foreach (['normal', 'hover'] as $state) {
                if (empty($style[$bp][$state]) || !is_array($style[$bp][$state])) {
                    continue;
                }
                $stateClean = [];
                foreach ($style[$bp][$state] as $prop => $val) {
                    if (!is_string($prop) || (!is_string($val) && !is_numeric($val))) {
                        continue;
                    }
                    $propClean = preg_replace('/[^a-zA-Z0-9-]/', '', $prop);
                    if ($propClean === '') {
                        continue;
                    }
                    $valClean = $this->sanitizeCssValue((string) $val);
                    if ($valClean !== '') {
                        $stateClean[$propClean] = mb_substr($valClean, 0, 500);
                    }
                }
                if (!empty($stateClean)) {
                    $bpClean[$state] = $stateClean;
                }
            }
            if (!empty($bpClean)) {
                $clean[$bp] = $bpClean;
            }
        }
        return $clean;
    }

    /**
     * Sanitize rich NodeMotion fields.
     */
    protected function sanitizeRichMotion(array $motion): array
    {
        $clean = [];
        foreach (['entrance', 'hover', 'loop'] as $k) {
            if (isset($motion[$k]) && is_string($motion[$k])) {
                $clean[$k] = preg_replace('/[^a-z0-9-]/', '', strtolower($motion[$k]));
            }
        }
        foreach (['duration', 'delay'] as $k) {
            if (isset($motion[$k]) && is_numeric($motion[$k])) {
                $clean[$k] = max(0, min(5000, (int) $motion[$k]));
            }
        }
        return $clean;
    }

    /**
     * Sanitize the full style block: {d, t, m} (desktop/tablet/mobile).
     * Also accepts legacy {desktop, tablet, mobile} keys for backward compat.
     */
    protected function sanitizeStyleBlock(array $style): array
    {
        $clean = [];
        $deviceMap = [
            'd' => ['d', 'desktop'],
            't' => ['t', 'tablet'],
            'm' => ['m', 'mobile'],
        ];

        foreach ($deviceMap as $shortKey => $lookupKeys) {
            foreach ($lookupKeys as $k) {
                if (!empty($style[$k]) && is_array($style[$k])) {
                    $clean[$shortKey] = $this->sanitizeStyleMap($style[$k]);
                    break;
                }
            }
        }

        return $clean;
    }

    /**
     * Sanitize a flat style map of short-key => value pairs.
     */
    protected function sanitizeStyleMap(array $map): array
    {
        $clean = [];

        foreach ($map as $key => $val) {
            $key = (string) $key;
            if (!array_key_exists($key, self::STYLE_SHORT_KEYS)) {
                continue; // skip unknown keys
            }
            if (!is_string($val) && !is_numeric($val)) {
                continue;
            }
            $val = (string) $val;

            if ($key === 'css') {
                // Raw CSS declarations — allow braces (they are declarations)
                $cleaned = $this->sanitizeRawCssDeclarations($val);
                if ($cleaned !== '') {
                    $clean[$key] = $cleaned;
                }
            } elseif ($key === 'bi') {
                // background-image: must be url(http...) or url(/relative)
                $cleaned = $this->sanitizeCssValue($val);
                if ($cleaned !== '') {
                    $clean[$key] = $cleaned;
                }
            } else {
                $cleaned = $this->sanitizeCssValue($val);
                if ($cleaned !== '') {
                    $clean[$key] = substr($cleaned, 0, self::STYLE_SHORT_KEYS[$key]);
                }
            }
        }

        return $clean;
    }

    // -------------------------------------------------------------------------
    // Props sanitization
    // -------------------------------------------------------------------------

    protected function sanitizeProps(string $type, array $props, bool $canCustomCode): array
    {
        $clean = [];

        foreach ($props as $key => $val) {
            $key = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $key);
            if ($key === '') {
                continue;
            }

            if (is_string($val)) {
                $clean[$key] = $this->sanitizeStringProp($type, $key, $val, $canCustomCode);
            } elseif (is_array($val)) {
                $clean[$key] = $this->sanitizeArrayProp($val, $canCustomCode);
            } elseif (is_numeric($val) || is_bool($val) || is_null($val)) {
                $clean[$key] = $val;
            }
        }

        return $clean;
    }

    protected function sanitizeStringProp(
        string $type,
        string $key,
        string $val,
        bool $canCustomCode
    ): string {
        // Raw HTML props — only allowed with custom_code permission
        if (in_array($type, ['html', 'custom-html'], true) && in_array($key, ['html', 'tabletHtml', 'mobileHtml'], true)) {
            return $this->stripScriptTags($val);
        }
        // Code widget source — allowed with custom_code
        if ($type === 'code' && $key === 'source') {
            return $val; // code is already plain text, no HTML needed
        }
        // Embed URL (iframe src)
        if (in_array($key, ['embedUrl', 'iframeSrc'], true)
            || ($type === 'video' && $key === 'url')
            || ($type === 'map' && $key === 'url')
        ) {
            return $this->sanitizeEmbedUrl($val);
        }
        // General URL props
        if (in_array($key, ['link', 'url', 'href', 'src', 'img', 'image'], true)) {
            return $this->sanitizeUrl($val);
        }
        // CSS / Global CSS props on custom-html
        if ($type === 'custom-html' && in_array($key, ['css', 'globalCss', 'tabletCss', 'mobileCss'], true)) {
            return $this->sanitizeWidgetCss($val);
        }
        // Rich-text / HTML content
        if (in_array($key, ['html', 'content', 'body', 'richText'], true)) {
            return $this->sanitizeHtmlText($val);
        }

        return $this->sanitizeHtmlText($val);
    }

    protected function sanitizeArrayProp(array $items, bool $canCustomCode): array
    {
        $clean = [];
        foreach ($items as $k => $item) {
            if (is_array($item)) {
                $clean[$k] = $this->sanitizeArrayProp($item, $canCustomCode);
            } elseif (is_string($item)) {
                if (in_array((string) $k, ['link', 'url', 'href', 'src', 'img', 'image'], true)) {
                    $clean[$k] = $this->sanitizeUrl($item);
                } else {
                    $clean[$k] = $this->sanitizeHtmlText($item);
                }
            } else {
                $clean[$k] = $item;
            }
        }
        return $clean;
    }

    // -------------------------------------------------------------------------
    // Motion sanitization (v4 compact format)
    // -------------------------------------------------------------------------

    protected function sanitizeMotionV4(array $motion): array
    {
        $clean = [];

        $enterAllowed = ['fade', 'up', 'down', 'left', 'right', 'zoom'];
        $hoverAllowed = ['lift', 'grow', 'shadow', 'rotate', 'bright'];
        $loopAllowed  = ['pulse', 'float', 'spin', 'bounce'];

        if (isset($motion['enter']) && in_array($motion['enter'], $enterAllowed, true)) {
            $clean['enter'] = $motion['enter'];
        }
        if (isset($motion['dur'])) {
            $clean['dur'] = max(50, min(5000, (int) $motion['dur']));
        }
        if (isset($motion['delay'])) {
            $clean['delay'] = max(0, min(5000, (int) $motion['delay']));
        }
        if (isset($motion['hover']) && in_array($motion['hover'], $hoverAllowed, true)) {
            $clean['hover'] = $motion['hover'];
        }
        if (isset($motion['loop']) && in_array($motion['loop'], $loopAllowed, true)) {
            $clean['loop'] = $motion['loop'];
        }

        return $clean;
    }

    // -------------------------------------------------------------------------
    // CSS / Value helpers
    // -------------------------------------------------------------------------

    /**
     * Sanitize a single CSS value (not a declaration block).
     */
    public function sanitizeCssValue(string $val): string
    {
        $v = trim($val);
        // Reject dangerous patterns
        if (preg_match('/(@import|expression\s*\(|behavior\s*:|javascript:|vbscript:|<\/style)/i', $v)) {
            return '';
        }
        // url(...) must reference safe origins
        if (preg_match('/url\s*\(([^)]+)\)/i', $v, $matches)) {
            $urlContent = trim($matches[1], "\"' ");
            if (
                !str_starts_with($urlContent, '/')
                && !str_starts_with($urlContent, 'http://')
                && !str_starts_with($urlContent, 'https://')
            ) {
                return '';
            }
        }
        return substr($v, 0, 500);
    }

    /**
     * Sanitize raw CSS declarations (the 'css' short key — may contain { } ).
     * Strips @import, expression(), javascript: etc. but preserves valid rules.
     */
    public function sanitizeRawCssDeclarations(string $css): string
    {
        $cleaned = preg_replace(
            '/(@import\s|expression\s*\(|behavior\s*:|javascript:|vbscript:|<\/style|<script)/i',
            '',
            $css
        );
        $cleaned = preg_replace('/\bon[a-zA-Z]+\s*:/i', '', $cleaned);
        return substr(trim($cleaned ?? ''), 0, 100000);
    }

    /**
     * Sanitize custom CSS that may contain full rule sets (selectors + braces).
     */
    public function sanitizeCustomCss(string $css): string
    {
        return $this->sanitizeRawCssDeclarations($css);
    }

    /**
     * Sanitize widget-level CSS (aliases sanitizeCustomCss).
     */
    public function sanitizeWidgetCss(string $css): string
    {
        return $this->sanitizeRawCssDeclarations($css);
    }

    // -------------------------------------------------------------------------
    // HTML / URL helpers
    // -------------------------------------------------------------------------

    public function sanitizeHtmlText(string $html): string
    {
        // Remove dangerous tags
        $stripped = preg_replace(
            '#<(script|object|iframe|form|input|textarea|button)[^>]*>.*?</\1>#is',
            '',
            $html
        );
        $stripped = preg_replace(
            '#<(script|object|iframe|form|input|textarea|button)[^>]*>#is',
            '',
            $stripped ?? ''
        );
        // Remove inline event handlers
        $stripped = preg_replace('/\bon[a-zA-Z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $stripped ?? '');
        // Remove javascript: links
        $stripped = preg_replace('/href\s*=\s*["\']?\s*javascript:[^"\'>\s]*/i', 'href="#"', $stripped ?? '');

        return $stripped ?? '';
    }

    public function stripScriptTags(string $html): string
    {
        $cleaned = preg_replace('#<script[^>]*>.*?</script>#is', '', $html);
        $cleaned = preg_replace('/\bon[a-zA-Z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $cleaned ?? '');
        return $cleaned ?? '';
    }

    public function sanitizeUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || $trimmed === '#') {
            return $trimmed;
        }
        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, '#')) {
            return preg_replace('/[<>"\'`]/', '', $trimmed);
        }
        $parsed = parse_url($trimmed);
        $scheme = strtolower($parsed['scheme'] ?? '');
        if (in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
            return filter_var($trimmed, FILTER_SANITIZE_URL) ?: '';
        }
        return '';
    }

    public function sanitizeEmbedUrl(string $url): string
    {
        $trimmed = trim($url);
        $parsed  = parse_url($trimmed);
        $host    = strtolower($parsed['host'] ?? '');

        foreach (self::ALLOWED_IFRAME_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return $this->sanitizeUrl($trimmed);
            }
        }
        return '';
    }

    // -------------------------------------------------------------------------
    // Form extraction (used by publish pipeline)
    // -------------------------------------------------------------------------

    public function extractForms(array $tree): array
    {
        $forms = [];
        $this->walkForForms($tree, $forms);
        return $forms;
    }

    protected function walkForForms(array $nodes, array &$forms): void
    {
        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'form') {
                $props   = $node['p'] ?? $node['props'] ?? [];
                $formKey = $props['formKey'] ?? ($node['id'] ?? 'form_' . uniqid());
                $forms[] = [
                    'node_id'  => $node['id'] ?? '',
                    'form_key' => $formKey,
                    'definition' => $props,
                ];
            }

            $children = $node['ch'] ?? $node['children'] ?? [];
            if (!empty($children) && is_array($children)) {
                $this->walkForForms($children, $forms);
            }
        }
    }
}
