<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Hash;

Route::get('/', function () {
    return view('welcome');
});

// ------------------------------------------------------------------
// LMS SCORM Web/Mobile Player (Token-protected)
// ------------------------------------------------------------------
Route::get('/lms/player/{course}', [\App\Http\Controllers\LmsPlayerController::class, 'showPlayer']);

