<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use App\Models\Course;
use ZipArchive;

class ScormUploadController extends Controller
{
    /**
     * Upload and extract a Storyline / SCORM zip package for a course.
     */
    public function upload(Request $request, $courseId)
    {
        $request->validate([
            'scorm_file' => 'required|file|mimes:zip|max:524288', // Max 512MB
        ]);

        $course = Course::findOrFail($courseId);
        $file = $request->file('scorm_file');

        $destinationSubdir = "courses/{$course->id}";
        $destinationPath = storage_path("app/public/{$destinationSubdir}");

        // Ensure clean destination directory
        if (File::exists($destinationPath)) {
            File::deleteDirectory($destinationPath);
        }
        File::makeDirectory($destinationPath, 0755, true);

        // Open and extract ZIP archive
        $zip = new ZipArchive();
        $status = $zip->open($file->getRealPath());

        if ($status !== true) {
            return response()->json([
                'success' => false,
                'message' => 'فشل فتح ملف الـ ZIP، يرجى التأكد من سلامة الأرشيف.',
            ], 422);
        }

        // Validate every entry against Zip Slip (path traversal) and dangerous executable extensions
        $blockedExtensions = [
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar',
            'pl', 'py', 'cgi', 'asp', 'aspx', 'jsp', 'sh', 'bat', 'cmd',
            'exe', 'dll', 'htaccess', 'htpasswd',
        ];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if ($entryName === false) {
                $zip->close();
                return response()->json([
                    'success' => false,
                    'message' => 'ملف أرشيف غير صالح.',
                ], 422);
            }

            $normalized = str_replace('\\', '/', $entryName);
            if (
                str_contains($normalized, '../')
                || str_starts_with($normalized, '/')
                || preg_match('/^[A-Za-z]:/', $normalized)
            ) {
                $zip->close();
                return response()->json([
                    'success' => false,
                    'message' => 'الأرشيف يحتوي على مسارات غير آمنة.',
                ], 422);
            }

            // Skip directory entries
            if (str_ends_with($normalized, '/')) {
                continue;
            }

            $basename = basename($normalized);
            $ext = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
            if (in_array($ext, $blockedExtensions, true) || str_starts_with($basename, '.ht')) {
                $zip->close();
                return response()->json([
                    'success' => false,
                    'message' => "الأرشيف يحتوي على ملف غير مسموح به ({$basename}).",
                ], 422);
            }
        }

        $zip->extractTo($destinationPath);
        $zip->close();

        // Parse imsmanifest.xml to detect entry file and SCORM version
        $manifestPath = "{$destinationPath}/imsmanifest.xml";
        $launchPath = 'story.html';
        $scormVersion = '1.2';

        if (File::exists($manifestPath)) {
            try {
                $xml = simplexml_load_file($manifestPath);
                
                // Detect SCORM version
                $schemaVersion = (string) ($xml->metadata->schemaversion ?? '');
                if (stripos($schemaVersion, '2004') !== false || stripos($schemaVersion, 'CAM 1.3') !== false) {
                    $scormVersion = '2004';
                }

                // Detect entry launch file from primary resource
                if (isset($xml->resources->resource)) {
                    foreach ($xml->resources->resource as $res) {
                        $type = (string) $res['type'];
                        $href = (string) $res['href'];
                        if (!empty($href) && (stripos($type, 'webcontent') !== false || empty($type))) {
                            $launchPath = $href;
                            break;
                        }
                    }
                }
            } catch (\Exception $e) {
                // Fallback to searching known Storyline entry points
            }
        }

        // If manifest didn't resolve entry file, check common Storyline filenames
        if (!File::exists("{$destinationPath}/{$launchPath}")) {
            $commonEntries = ['story.html', 'index.html', 'index_lms.html', 'launcher.html'];
            foreach ($commonEntries as $entry) {
                if (File::exists("{$destinationPath}/{$entry}")) {
                    $launchPath = $entry;
                    break;
                }
            }
        }

        // Update Course Model
        $course->update([
            'scorm_package_path' => $destinationSubdir,
            'launch_path'        => $launchPath,
            'scorm_version'      => $scormVersion,
        ]);

        return response()->json([
            'success'       => true,
            'message'       => 'تم رفع وفك حزمة SCORM بنجاح!',
            'course_id'     => $course->id,
            'scorm_version' => $scormVersion,
            'launch_path'   => $launchPath,
            'preview_url'   => url("storage/{$destinationSubdir}/{$launchPath}"),
        ]);
    }

    /**
     * Delete existing SCORM package for a course.
     */
    public function delete($courseId)
    {
        $course = Course::findOrFail($courseId);

        $destinationSubdir = $course->scorm_package_path ?: "courses/{$course->id}";
        $destinationPath = storage_path("app/public/{$destinationSubdir}");

        if (File::exists($destinationPath)) {
            File::deleteDirectory($destinationPath);
        }

        $course->update([
            'scorm_package_path' => null,
            'launch_path'        => 'index.html',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم حذف حزمة SCORM بنجاح.',
        ]);
    }
}
