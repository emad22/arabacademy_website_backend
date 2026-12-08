<?php

namespace App\Services\Builder;

/**
 * TreeValidator — validates the overall shape of a v4 PageDoc.
 *
 * Returns an array of human-readable error strings.
 * An empty array means the document is valid.
 */
class TreeValidator
{
    private const SCHEMA_VERSION = 4;
    private const MAX_DEPTH      = TreeSanitizer::MAX_DEPTH;
    private const MAX_NODES      = TreeSanitizer::MAX_NODE_COUNT;
    private const MAX_BYTES      = TreeSanitizer::MAX_JSON_BYTES;

    /**
     * Validate a fully-decoded PageDoc array.
     *
     * @param  array  $doc  Decoded PageDoc
     * @return string[]  Array of error messages; empty = valid
     */
    public function validate(array $doc): array
    {
        $errors = [];

        // --- Schema version ---
        if (($doc['schemaVersion'] ?? null) !== self::SCHEMA_VERSION) {
            $errors[] = 'schemaVersion must be ' . self::SCHEMA_VERSION;
        }

        // --- Top-level keys ---
        if (!isset($doc['tree']) || !is_array($doc['tree'])) {
            $errors[] = 'doc.tree must be an array';
            return $errors; // can't validate further without a tree
        }

        if (!isset($doc['page']) || !is_array($doc['page'])) {
            $errors[] = 'doc.page must be an object';
        } else {
            $errors = array_merge($errors, $this->validatePageMeta($doc['page']));
        }

        // --- Payload size ---
        $json = json_encode($doc);
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            $errors[] = 'Document exceeds maximum size of 2 MB';
            return $errors;
        }

        // --- Tree structure ---
        $nodeCount = 0;
        $seenIds   = [];
        $treeErrors = $this->validateNodes($doc['tree'], 1, $nodeCount, $seenIds);
        $errors = array_merge($errors, $treeErrors);

        return $errors;
    }

    // -------------------------------------------------------------------------

    private function validatePageMeta(array $page): array
    {
        $errors = [];
        foreach (['css', 'js', 'head', 'bodyClass'] as $field) {
            if (isset($page[$field]) && !is_string($page[$field])) {
                $errors[] = "doc.page.{$field} must be a string";
            }
        }
        return $errors;
    }

    /**
     * Recursively validate nodes. Returns error strings.
     *
     * @param  array   $nodes
     * @param  int     $depth
     * @param  int    &$count   Running total of nodes seen
     * @param  array  &$seenIds Tracks IDs for uniqueness check
     * @return string[]
     */
    private function validateNodes(array $nodes, int $depth, int &$count, array &$seenIds): array
    {
        $errors = [];

        if ($depth > self::MAX_DEPTH) {
            return ['Tree nesting exceeds maximum depth of ' . self::MAX_DEPTH];
        }

        foreach ($nodes as $index => $node) {
            if (!is_array($node)) {
                $errors[] = "Node at depth {$depth}[{$index}] is not an object";
                continue;
            }

            // id
            if (empty($node['id']) || !is_string($node['id'])) {
                $errors[] = "Node at depth {$depth}[{$index}] is missing a valid 'id'";
            } else {
                $id = (string) $node['id'];
                if (isset($seenIds[$id])) {
                    $errors[] = "Duplicate node id '{$id}'";
                } else {
                    $seenIds[$id] = true;
                }
            }

            // type
            if (empty($node['type']) || !is_string($node['type'])) {
                $errors[] = "Node '{$node['id']}' is missing a valid 'type'";
            } elseif (!in_array($node['type'], TreeSanitizer::ALLOWED_NODE_TYPES, true)) {
                $errors[] = "Unknown widget type '{$node['type']}'";
            }

            // p (props)
            if (isset($node['p']) && !is_array($node['p'])) {
                $errors[] = "Node '{$node['id']}' field 'p' must be an object";
            }

            // s (style block)
            if (isset($node['s']) && !is_array($node['s'])) {
                $errors[] = "Node '{$node['id']}' field 's' must be an object";
            }

            // ch (children)
            $children = $node['ch'] ?? $node['children'] ?? [];
            if (!empty($children) && !is_array($children)) {
                $errors[] = "Node '{$node['id']}' field 'ch' must be an array";
                $children = [];
            }

            $count++;
            if ($count > self::MAX_NODES) {
                return array_merge($errors, ['Tree exceeds maximum node count of ' . self::MAX_NODES]);
            }

            if (!empty($children)) {
                $childErrors = $this->validateNodes($children, $depth + 1, $count, $seenIds);
                $errors = array_merge($errors, $childErrors);
            }
        }

        return $errors;
    }
}
