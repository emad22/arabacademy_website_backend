<?php

namespace App\Services\Shortcodes;

use Illuminate\Support\Facades\Cache;

class ShortcodeRegistry
{
    /** @var array<string, ShortcodeInterface> */
    protected array $shortcodes = [];

    public function __construct()
    {
        // Register default shortcodes
        $this->register(new CoursesShortcode());
    }

    public function register(ShortcodeInterface $shortcode): self
    {
        $this->shortcodes[$shortcode->name()] = $shortcode;
        return $this;
    }

    public function get(string $name): ?ShortcodeInterface
    {
        return $this->shortcodes[$name] ?? null;
    }

    public function getAll(): array
    {
        $result = [];
        foreach ($this->shortcodes as $name => $shortcode) {
            $result[] = [
                'name' => $name,
                'description' => $shortcode->description(),
                'attributes' => $shortcode->attributes(),
            ];
        }
        return $result;
    }

    /**
     * Parses a shortcode string like `[courses category="MSA" limit="6"]`
     * Grammar: [name attr="value" attr2="value"] (double-quoted values only)
     *
     * @return array{name: string, attrs: array<string, string>}|null
     */
    public function parse(string $raw): ?array
    {
        $trimmed = trim($raw);
        if (!str_starts_with($trimmed, '[') || !str_ends_with($trimmed, ']')) {
            return null;
        }

        // Match tag name and attribute string
        if (!preg_match('/^\[([a-zA-Z0-9_-]+)(.*)\]$/s', $trimmed, $matches)) {
            return null;
        }

        $name = strtolower(trim($matches[1]));
        $attrStr = $matches[2];

        // Parse double-quoted attributes strictly
        $attrs = [];
        if (!empty(trim($attrStr))) {
            // Every attribute must strictly match whitespace + key="value" format
            if (!preg_match('/^(\s+[a-zA-Z0-9_-]+="[^"]*")*\s*$/s', $attrStr)) {
                return null;
            }

            if (preg_match_all('/([a-zA-Z0-9_-]+)="([^"]*)"/', $attrStr, $attrMatches, PREG_SET_ORDER)) {
                foreach ($attrMatches as $m) {
                    $attrs[$m[1]] = $m[2];
                }
            }
        }

        return [
            'name' => $name,
            'attrs' => $attrs,
        ];
    }

    /**
     * Resolves a raw shortcode string to its normalized payload.
     * Uses caching (5 minutes) for speed.
     */
    public function resolve(string $raw): array
    {
        $parsed = $this->parse($raw);
        if (!$parsed) {
            return ['items' => []];
        }

        $handler = $this->get($parsed['name']);
        if (!$handler) {
            return ['items' => []];
        }

        $cacheKey = 'shortcode:' . $parsed['name'] . ':' . md5(json_encode($parsed['attrs']));

        return Cache::remember($cacheKey, 300, function () use ($handler, $parsed) {
            return $handler->resolve($parsed['attrs']);
        });
    }

    /**
     * Walk a builder tree, collect all unique shortcode strings,
     * resolve each, and return a dictionary mapping `[raw]` => payload.
     */
    public function collectFromTree(array $tree): array
    {
        $shortcodes = [];
        $this->walkTreeForShortcodes($tree, $shortcodes);

        $resolvedMap = [];
        foreach (array_unique($shortcodes) as $sc) {
            $resolvedMap[$sc] = $this->resolve($sc);
        }

        return $resolvedMap;
    }

    protected function walkTreeForShortcodes(array $nodes, array &$shortcodes): void
    {
        foreach ($nodes as $node) {
            // Support both v4 compact ('p') and legacy ('props') keys
            $props = $node['p'] ?? $node['props'] ?? [];

            if (!empty($props) && is_array($props)) {
                // Direct shortcode prop
                if (!empty($props['shortcode']) && is_string($props['shortcode'])) {
                    $shortcodes[] = trim($props['shortcode']);
                }

                // Tabs with shortcode in tab definitions
                if (!empty($props['tabs']) && is_array($props['tabs'])) {
                    foreach ($props['tabs'] as $tab) {
                        if (!empty($tab['shortcode']) && is_string($tab['shortcode'])) {
                            $shortcodes[] = trim($tab['shortcode']);
                        }
                    }
                }
            }

            // Support both v4 compact ('ch') and legacy ('children') keys
            $children = $node['ch'] ?? $node['children'] ?? [];
            if (!empty($children) && is_array($children)) {
                $this->walkTreeForShortcodes($children, $shortcodes);
            }
        }
    }
}
