<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\JsonInsightController;
use App\Http\Controllers\PresentationController;
use App\Http\Middleware\InsightAccess;
use App\Http\Middleware\PrivateInsightResponse;
use Illuminate\Support\Facades\Route;

/*
 * Sign-in is required for every page below except /login (config insights.require_login, on by default).
 * Open without sign-in: /login, the /up health check, and static files in public/ such as
 * public/presentations/adw-293-lpc-holiday-race.html, which the web server serves without Laravel.
 */

Route::middleware([PrivateInsightResponse::class, InsightAccess::class.':login', 'guest'])->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

Route::middleware([PrivateInsightResponse::class, InsightAccess::class.':login', 'auth'])->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
});

Route::middleware([InsightAccess::class.':app'])->group(function () {
    Route::view('/', 'dashboard')->name('dashboard');

    foreach (config('delco.modules') as $slug => $module) {
        Route::view('/'.$slug, 'module', ['module' => $module])->name($slug);
    }

    // Not /presentations: that is the public folder, and a folder with a route's name makes nginx answer 403.
    Route::get('/library/presentations', [PresentationController::class, 'index'])->name('presentations.index');
});

Route::middleware([PrivateInsightResponse::class, InsightAccess::class.':app'])->group(function () {
    Route::get('/insights', [JsonInsightController::class, 'index'])->name('insights.index');
    Route::post('/insights', [JsonInsightController::class, 'upload'])->middleware('throttle:10,1')->name('insights.upload');
    Route::get('/insights/{upload}', [JsonInsightController::class, 'show'])->name('insights.show');
    Route::get('/insights/{upload}/export', [JsonInsightController::class, 'export'])->name('insights.export');
});
