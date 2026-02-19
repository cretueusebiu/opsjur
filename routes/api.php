<?php

declare(strict_types=1);

use App\Http\Controllers\AgentController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

RateLimiter::for('agent-report', function ($request) {
    $server = $request->attributes->get('server');

    return $server
        ? Limit::perMinute(1)->by('agent-report:'.$server->id)
        : Limit::perMinute(10);
});

Route::prefix('agent')->middleware('agent')->group(function () {
    Route::post('/register', [AgentController::class, 'register']);
    Route::post('/report', [AgentController::class, 'report'])->middleware('throttle:agent-report');
    Route::get('/version', [AgentController::class, 'version']);
    Route::get('/download', [AgentController::class, 'download']);
    Route::get('/checksum', [AgentController::class, 'checksum']);
    Route::get('/bootstrap', [AgentController::class, 'bootstrap']);
});
