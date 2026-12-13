<?php

use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminDataImportController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BusController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\FavouriteController;
use App\Http\Controllers\Api\GpsContributionController;
use App\Http\Controllers\Api\LiveMapController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ReportExportController;
use App\Http\Controllers\Api\RouteController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\StopController;
use App\Http\Controllers\Api\TripController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'success' => true,
    'service' => 'UTransit API',
    'organization' => config('utransit.organization'),
    'tagline' => config('utransit.tagline'),
    'timestamp' => now()->toIso8601String(),
]));

// Authentication (rate limited)
Route::prefix('auth')->middleware('throttle:20,1')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Public / Read-only transit discovery APIs
Route::middleware('throttle:120,1')->group(function (): void {
    Route::get('/buses', [BusController::class, 'index']);
    Route::get('/buses/{bus}', [BusController::class, 'show']);
    Route::get('/buses/{bus}/live', [BusController::class, 'live']);
    Route::get('/buses/{bus}/route', [BusController::class, 'route']);

    Route::get('/routes', [RouteController::class, 'index']);
    Route::get('/routes/{route}', [RouteController::class, 'show']);

    Route::get('/stops', [StopController::class, 'index']);
    Route::get('/stops/{stop}/arrivals', [StopController::class, 'arrivals']);

    Route::get('/live/map', [LiveMapController::class, 'index']);
    Route::get('/schedules', [ScheduleController::class, 'index']);
    Route::get('/trips', [TripController::class, 'index']);
    Route::get('/trips/{trip}', [TripController::class, 'show']);
    Route::get('/trips/{trip}/eta', [LiveMapController::class, 'tripEta']);
    Route::get('/announcements', [AnnouncementController::class, 'index']);
});

// Authenticated APIs
Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::patch('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/fcm-token', [AuthController::class, 'updateFcmToken']);
    });

    // Passenger GPS Crowdsourcing (rate limited)
    Route::prefix('gps')->middleware('throttle:60,1')->group(function (): void {
        Route::get('/active-session', [GpsContributionController::class, 'activeSession']);
        Route::post('/start-session', [GpsContributionController::class, 'startSession']);
        Route::post('/contribute', [GpsContributionController::class, 'contribute']);
        Route::post('/stop-session', [GpsContributionController::class, 'stopSession']);
    });

    // Favourites & Notifications
    Route::get('/favourites', [FavouriteController::class, 'index']);
    Route::post('/favourites', [FavouriteController::class, 'store']);
    Route::delete('/favourites/{type}/{targetId}', [FavouriteController::class, 'destroy']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

    // Community: Real-time Chat, Passenger Reports, Lost & Found
    Route::get('/conversations', [ChatController::class, 'conversations']);
    Route::get('/conversations/{conversation}/messages', [ChatController::class, 'messages']);
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'sendMessage'])->middleware('throttle:30,1');
    Route::post('/messages/{message}/react', [ChatController::class, 'react']);

    Route::get('/reports', [CommunityController::class, 'reports']);
    Route::post('/reports', [CommunityController::class, 'storeReport'])->middleware('throttle:15,1');

    Route::get('/lost-found', [CommunityController::class, 'lostFound']);
    Route::post('/lost-found', [CommunityController::class, 'storeLostFound'])->middleware('throttle:15,1');
    Route::patch('/lost-found/{item}', [CommunityController::class, 'updateLostFound']);

    // Transport Admin & Super Admin APIs
    Route::prefix('admin')->middleware('role:transport_admin,super_admin')->group(function (): void {
        Route::get('/dashboard', [AdminDashboardController::class, 'overview']);
        Route::get('/gps-monitoring', [AdminDashboardController::class, 'gpsMonitoring']);
        Route::get('/audit-logs', [AdminDashboardController::class, 'auditLogs']);

        Route::get('/users', [AdminDashboardController::class, 'users']);
        Route::patch('/users/{user}', [AdminDashboardController::class, 'updateUser']);

        Route::post('/buses', [BusController::class, 'store']);
        Route::put('/buses/{bus}', [BusController::class, 'update']);
        Route::delete('/buses/{bus}', [BusController::class, 'destroy']);

        Route::post('/routes', [RouteController::class, 'store']);
        Route::put('/routes/{route}', [RouteController::class, 'update']);
        Route::delete('/routes/{route}', [RouteController::class, 'destroy']);

        Route::post('/stops', [StopController::class, 'store']);
        Route::put('/stops/{stop}', [StopController::class, 'update']);
        Route::delete('/stops/{stop}', [StopController::class, 'destroy']);

        Route::post('/schedules', [ScheduleController::class, 'store']);
        Route::put('/schedules/{schedule}', [ScheduleController::class, 'update']);
        Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy']);

        Route::post('/trips', [TripController::class, 'store']);
        Route::post('/trips/{trip}/end', [TripController::class, 'end']);

        Route::post('/announcements', [AnnouncementController::class, 'store']);
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy']);

        Route::delete('/messages/{message}', [ChatController::class, 'deleteMessage']);
        Route::post('/conversations/{conversation}/lock', [ChatController::class, 'toggleLock']);
        Route::patch('/reports/{report}', [CommunityController::class, 'reviewReport']);

        Route::get('/analytics', [ReportExportController::class, 'analytics']);
        Route::get('/analytics/export', [ReportExportController::class, 'exportCsv']);

        // Real DIU Data Management & CSV Import
        Route::get('/data-health', [AdminDataImportController::class, 'dataHealth']);
        Route::post('/import/{entity}', [AdminDataImportController::class, 'importCsv']);
        Route::delete('/demo-data', [AdminDataImportController::class, 'purgeDemoData']);
    });
});
