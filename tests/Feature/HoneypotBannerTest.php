<?php

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Theograms\HoneypotBanner\HoneypotBanner;
use Theograms\HoneypotBanner\Models\HoneypotBan;
use Theograms\HoneypotBanner\Tests\Support\CountingStore;
use Theograms\HoneypotBanner\Tests\Support\FailingStore;
use Theograms\HoneypotBanner\Tests\TestCase;

it('treats the paths scanners ask for as honeypots', function () {
    $paths = file(__DIR__.'/../Fixtures/probes.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $banner = app(HoneypotBanner::class);

    $missed = array_values(array_filter($paths, fn (string $path) => ! $banner->isHoneypot($path)));

    expect($missed)->toBe([]);
});

it('never treats what browsers, crawlers and apps ask for as honeypots', function () {
    $paths = file(__DIR__.'/../Fixtures/legitimate.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $banner = app(HoneypotBanner::class);

    $caught = array_values(array_filter($paths, fn (string $path) => $banner->isHoneypot($path)));

    expect($caught)->toBe([]);
});

it('matches a path whatever its case, encoding or slashes', function (string $path) {
    expect(app(HoneypotBanner::class)->isHoneypot($path))->toBeTrue();
})->with([
    'upper case' => '/WP-LOGIN.PHP',
    'encoded dot' => '/%2eenv',
    'doubled slashes' => '//blog//wp-includes/wlwmanifest.xml',
    'trailing slash' => '/.git/',
]);

it('never treats what a page loads by itself as a honeypot, wherever it is', function (string $path) {
    expect(app(HoneypotBanner::class)->isHoneypot($path))->toBeFalse();
})->with([
    'a script next to a hidden file' => '/.env.js',
    'a thumbnail in a hidden folder' => '/files/.tmb/thumb.png',
    'a script of an old WordPress page' => '/wp-includes/js/jquery/jquery.min.js',
    'a stylesheet of an old WordPress theme' => '/wp-content/themes/twentytwenty/style.css',
    'a source map' => '/.vite/deps/chunk.js.map',
]);

it('counts a bare tool name at the root and not inside an article address', function () {
    $banner = app(HoneypotBanner::class);

    expect($banner->isHoneypot('/phpinfo'))->toBeTrue()
        ->and($banner->isHoneypot('/blog/phpinfo-explained'))->toBeFalse()
        ->and($banner->isHoneypot('/blog/wp-admin-security-tips'))->toBeFalse()
        ->and($banner->isHoneypot('/blog/wp-admin/setup-config'))->toBeTrue();
});

it('adds the extra patterns and leaves out the excepted paths', function () {
    config(['honeypot-banner.extra' => ['/secret-door*'], 'honeypot-banner.except' => ['*/.env.example']]);
    $banner = app(HoneypotBanner::class);

    expect($banner->isHoneypot('/secret-door/open'))->toBeTrue()
        ->and($banner->isHoneypot('/.env.example'))->toBeFalse()
        ->and($banner->isHoneypot('/.env'))->toBeTrue();
});

it('bans an IP on its third honeypot 404 and records what it asked for', function () {
    $this->travelTo('2027-01-15 10:00:00');
    $visitor = $this->visitingFrom(TestCase::VISITOR)->withHeader('User-Agent', 'curl/8.4.0');

    $visitor->get('/.env')->assertNotFound();
    $visitor->get('/Backup.SQL?download=1')->assertNotFound();
    $visitor->post('/wp-login.php')->assertNotFound();

    $ban = HoneypotBan::query()->sole();
    expect($ban->ip)->toBe(TestCase::VISITOR)
        ->and($ban->user_agent)->toBe('curl/8.4.0')
        ->and($ban->hits)->toBe([
            ['method' => 'GET', 'path' => '/.env', 'at' => '2027-01-15 10:00:00'],
            ['method' => 'GET', 'path' => '/Backup.SQL', 'at' => '2027-01-15 10:00:00'],
            ['method' => 'POST', 'path' => '/wp-login.php', 'at' => '2027-01-15 10:00:00'],
        ]);
    $visitor->get('/guarded')->assertForbidden();
});

it('does not ban an IP on its second honeypot 404', function () {
    $visitor = $this->visitingFrom(TestCase::VISITOR);

    $visitor->get('/.env')->assertNotFound();
    $visitor->get('/.git/config')->assertNotFound();

    $this->assertDatabaseCount('honeypot_bans', 0);
    $visitor->get('/guarded')->assertOk();
});

it('counts neither a 404 on an ordinary path nor a honeypot path that the app serves', function () {
    $visitor = $this->visitingFrom(TestCase::VISITOR);

    foreach (range(1, 3) as $round) {
        $visitor->get('/no-such-page')->assertNotFound();
        $visitor->get('/served/.env')->assertOk();
    }

    $this->assertDatabaseCount('honeypot_bans', 0);
    $visitor->get('/guarded')->assertOk();
});

it('forgets the hits of an IP once the strike ttl has passed since its latest one', function () {
    config(['honeypot-banner.strike_ttl' => 600]);
    $visitor = $this->visitingFrom(TestCase::VISITOR);
    $visitor->get('/.env')->assertNotFound();
    $visitor->get('/.git/config')->assertNotFound();

    $this->travel(601)->seconds();
    $visitor->get('/.aws/credentials')->assertNotFound();

    $this->assertDatabaseCount('honeypot_bans', 0);
});

it('keeps counting while each hit comes within the strike ttl of the one before', function () {
    config(['honeypot-banner.strike_ttl' => 600]);
    $visitor = $this->visitingFrom(TestCase::VISITOR);
    $visitor->get('/.env')->assertNotFound();

    $this->travel(500)->seconds();
    $visitor->get('/.git/config')->assertNotFound();
    $this->travel(500)->seconds();
    $visitor->get('/.aws/credentials')->assertNotFound();

    $this->assertDatabaseHas('honeypot_bans', ['ip' => TestCase::VISITOR]);
});

it('counts each IP by itself', function () {
    foreach (['203.0.113.7', '203.0.113.8'] as $ip) {
        $this->visitingFrom($ip)->get('/.env')->assertNotFound();
        $this->visitingFrom($ip)->get('/.git/config')->assertNotFound();
    }

    $this->assertDatabaseCount('honeypot_bans', 0);
});

it('bans after the configured number of attempts', function () {
    config(['honeypot-banner.attempts' => 1]);

    $this->visitingFrom(TestCase::VISITOR)->get('/.env')->assertNotFound();

    $this->assertDatabaseHas('honeypot_bans', ['ip' => TestCase::VISITOR]);
});

it('never counts the local and private addresses', function (string $ip) {
    $this->ban($ip);

    $this->assertDatabaseCount('honeypot_bans', 0);
    $this->get('/guarded')->assertOk();
})->with([
    'loopback' => '127.0.0.1',
    'private class A' => '10.20.30.40',
    'private class B' => '172.20.1.1',
    'private class C' => '192.168.1.50',
    'shared address space' => '100.64.1.1',
    'IPv6 loopback' => '::1',
    'IPv6 unique local' => 'fd12:3456:789a::1',
]);

it('never counts an IP inside a whitelisted range', function () {
    config(['honeypot-banner.whitelist' => ['198.51.100.0/24']]);

    $this->ban('198.51.100.77');

    $this->assertDatabaseCount('honeypot_bans', 0);
});

it('adds the comma-separated addresses of HONEYPOT_BANNER_WHITELIST to the whitelist', function () {
    putenv('HONEYPOT_BANNER_WHITELIST= 198.51.100.7 ,198.51.100.0/24,');

    $config = require __DIR__.'/../../config/honeypot-banner.php';

    putenv('HONEYPOT_BANNER_WHITELIST');
    expect($config['whitelist'])->toContain('198.51.100.7', '198.51.100.0/24', '127.0.0.0/8')
        ->not->toContain('');
});

it('lists the guards of HONEYPOT_BANNER_GUARDS, separated by commas', function (string $value, array $guards) {
    putenv("HONEYPOT_BANNER_GUARDS={$value}");

    $config = require __DIR__.'/../../config/honeypot-banner.php';

    putenv('HONEYPOT_BANNER_GUARDS');
    expect($config['guards'])->toBe($guards);
})->with([
    'two guards, with spaces and a trailing comma' => [' api ,admin,', ['api', 'admin']],
    'left empty' => ['', []],
]);

it('lets a banned IP through once it is whitelisted', function () {
    $visitor = $this->ban(TestCase::VISITOR);

    config(['honeypot-banner.whitelist' => [TestCase::VISITOR]]);

    $visitor->get('/guarded')->assertOk();
});

it('keeps refusing the banned IPs, and only them, after cache:clear', function () {
    $visitor = $this->ban(TestCase::VISITOR);

    $this->artisan('cache:clear')->assertSuccessful();

    $visitor->get('/guarded')->assertForbidden();
    $this->visitingFrom('203.0.113.8')->get('/guarded')->assertOk();
});

it('fires no cache event for the bans it puts back after cache:clear', function () {
    $visitor = $this->ban(TestCase::VISITOR);
    Event::fake([KeyWritten::class]);

    $this->artisan('cache:clear')->assertSuccessful();

    Event::assertNotDispatched(KeyWritten::class);
    $visitor->get('/guarded')->assertForbidden();
});

it('reports nothing when cache:clear runs before the table exists', function () {
    Schema::drop('honeypot_bans');
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported) {
        $reported[] = $e->getMessage();

        return false;
    });

    $this->artisan('cache:clear')->assertSuccessful();

    expect($reported)->toBe([]);
});

