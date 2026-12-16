<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The form is open to anyone, and each request emails logistics. A whole office can
        // share one address, so this only stops floods.
        $refuse = fn () => response()->json(['message' => 'Too many requests were sent from here. Please try again later, or call logistics.'], 429);

        RateLimiter::for('vehicle-requests', fn (Request $request) => [
            Limit::perMinute(10)->by('minute:'.$request->ip())->response($refuse),
            Limit::perDay(200)->by('day:'.$request->ip())->response($refuse),
        ]);

        // Chit numbers are random. This stops anyone from trying them in bulk
        $slowDown = fn () => response()->json(['message' => 'Too many chit numbers were looked up from here. Please try again later, or call logistics.'], 429);

        RateLimiter::for('track-request', fn (Request $request) => [
            Limit::perMinute(20)->by('track-minute:'.$request->ip())->response($slowDown),
            Limit::perDay(500)->by('track-day:'.$request->ip())->response($slowDown),
        ]);
    }
}
