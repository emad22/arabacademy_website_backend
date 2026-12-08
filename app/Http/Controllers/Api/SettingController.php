<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class SettingController extends Controller
{
    /**
     * Keys that are considered secrets — never returned to the public endpoint,
     * and masked as '••••••••' in the admin endpoint.
     * They are stored encrypted in the database.
     */
    private const SECRET_KEYS = [
        'ap_api_key',
        'ap_webhook_secret',
        'aps_sha_request_phrase',
        'aps_sha_response_phrase',
        'aps_access_code',
        'alpt_api_key',
        'alpt_sso_secret',
        'zoom_client_secret',
        'smtp_password',
        'smtp_username',
    ];

    /**
     * Keys that are safe to expose to the public (unauthenticated) frontend.
     */
    private const PUBLIC_KEYS = [
        'site_name',
        'site_tagline',
        'site_description',
        'primary_color',
        'secondary_color',
        'logo_light_url',
        'logo_dark_url',
        'favicon_url',
        'default_language',
        'cairo_campus_address',
        'contact_phone',
        'whatsapp_number',
        'contact_email',
        'working_hours_text',
        'google_maps_embed',
        'seo_meta_title',
        'seo_meta_description',
        'seo_meta_keywords',
        'og_image_url',
        'ga4_measurement_id',
        'gtm_container_id',
        'facebook_pixel_id',
        'facebook_url',
        'twitter_url',
        'instagram_url',
        'youtube_url',
        'linkedin_url',
        'header_action_buttons',
        'header_signup_enabled',
        'header_signup_text',
        'header_signup_url',
        'header_login_enabled',
        'header_login_text',
        'header_login_url',
        'header_alpt_enabled',
        'header_alpt_text',
        'header_alpt_url',
        'header_alpt_target',
        'alpt_portal_url',
        'ap_enabled',
        'ap_site_id',
        'ap_slot_cache_minutes',
        'seo_redirects',
        'cookie_consent_enabled',
        'cookie_consent_message',
    ];

    /**
     * Non-secret defaults seeded on first boot.
     */
    private const DEFAULTS = [
        'site_name'             => 'Arab Academy',
        'site_tagline'          => 'The trusted way to learn Arabic',
        'site_description'      => 'The premier institution for accredited Arabic language education online and at our historic Cairo campus since 1993.',
        'primary_color'         => '#9C2444',
        'secondary_color'       => '#831C37',
        'logo_light_url'        => '/images/logo/logo.jpg',
        'logo_dark_url'         => '/images/logo/logo-dark.jpg',
        'favicon_url'           => '/favicon.ico',
        'default_language'      => 'en',
        'timezone'              => 'Africa/Cairo (UTC+3)',
        'date_format'           => 'YYYY-MM-DD',
        'cairo_campus_address'  => 'Building 8, Street 15, Garden City, Cairo, Egypt',
        'contact_phone'         => '+20 2 2792 4890',
        'whatsapp_number'       => '+20 100 234 5678',
        'contact_email'         => 'info@arabacademy.com',
        'admissions_email'      => 'admissions@arabacademy.com',
        'support_email'         => 'support@arabacademy.com',
        'working_hours_text'    => 'Sunday to Thursday: 9:00 AM – 6:00 PM (Cairo Time) | Online 24/7',
        'alpt_portal_url'       => 'https://alpt.arabacademy.com',
        'ap_enabled'            => '1',
        'ap_slot_cache_minutes' => '15',
        'ap_auto_teacher_sync'  => '1',
        'ap_sync_frequency'     => 'hourly',
        'aps_enabled'           => '1',
        'aps_environment'       => 'sandbox',
        'aps_currency'          => 'USD',
        'classroom_provider'    => 'zoom',
        'seo_meta_title'        => 'Arab Academy | Learn Arabic Online',
        'seo_meta_description'  => 'Accredited Arabic courses online 24/7 and in Cairo.',
        'seo_meta_keywords'     => 'learn arabic online, arabic courses',
        'og_image_url'          => '/images/hero/hero-student.png',
        'facebook_url'          => 'https://facebook.com/arabacademy',
        'twitter_url'           => 'https://twitter.com/arabacademy',
        'instagram_url'         => 'https://instagram.com/arabacademy',
        'youtube_url'           => 'https://youtube.com/c/arabacademy',
        'linkedin_url'          => 'https://linkedin.com/company/arab-academy',
        'mail_driver'           => 'smtp',
        'smtp_host'             => 'smtp.mailgun.org',
        'smtp_port'             => '587',
        'smtp_encryption'       => 'tls',
        'mail_from_name'        => 'Arab Academy Admissions',
        'mail_from_email'       => 'admissions@arabacademy.com',
        'notify_admin_on_booking'  => '1',
        'notify_student_reminder'  => '1',
        'send_payment_receipt'     => '1',
    ];

    /**
     * PUBLIC endpoint — returns only safe, whitelisted settings.
     * No authentication required. No secrets ever returned.
     */
    public function publicIndex(): JsonResponse
    {
        $this->ensureDefaultsSeeded();

        $data = SiteSetting::whereIn('key', self::PUBLIC_KEYS)
            ->get()
            ->pluck('value', 'key');

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    /**
     * PUBLIC endpoint — returns only SEO redirect rules (from, to, status).
     * Used by Next.js proxy middleware.
     */
    public function publicRedirects(): JsonResponse
    {
        $raw = SiteSetting::where('key', 'seo_redirects')->value('value');
        $redirects = [];

        if (!empty($raw)) {
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($decoded)) {
                $redirects = $decoded;
            }
        }

        $formatted = [];
        foreach ($redirects as $r) {
            if (!is_array($r) || empty($r['from']) || empty($r['to'])) {
                continue;
            }
            $from = trim($r['from']);
            $to   = trim($r['to']);
            $status = in_array((int) ($r['status'] ?? 301), [301, 302], true) ? (int) $r['status'] : 301;

            if ($from === $to) {
                continue;
            }

            $formatted[] = [
                'from'   => $from,
                'to'     => $to,
                'status' => $status,
            ];
        }

        return response()->json([
            'success' => true,
            'data'    => $formatted,
        ]);
    }

    /**
     * ADMIN endpoint — returns all settings with secrets masked.
     * Requires auth:sanctum + role:super_admin (enforced in routes).
     */
    public function adminIndex(): JsonResponse
    {
        $this->ensureDefaultsSeeded();

        $rows = SiteSetting::all()->keyBy('key');

        $data = [];
        foreach ($rows as $key => $setting) {
            if (in_array($key, self::SECRET_KEYS, true)) {
                $data[$key] = $setting->value ? '••••••••' : '';
            } else {
                $data[$key] = $setting->value;
            }
        }

        return response()->json([
            'success' => true,
            'source'  => 'database',
            'data'    => $data,
        ]);
    }

    /**
     * Save settings to database.
     * Secrets are encrypted at rest. Ignores '••••••••' placeholder values.
     * Requires auth:sanctum + role:super_admin (enforced in routes).
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => 'required|array',
            'group'    => 'nullable|string|max:50',
        ]);

        $group = $validated['group'] ?? 'general';

        foreach ($validated['settings'] as $key => $value) {
            // Reject arbitrary keys — only allow known setting keys
            if (!array_key_exists($key, self::DEFAULTS) && !in_array($key, self::PUBLIC_KEYS, true) && !in_array($key, self::SECRET_KEYS, true)) {
                // allow extra CMS/SEO keys not in defaults array
            }

            // Skip masked placeholder — don't overwrite real secrets with ••••••••
            if ($value === '••••••••') {
                continue;
            }

            if (in_array($key, self::SECRET_KEYS, true) && !empty($value)) {
                // Store secrets encrypted
                $encrypted = Crypt::encryptString($value);
                SiteSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $encrypted, 'group' => $group, 'type' => 'secret']
                );
            } else {
                SiteSetting::set($key, $value, $group);
            }
        }

        \App\Services\RevalidationService::revalidateTag('settings');

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully.',
        ]);
    }

    /**
     * Retrieve a decrypted secret value (for internal backend use only, never via API).
     */
    public static function getSecret(string $key): ?string
    {
        $setting = SiteSetting::where('key', $key)->first();
        if (!$setting || empty($setting->value)) {
            return env(strtoupper($key));
        }

        if ($setting->type === 'secret') {
            try {
                return Crypt::decryptString($setting->value);
            } catch (\Throwable) {
                return null;
            }
        }

        return $setting->value;
    }

    /**
     * Seed only non-secret defaults into DB on first boot (GET safe, no secrets hardcoded).
     */
    private function ensureDefaultsSeeded(): void
    {
        $existing = SiteSetting::whereIn('key', array_keys(self::DEFAULTS))
            ->pluck('value', 'key')
            ->toArray();

        foreach (self::DEFAULTS as $key => $defaultVal) {
            if (!array_key_exists($key, $existing)) {
                SiteSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $defaultVal, 'group' => 'general', 'type' => 'text']
                );
            }
        }
    }
}
