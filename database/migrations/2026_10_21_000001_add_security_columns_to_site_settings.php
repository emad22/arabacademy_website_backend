<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('site_settings', 'is_public')) {
                $table->boolean('is_public')->default(false)->after('type')
                    ->comment('If true, key is returned by the public /public/settings endpoint');
            }
            if (!Schema::hasColumn('site_settings', 'is_secret')) {
                $table->boolean('is_secret')->default(false)->after('is_public')
                    ->comment('If true, value is stored encrypted and masked as •••• in admin');
            }
        });

        // Mark known public keys
        $publicKeys = [
            'site_name', 'site_tagline', 'site_description',
            'primary_color', 'secondary_color',
            'logo_light_url', 'logo_dark_url', 'favicon_url', 'default_language',
            'cairo_campus_address', 'contact_phone', 'whatsapp_number',
            'contact_email', 'working_hours_text', 'google_maps_embed',
            'seo_meta_title', 'seo_meta_description', 'seo_meta_keywords', 'og_image_url',
            'ga4_measurement_id', 'gtm_container_id', 'facebook_pixel_id',
            'facebook_url', 'twitter_url', 'instagram_url', 'youtube_url', 'linkedin_url',
            'header_action_buttons', 'header_signup_enabled', 'header_signup_text', 'header_signup_url',
            'header_login_enabled', 'header_login_text', 'header_login_url',
            'header_alpt_enabled', 'header_alpt_text', 'header_alpt_url', 'header_alpt_target',
            'alpt_portal_url', 'ap_enabled', 'ap_site_id', 'ap_slot_cache_minutes',
            'seo_redirects', 'cookie_consent_enabled', 'cookie_consent_message',
        ];

        DB::table('site_settings')
            ->whereIn('key', $publicKeys)
            ->update(['is_public' => true]);

        // Mark known secret keys
        $secretKeys = [
            'ap_api_key', 'ap_webhook_secret',
            'aps_sha_request_phrase', 'aps_sha_response_phrase', 'aps_access_code',
            'alpt_api_key', 'alpt_sso_secret',
            'zoom_client_secret',
            'smtp_password', 'smtp_username',
        ];

        DB::table('site_settings')
            ->whereIn('key', $secretKeys)
            ->update(['is_secret' => true, 'type' => 'secret']);
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['is_public', 'is_secret']);
        });
    }
};
