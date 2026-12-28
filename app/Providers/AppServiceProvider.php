<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        Gate::before(function (User $user, string $ability): ?bool {
            $freshUser = User::query()->find($user->getAuthIdentifier());

            return $freshUser && $freshUser->is_active ? null : false;
        });

        RateLimiter::for('login', function (Request $request): array {
            $limits = [
                Limit::perMinute(10)->by('login-ip:'.$request->ip()),
            ];
            $username = strtolower(trim((string) $request->input('username')));
            if ($username !== '') {
                $limits[] = Limit::perMinute(10)->by('login-account:'.hash('sha256', $username));
            }

            return $limits;
        });

        // Memaksa URL menjadi HTTPS jika diakses lewat terowongan publik
        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
            URL::forceScheme('https');
        }
    }
}
