<?php

namespace App\Providers;

use App\Models\Order;
use App\Models\User;
use App\Policies\OrderPolicy;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\ApiDocs\DescribeOperation;
use Dedoc\Scramble\Scramble;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGatewayManager::class);
        // Singleton: holds the "auditing paused" flag that seeders toggle.
        $this->app->singleton(AuditLogger::class);
    }

    public function boot(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);

        // Shared by every queued email (see Notifications\Concerns\QueuesEmail).
        RateLimiter::for('outgoing-mail', fn (): Limit => Limit::perSecond(max(1, (int) config('naijafresh.mail.limit')), max(1, (int) config('naijafresh.mail.per_seconds'))));

        // Scramble's docs: open in local; elsewhere only when NAIJAFRESH_DOCS_PUBLIC is on.
        // The callback accepts a guest (null user), because the docs page has no sign-in.
        Gate::define('viewApiDocs', fn (?User $user = null): bool => (bool) config('naijafresh.docs.public'));

        Scramble::configure()->withOperationTransformers(new DescribeOperation);

        $this->configureAuthRateLimits();
    }

    /**
     * A loose cap per address on sign-in and sign-up, against floods. It is not a
     * defence against guessing one account's password (see Services\Auth\LoginAttempts):
     * the address comes from a header the visitor controls, so it can be changed,
     * and visitors reaching the API through the frontend proxy can also share one.
     */
    private function configureAuthRateLimits(): void
    {
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute((int) config('naijafresh.auth.login_per_address'))
            ->by('login-address:'.$request->ip()));

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute((int) config('naijafresh.auth.register_per_address'))
            ->by('register-address:'.$request->ip()));
    }
}