it('bans an IP again after the cache is flushed and keeps its first record', function () {
    $visitor = $this->ban(TestCase::VISITOR);
    Cache::flush();
    $visitor->get('/guarded')->assertOk();

    foreach (['/.aws/credentials', '/.ssh/id_rsa', '/phpinfo'] as $path) {
        $visitor->get($path)->assertNotFound();
    }

    $visitor->get('/guarded')->assertForbidden();
    expect(HoneypotBan::query()->sole()->hits[0]['path'])->toBe('/.env');
});

it('bans an IP whose user agent is not valid UTF-8', function () {
    $this->withHeader('User-Agent', "scanner\xff")->ban(TestCase::VISITOR);

    expect(HoneypotBan::query()->sole()->user_agent)->toBe('scanner?');
});

it('cuts a recorded path to 200 characters', function () {
    config(['honeypot-banner.attempts' => 1]);

    $this->visitingFrom(TestCase::VISITOR)->get('/.env'.str_repeat('a', 300))->assertNotFound();

    expect(HoneypotBan::query()->sole()->hits[0]['path'])->toBe('/.env'.str_repeat('a', 195));
});

it('reads the cache once and runs no query for an IP that is not banned', function () {
    $store = $this->useCacheStore(new CountingStore);
    Event::fake([CacheHit::class, CacheMissed::class]);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->visitingFrom(TestCase::VISITOR)->get('/guarded')->assertOk();

    expect($store->reads)->toBe(1);
    expect($store->writes)->toBe(0);
    expect($queries)->toBe(0);
    Event::assertNotDispatched(CacheHit::class);
    Event::assertNotDispatched(CacheMissed::class);
});

