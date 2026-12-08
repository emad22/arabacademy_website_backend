<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MediaController extends Controller
{
    /**
     * Allowed MIME types for upload. SVG excluded (XSS risk unless sanitized).
     */
    private const ALLOWED_MIMES = 'jpg,jpeg,png,webp,gif,avif,pdf,mp4,webm,mov';

    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/avif',
        'application/pdf',
        'video/mp4',
        'video/webm',
        'video/quicktime',
    ];

    /**
     * List all media files.
     */
    public function index(Request $request): JsonResponse
    {
        $query = MediaFile::query();

        if ($folder = $request->get('folder')) {
            $query->where('folder', $folder);
        }

        if ($search = $request->get('search')) {
            // Must be wrapped in closure so folder filter isn't overridden by orWhere
            $query->where(function ($q) use ($search) {
                $q->where('file_name', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%");
            });
        }

        $perPage = min((int) $request->get('per_page', 24), 100);
        $files   = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data'    => $files->items(),
            'meta'    => [
                'current_page' => $files->currentPage(),
                'last_page'    => $files->lastPage(),
                'total'        => $files->total(),
            ],
        ]);
    }

    /**
     * Upload a single file with strict MIME validation.
     */
    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'max:20480', // 20MB
                'mimes:' . self::ALLOWED_MIMES,
                'mimetypes:' . implode(',', self::ALLOWED_MIME_TYPES),
            ],
            'folder'   => ['nullable', 'regex:/^[a-z0-9_\-]+(\/[a-z0-9_\-]+)*$/i', 'max:100'],
            'title'    => ['nullable', 'string', 'max:255'],
            'alt_text' => ['nullable', 'string', 'max:500'],
        ]);

        $uploaded = $request->file('file');

        // Double-check actual detected MIME (not just extension)
        $detectedMime = $uploaded->getMimeType();
        if (!in_array($detectedMime, self::ALLOWED_MIME_TYPES, true)) {
            return response()->json([
                'success' => false,
                'message' => 'File type not allowed. Detected MIME: ' . $detectedMime,
            ], 422);
        }

        // Sanitize original filename to prevent path traversal
        $originalName = pathinfo($uploaded->getClientOriginalName(), PATHINFO_FILENAME);
        $extension    = strtolower($uploaded->getClientOriginalExtension());
        $safeName     = Str::slug($originalName) . '_' . Str::random(8) . '.' . $extension;

        $folder = $request->get('folder', 'uploads');
        $path   = $uploaded->storeAs($folder, $safeName, 'public');

        $dimensions = null;
        if (str_starts_with($detectedMime, 'image/')) {
            $size = @getimagesize($uploaded->getRealPath());
            if ($size) {
                $dimensions = ['width' => $size[0], 'height' => $size[1]];
            }
        }

        $media = MediaFile::create([
            'title'       => $request->get('title', $originalName),
            'file_name'   => $safeName,
            'file_path'   => $path,
            'disk'        => 'public',
            'mime_type'   => $detectedMime,
            'file_size'   => $uploaded->getSize(),
            'width'       => $dimensions['width'] ?? null,
            'height'      => $dimensions['height'] ?? null,
            'folder'      => $folder,
            'alt_text'    => $request->get('alt_text'),
            'uploaded_by' => Auth::id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'File uploaded successfully.',
            'data'    => $media,
        ], 201);
    }

    /**
     * Delete media item.
     */
    public function destroy(int $id): JsonResponse
    {
        $media = MediaFile::findOrFail($id);
        Storage::disk($media->disk)->delete($media->file_path);
        $media->delete();

        return response()->json([
            'success' => true,
            'message' => 'File deleted successfully.',
        ]);
    }
}
