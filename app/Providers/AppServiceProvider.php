<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::preventLazyLoading($this->app->environment('local', 'testing'));

        RateLimiter::for('login', function (Request $request) {
            $ip = $request->ip();
            $email = $request->post('email');
            $limits = [Limit::perMinute(config('auth.login_per_ip'))->by('ip:'.$ip)];

            if (is_string($email) && $email !== '') {
                $account = hash('sha256', mb_strtolower(trim($email)));
                $limits[] = Limit::perMinute(5)->by('account-ip:'.$account.':'.$ip);
                $limits[] = Limit::perMinute(10)->by('account:'.$account);
            }

            return $limits;
        });
    }
}