it('reads the cache once and runs no query for a signed-in request from an IP that is not banned', function () {
    $store = $this->useCacheStore(new CountingStore);
    $this->addTokenGuard('api', 'the-token');
    config(['honeypot-banner.guards' => ['api']]);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->visitingFrom(TestCase::VISITOR)->withToken('the-token')->get('/guarded')->assertOk();

    expect($store->reads)->toBe(1);
    expect($queries)->toBe(0);
});

it('touches neither the cache nor the database for a response that is not a 404', function () {
    $store = $this->useCacheStore(new CountingStore);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->visitingFrom(TestCase::VISITOR)->get('/served/.env')->assertOk();

    expect($store->reads)->toBe(0);
    expect($store->writes)->toBe(0);
    expect($queries)->toBe(0);
});

it('touches neither the cache nor the database for a 404 on an ordinary path', function () {
    $store = $this->useCacheStore(new CountingStore);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->visitingFrom(TestCase::VISITOR)->get('/no-such-page')->assertNotFound();

    expect($store->reads)->toBe(0);
    expect($store->writes)->toBe(0);
    expect($queries)->toBe(0);
});

it('lets a request through and reports the failure when the cache cannot be read', function () {
    $this->useCacheStore(new FailingStore);
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported) {
        $reported[] = $e->getMessage();

        return false;
    });

    $this->visitingFrom(TestCase::VISITOR)->get('/guarded')->assertOk();

    expect($reported)->toBe(['The cache is down.']);
});

it('answers a probe as usual and reports the failure when the cache cannot be read', function () {
    $this->useCacheStore(new FailingStore);
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported) {
        $reported[] = $e->getMessage();

        return false;
    });

    $this->visitingFrom(TestCase::VISITOR)->get('/.env')->assertNotFound();

    expect($reported)->toBe(['The cache is down.']);
});

it('lets everyone through and counts nothing while the package is disabled', function () {
    $banned = $this->ban(TestCase::VISITOR);
    config(['honeypot-banner.enabled' => false]);

    $banned->get('/guarded')->assertOk();
    $this->ban('203.0.113.8');

    $this->assertDatabaseCount('honeypot_bans', 1);
});

it('runs no query on cache:clear while the package is disabled', function () {
    $this->ban(TestCase::VISITOR);
    config(['honeypot-banner.enabled' => false]);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->artisan('cache:clear')->assertSuccessful();

    expect($queries)->toBe(0);
});
