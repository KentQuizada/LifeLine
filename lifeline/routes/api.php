<?php

// Served under /api/v1 (bootstrap/app.php). Public routes are stateless. Signed-in routes add the
// `web` middleware group: the normal login session cookie, plus the CSRF token on POST/PATCH/DELETE (DEC-015).

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Api\LiveMapController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\RequestMatchesController;
use App\Http\Controllers\Api\TrackRequestController;
use Illuminate\Support\Facades\Route;

Route::get('/requests/track/{reference}', TrackRequestController::class)
    ->middleware('throttle:30,1,track')
    ->name('api.requests.track');

Route::middleware(['web', 'auth', 'verified', 'role:donor,requester'])->group(function () {
    Route::get('/requests/{bloodRequest}/matches', RequestMatchesController::class)
        ->where('bloodRequest', '[0-9]{1,18}')
        ->middleware('throttle:60,1,matches')
        ->name('api.requests.matches');

    // Live map data (DEC-030); public/js/map.js asks again every 30 s while the page is visible.
    Route::get('/map', LiveMapController::class)
        ->middleware('throttle:60,1,map')
        ->name('api.map');

    Route::get('/notifications', [NotificationController::class, 'index'])
        ->middleware('throttle:60,1,alerts')
        ->name('api.notifications.index');
    // Live unread badge on every page (public/js/lifeline.js polls it once a minute while the page is visible).
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])
        ->middleware('throttle:30,1,alerts-count')
        ->name('api.notifications.count');
    // The first API write: the browser sends the CSRF token as X-CSRF-TOKEN (DEC-015).
    Route::post('/notifications/read', [NotificationController::class, 'markAllRead'])
        ->middleware('throttle:30,1,alerts-read')
        ->name('api.notifications.read');

    // Phone push notifications for this browser (DEC-029, public/js/push.js).
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])
        ->middleware('throttle:10,1,push')
        ->name('api.push.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])
        ->middleware('throttle:10,1,push')
        ->name('api.push.destroy');
});

// M2.6: statistics for the admin dashboard charts (public/js/admin-dashboard.js).
Route::middleware(['web', 'auth', 'verified', 'role:admin'])->group(function () {
    Route::get('/admin/stats', [DashboardController::class, 'stats'])
        ->middleware('throttle:60,1,admin-stats')
        ->name('api.admin.stats');
});
