<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Shortcodes\ShortcodeRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShortcodeController extends Controller
{
    public function __construct(
        protected ShortcodeRegistry $registry
    ) {}

    /**
     * GET /api/v1/cms/shortcodes
     * List all registered shortcodes with descriptions and attributes (for editor autocompletion).
     */
    public function registry(): JsonResponse
    {
        return response()->json([
            'data' => $this->registry->getAll(),
        ]);
    }

    /**
     * POST /api/v1/cms/shortcodes/resolve
     * Resolves a shortcode string for live preview in the editor.
     */
    public function resolve(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shortcode' => 'required|string|max:500',
        ]);

        $result = $this->registry->resolve($validated['shortcode']);

        return response()->json([
            'data' => $result,
        ]);
    }
}
