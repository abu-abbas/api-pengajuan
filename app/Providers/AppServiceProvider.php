<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = $request->post('email');
            $limits = [Limit::perMinute(5)->by('ip:'.$request->ip())];

            if (is_string($email)) {
                $limits[] = Limit::perMinute(10)->by('account:'.hash('sha256', strtolower($email)));
            }

            return $limits;
        });
    }
}
