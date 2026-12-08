<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\SiteSetting;

$buttons = [
    [
        'id' => 'btn_free_lesson',
        'label' => 'Free Lesson',
        'url' => '/appointment-plus?service=free-lesson',
        'target' => '_self',
        'style' => 'accent',
        'enabled' => true,
    ],
    [
        'id' => 'btn_signup',
        'label' => 'Sign Up',
        'url' => '/signup',
        'target' => '_self',
        'style' => 'primary',
        'enabled' => true,
    ],
    [
        'id' => 'btn_login',
        'label' => 'Login',
        'url' => '/signin',
        'target' => '_self',
        'style' => 'outline',
        'enabled' => true,
    ],
    [
        'id' => 'btn_alpt',
        'label' => 'ALPT Login',
        'url' => 'https://alpt.arabacademy.com',
        'target' => '_blank',
        'style' => 'secondary',
        'enabled' => true,
    ],
];

SiteSetting::set('header_action_buttons', $buttons, 'header_buttons', 'json');

echo "header_action_buttons seeded into SiteSetting successfully!\n";
