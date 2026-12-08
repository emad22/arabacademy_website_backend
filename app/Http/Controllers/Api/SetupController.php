<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⚠️  SECURITY: This controller runs migrate --force and CmsDatabaseSeeder.
 * It is ONLY permitted in local/staging environments.
 * In production, use: php artisan cms:setup
 */
class SetupController extends Controller
{
    public function setupCms(Request $request): JsonResponse
    {
        // Hard-block on production
        if (app()->isProduction()) {
            abort(403, 'Setup endpoint is disabled in production. Use: php artisan cms:setup');
        }

        try {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            $migrateOutput = \Illuminate\Support\Facades\Artisan::output();

            $seeder = new \Database\Seeders\CmsDatabaseSeeder();
            $seeder->run();

            return response()->json([
                'success'        => true,
                'message'        => 'CMS tables migrated and seeded successfully.',
                'migrate_output' => $migrateOutput,
                'env'            => app()->environment(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Setup error: ' . $e->getMessage(),
            ], 500);
        }
    }
}
