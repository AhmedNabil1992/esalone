<?php

use App\Http\Controllers\FallbackNotFoundController;
use App\Http\Controllers\HealthCheckController;
use Illuminate\Support\Facades\Route;

foreach (config('tenancy.central_domains', []) as $centralDomain) {
    Route::domain($centralDomain)->group(function () use ($centralDomain) {
        $landingRoute = Route::view('/', 'landing');

        Route::redirect('/dashboard', '/admin')->name('dashboard');

        require __DIR__.'/settings.php';

        if ($centralDomain === config('tenancy.central_domains.0')) {
            $landingRoute->name('home');
        }

        Route::fallback(FallbackNotFoundController::class);
    });
}

// Health check يصلح للمراقبة الخارجية
Route::get('/health', HealthCheckController::class)->name('health');
