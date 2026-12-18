# Laravel Honeypot Banner

Bans the IPs that probe a Laravel app for files it never serves.

Every public Laravel app gets a steady stream of requests for `/.env`, `/.git/config`, `/wp-login.php` and thousands
of paths like them. On a properly configured server they find nothing. But each one boots the framework to render a
404 page, and the same bots go on to try your login forms and your API.

This package watches the 404s your app already returns. When one IP has asked for three honeypot paths, it is banned
for good. A table row records what it asked for, and a cache entry lets a middleware refuse it from then on with an
empty 403.

> [!NOTE]
> This package is AI-generated!

## How it works

- **It looks only at 404s.** After the app has answered, a listener checks the status. For anything but a 404 that is
  one comparison. A request your app serves is never counted, whatever its path.
- **A 404 counts when its path is a honeypot:** something only a scanner asks a Laravel app for. The
  [list](resources/honeypots.php) ships with the package.
- **Three hits ban the IP.** The hits are kept in the cache, with their paths, and forgotten six hours after the
  latest one.
- **A ban is a cache entry and a table row.** The middleware reads only the cache, once per request, and asks the
  [guards](#letting-signed-in-requests-through) you list only for a banned IP. The `honeypot_bans` table keeps the
  record: the IP, the requests that got it banned and its user agent. After a `cache:clear`, the package writes the
  cache entries back from it.

## Requirements

- PHP 8.1 or later, and Laravel 10, 11, 12 or 13.
- A cache store other than `database`: Redis, Memcached or `file`. See [Which cache store](#which-cache-store).

## Installation

Add the repository to your `composer.json`:

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/theofanisv/laravel-honeypot-banner"}
]
```

Then install the package and create its table:

```bash
composer require theofanisv/laravel-honeypot-banner
php artisan migrate
```

Counting starts at once. Nobody is refused until you say where, in the next section. Read
[Before you turn it on](#before-you-turn-it-on) first.

## Refusing banned IPs

**Everywhere**, with one line in `.env`:

```dotenv
HONEYPOT_BANNER_GLOBAL=true
```

This appends the middleware to the app's global middleware, after `TrustProxies`.

**Or only on the routes you choose**, with the `honeypot` middleware:

```php
Route::middleware('honeypot')->group(function () {
    // ...
});
```

With `global` off, a banned IP still gets ordinary 404s for its probes and reaches every route that lacks the
middleware.

### Letting signed-in requests through

A ban is on an address, and several people or devices may share one. To keep refusing the address while a request
that proves who it comes from passes, list the auth guards that count:

```dotenv
HONEYPOT_BANNER_GUARDS=api
```

A request from a banned IP then passes when it is signed in on one of them. The names are guards of your
`config/auth.php`, separated by commas. The list is empty by default, so nobody is exempt.

- **Only a banned IP's request is asked.** Every other request costs what it did: one cache read.
- **A guard that reads the request itself works everywhere,** with `global` too. Laravel's `token` driver is one. A
  banned IP's request that sends a token then costs that guard's lookup, usually one query. A route that signs the
  request in on the same guard afterwards runs no second one.
- **A session guard works only where the middleware runs after the session middleware:** on a route of the `web`
  group, or listed after it, as in `['web', 'honeypot']`. It never works with `global`, which refuses a banned IP
  before Laravel reads the session. Behind the session middleware, a refused request has already started a session,
  as every request there does without this package.
- **Signing in is not exempt.** A request that is not signed in yet is refused like any other, so nobody signs in
  from a banned address on a page the middleware covers. Whitelist the address or [lift the ban](#lifting-a-ban).
- **List only guards whose users you chose.** Where anyone can register, or where the app signs its visitors in by
  itself as a guest, a bot gets through the same way.
- **A guard that cannot answer exempts nobody.** A misspelt name or an unreachable user table is reported, and the
  request is refused.

## Configuration

Every setting has an environment variable. To edit the file itself, publish it:

```bash
php artisan vendor:publish --tag=honeypot-banner-config
```

| Key | Environment variable | Default | Meaning |
|---|---|---|---|
| `enabled` | `HONEYPOT_BANNER_ENABLED` | `true` | `false` turns the package off: nothing is counted and nobody is refused. |
| `global` | `HONEYPOT_BANNER_GLOBAL` | `false` | Refuse banned IPs on every request. |
| `attempts` | `HONEYPOT_BANNER_ATTEMPTS` | `3` | Honeypot hits that ban an IP. |
| `strike_ttl` | `HONEYPOT_BANNER_STRIKE_TTL` | `21600` | Seconds an IP's hits are remembered after its latest one. |
| `status` | `HONEYPOT_BANNER_STATUS` | `403` | The status a banned IP gets, with an empty body. |
| `cache_store` | `HONEYPOT_BANNER_CACHE_STORE` | default store | The cache store that holds the hits and the bans. |
| `whitelist` | `HONEYPOT_BANNER_WHITELIST` | local and private ranges | IPs and CIDR ranges that are never counted and never refused. The variable adds to the list, separated by commas. |
| `guards` | `HONEYPOT_BANNER_GUARDS` | none | Auth guards whose signed-in requests are never refused, separated by commas. See [Letting signed-in requests through](#letting-signed-in-requests-through). |
| `extra` | | `[]` | More honeypot patterns. |
| `except` | | `[]` | Paths that never count. |

## The honeypot list

The list is in [`resources/honeypots.php`](resources/honeypots.php), so a new release updates it for everyone. It
covers:

- hidden files and folders: `/.env`, `/.git/config`, `/.aws/credentials` and any other path with a segment that
  starts with a dot, except `/.well-known`;
- scripts of other stacks (`.php`, `.asp`, `.jsp`, `.cgi`), since a Laravel app serves none;
- configuration, credential, key, dump and backup files: `.yml`, `.ini`, `.sql`, `.bak`, `.pem`, `credentials.json`;
- tools and panels of other stacks (`/phpinfo`, `/actuator`, `/phpmyadmin`, `/cgi-bin`), and WordPress' own folders.

A ban is permanent, and a scanner needs only three matches among its hundreds of requests. So the list is narrow, by
three rules:

- **Nothing a page loads by itself.** One missing script or picture would otherwise ban every visitor of that page.
  Pictures, styles, scripts, fonts, media and source maps never count, wherever they are.
- **Nothing a person, a crawler or a mail client asks for unprompted:** `/login`, `/admin`, `/backup`,
  `/sitemap.xml`, `/favicon.ico`, `/autodiscover`, and the file types an app may offer for download (`.zip`, `.exe`).
- **A bare name counts only at the root.** `/phpinfo` counts and `/blog/phpinfo-explained` doesn't. Deeper down, a
  name must have a shape no article address has: a leading dot, a listed extension, a leading underscore or several
  segments.

### Adding and excluding paths

```php
// config/honeypot-banner.php
'extra' => ['/old-admin*', '*.inc'],
'except' => ['/legacy/*.php'],
```

A `*` may open or close a pattern:

| Pattern | Matches |
|---|---|
| `/x` | exactly that path |
| `/x*` | paths that start with it |
| `*x` | paths that end with it |
| `*x*` | paths that contain it |

Patterns are compared with the lower-cased, URL-decoded path, without the query string. Repeated slashes and a
trailing slash are ignored.

## Before you turn it on

### Behind a proxy or a CDN

The package bans `$request->ip()`. Behind a load balancer or a CDN, that is the proxy's address unless Laravel's
`TrustProxies` is configured. Three probes would then ban the proxy, and with it every visitor.

- The local and private ranges are whitelisted by default, so a proxy on the same machine or network can't be
  banned. A proxy with a public address can. Configure `TrustProxies` before you install this.
- Trust only your own proxies. If the app trusts every proxy (`*`) and can also be reached directly, anyone can put
  an address of their choice in `X-Forwarded-For` and get it banned.
- A proxy that passes no forwarded address at all leaves every visitor looking the same. Behind such a proxy the
  package can tell nobody apart: whitelist the proxy, or leave the package off.

### Shared addresses and permanent bans

A ban never expires. An address does change hands, though: a mobile carrier puts thousands of phones behind one, and
an office or a campus shares one too. A person who later gets a banned address is refused, and so is everyone behind
an address that one infected machine got banned.

- Whitelist the addresses of your own offices and branches.
- Let the requests of your signed-in users or devices through with
  [`guards`](#letting-signed-in-requests-through).
- Lift a ban with [`honeypot:unban`](#lifting-a-ban).

### A domain with a past

If the domain once hosted a PHP, ASP or WordPress site, search engines, old links and cached copies of its pages
still ask for its addresses. Three of them in six hours ban a crawler or a visitor. Add those paths to `except`, for
example `'*.php*'` to stop counting PHP addresses altogether.

### What it cannot see

- **Requests the web server answers itself.** Many nginx configurations send every `.php` address straight to
  PHP-FPM, which answers "File not found" without starting Laravel. Others deny hidden files. Those probes never
  reach the package. On servers configured the first way, about a fifth of all probes were `.php` addresses.
- **Anything that isn't a 404.** A probe of an address your app serves, or one answered 405 or 419, doesn't count.

## Where the bans live

The table is the record. The cache is what the check reads, so a ban holds only while its cache entry exists.

### Which cache store

The check reads one cache key on every request, so the store decides what it costs.

- **Redis or Memcached:** one read on a connection your app most likely has open already.
- **`file`:** one file lookup. Fine on a single server.
- **`database`**, which new Laravel apps use by default: a query on every request. Point `cache_store` at another
  store.

### Deployments and `cache:clear`

`php artisan cache:clear` empties the cache, and so does `optimize:clear`, which many deployment scripts run. Bans
survive both. When Laravel announces that the cache was cleared, the package writes every ban back from its table,
before the command ends. That is one query and one cache write per ban, and nothing on a request.

- **Hits are not put back.** An IP that had asked for one or two honeypots starts from zero.
- **Before the package's migration has run,** as on a first deployment, there is nothing to put back and nothing is
  reported.
- **If the database cannot be reached,** the error is reported and the command still succeeds. The bans then come
  back as each bot probes again.
- **With the `file` store,** the entries are written by the user who runs the command. Run it as your web server's
  user, as with any command that writes to the cache.

The package hears of nothing else that empties the cache: `Cache::flush()` in your code, `redis-cli FLUSHDB`, a Redis
restart without persistence, or another app's `cache:clear` on a Redis database the two share. The bans are then
lifted until each bot probes again: it is banned on its next three probes, typically within a second, and its first
record is kept.

A store of its own keeps the bans away from whatever empties only the default store, such as `Cache::flush()` or
another app's `cache:clear`. With Redis, that is a connection on its own database:

```php
// config/database.php, under 'redis'
'honeypot' => [
    'url' => env('REDIS_URL'),
    'host' => env('REDIS_HOST', '127.0.0.1'),
    'username' => env('REDIS_USERNAME'),
    'password' => env('REDIS_PASSWORD'),
    'port' => env('REDIS_PORT', '6379'),
    'database' => env('REDIS_HONEYPOT_DB', '2'),
],

// config/cache.php, under 'stores'
'honeypot' => [
    'driver' => 'redis',
    'connection' => 'honeypot',
],
```

```dotenv
HONEYPOT_BANNER_CACHE_STORE=honeypot
```

It has a price: a second Redis connection on every request, about 70 µs more than sharing the default store's (see
[Cost](#cost)).

### The strike window

`strike_ttl` only bounds the cache: one small entry per probing IP lives that long. Without it, an IP that probed
twice and never came back would stay in the cache forever, which matters under Redis' `noeviction` policy.

Scanners come in bursts. On the data below, a window of ten minutes banned almost as many as one of six hours. A much
longer window bans few more scanners, and gives every shared address longer to collect three unrelated hits from
different people.

## Cost

Measured on PHP 8.3 with opcache and a local Redis.

| What | Cost |
|---|---|
| The ban check, on the default store, when the request already uses it | about 35 µs |
| The ban check, on a Redis store of its own | about 100 µs: a second connection per request |
| The ban check, when nothing else in the request uses Redis | up to 0.5 ms, for Laravel's Redis client and its connection |
| A listed guard, asked only for a banned IP's request | that guard's own lookup: one query for the `token` driver (counted, not timed) |
| A response that is not a 404 | one comparison |
| A 404 on an ordinary path | about 20 µs to walk the list, with no cache or database call |
| Writing the bans back after `cache:clear` | about 0.2 s for 10,000 bans, in the command and not in a request |
| Memory of one ban in Redis | 126 bytes |
| Memory of one IP's hits in Redis | 328 bytes for two hits |

Ten thousand banned IPs take about 1.3 MB of Redis memory.

The list and the defaults were checked against 292,000 real 404s from 1,900 IPs on several apps:

- 81% of those 404s were for honeypot paths;
- 80% of the IPs that asked for five or more missing paths were banned, typically on their third request, one second
  after the first;
- 97% of all those 404s came from an IP after it had been banned.

Many of the banned IPs called themselves Googlebot or another well-known crawler while asking for `/.env` and
`/.git/config`. No crawler was banned for anything a crawler fetches.

## Lifting a ban

```bash
php artisan honeypot:unban 203.0.113.7
```

It deletes the record and the cache entries, including the hits of an IP that isn't banned yet.

The bans are an Eloquent model, so you can list them:

```php
use Theograms\HoneypotBanner\Models\HoneypotBan;

HoneypotBan::query()->latest()->get(['ip', 'hits', 'user_agent', 'created_at']);
```

## Good to know

- **A cache or database failure never blocks a request.** The error is reported and the request goes on. One
  failure does the opposite on purpose: a listed [guard](#letting-signed-in-requests-through) that cannot answer
  exempts nobody.
- **IPv6 addresses are banned one at a time.** A bot that owns a whole range can move to another address.
- **Telescope** records a refused request like any other failed one, if its filter keeps those.

## Testing

```bash
composer test
```

CI runs the suite on PHP 8.1 to 8.5 against Laravel 10 to 13. Laravel 10 and 11 no longer get fixes, so Composer
installs them only with `COMPOSER_NO_BLOCKING=1`.

## License

MIT. See [LICENSE](LICENSE).
