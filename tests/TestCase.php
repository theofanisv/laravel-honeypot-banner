<?php

namespace Theograms\HoneypotBanner\Tests;

use Illuminate\Contracts\Cache\Store;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use Theograms\HoneypotBanner\HoneypotBannerServiceProvider;

abstract class TestCase extends Orchestra
{
    use LazilyRefreshDatabase;

    /**
     * A public address, from a range reserved for documentation.
     */
    public const VISITOR = '203.0.113.7';

    protected function getPackageProviders($app): array
    {
        return [HoneypotBannerServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
    }

    protected function defineRoutes($router): void
    {
        $router->get('/open', fn () => 'open');
        $router->get('/guarded', fn () => 'guarded')->middleware('honeypot');
        $router->get('/served/.env', fn () => 'served');
    }

    /**
     * Makes the requests that follow come from the given address.
     */
    protected function visitingFrom(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    /**
     * Gets the given IP banned, by three honeypot requests.
     */
    protected function ban(string $ip): static
    {
        $this->visitingFrom($ip);

        foreach (['/.env', '/.git/config', '/wp-login.php'] as $path) {
            $this->get($path)->assertNotFound();
        }

        return $this;
    }

    /**
     * Adds a guard on Laravel's `token` driver, which reads the request alone, and one user who holds the token.
     */
    protected function addTokenGuard(string $guard, string $token): void
    {
        Schema::create("{$guard}_users", function (Blueprint $table): void {
            $table->id();
            $table->string('api_token');
        });
        DB::table("{$guard}_users")->insert(['api_token' => $token]);

        config([
            "auth.providers.{$guard}" => ['driver' => 'database', 'table' => "{$guard}_users"],
            "auth.guards.{$guard}" => ['driver' => 'token', 'provider' => $guard],
        ]);
    }

    /**
     * Makes the package keep its strikes and bans in the given store.
     *
     * @template TStore of Store
     *
     * @param  TStore  $store
     * @return TStore
     */
    protected function useCacheStore(Store $store): Store
    {
        Cache::extend('probe', fn () => Cache::repository($store));

        config(['cache.stores.probe' => ['driver' => 'probe'], 'honeypot-banner.cache_store' => 'probe']);

        return $store;
    }
}
