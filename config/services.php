<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
	
	'appointment_plus' => [
		'base_url' => env(
			'APPOINTMENT_PLUS_BASE_URL',
			'https://ws.appointment-plus.com'
		),

		'site_id' => env('APPOINTMENT_PLUS_SITE_ID'),

		'api_key' => env('APPOINTMENT_PLUS_API_KEY'),

		'verify_ssl' => env('APPOINTMENT_PLUS_VERIFY_SSL', true),
	],

    'frontend' => [
        'url' => env('FRONTEND_URL', 'http://localhost:3000'),
        'admin_url' => env('FRONTEND_ADMIN_URL', 'http://localhost:3000'),
        'revalidate_secret' => env('REVALIDATE_SECRET'),
    ],

    'moodle' => [
        'url' => env('MOODLE_URL', 'https://learn.arabacademy.com'),
        'service' => env('MOODLE_SERVICE', 'moodle_mobile_app'),
        'token' => env('MOODLE_TOKEN', null),
        'enabled' => env('MOODLE_ENABLED', true),
    ],

];
