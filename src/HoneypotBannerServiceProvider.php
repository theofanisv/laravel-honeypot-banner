<?php

namespace Theograms\HoneypotBanner;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Theograms\HoneypotBanner\Commands\UnbanCommand;
use Theograms\HoneypotBanner\Http\Middleware\BlockBannedIps;

class HoneypotBannerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/honeypot-banner.php', 'honeypot-banner');

        $this->app->singleton(HoneypotBanner::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([UnbanCommand::class]);

            $this->publishes([
                __DIR__.'/../config/honeypot-banner.php' => config_path('honeypot-banner.php'),
            ], 'honeypot-banner-config');
        }

        $this->app->make(Router::class)->aliasMiddleware('honeypot', BlockBannedIps::class);

        // An address that matches no route runs no route middleware, so its 404 is caught here. For any other
        // status this costs one comparison.
        $this->app->make('events')->listen(RequestHandled::class, static function (RequestHandled $event): void {
            if ($event->response->getStatusCode() === 404) {
                app(HoneypotBanner::class)->inspect($event->request);
            }
        });

        // `cache:clear` empties the store that the bans are read from, and `optimize:clear`, part of most
        // deployments, runs it. The table still holds every ban, so they go back in.
        $this->app->make('events')->listen('cache:cleared', static function (): void {
            app(HoneypotBanner::class)->restore();
        });

        // Appended, not prepended: it has to run after TrustProxies to see the visitor's own address.
        if (config('honeypot-banner.enabled') && config('honeypot-banner.global')) {
            $this->app->make(Kernel::class)->pushMiddleware(BlockBannedIps::class);
        }
    }
}
