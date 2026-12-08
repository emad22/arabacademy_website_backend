<?php

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Services\Shortcodes\ShortcodeRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShortcodeController extends Controller
{
    public function __construct(protected ShortcodeRegistry $registry) {}

    /**
     * GET /api/v1/cms/shortcodes
     * Return registry metadata for editor hints.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->registry->getAll(),
        ]);
    }

    /**
     * POST /api/v1/cms/shortcodes/preview
     * Body: { shortcode: "[courses limit=\"6\"]" }
     * Returns resolved items for editor preview.
     */
    public function preview(Request $request): JsonResponse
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
