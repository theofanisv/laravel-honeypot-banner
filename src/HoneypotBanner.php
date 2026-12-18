<?php

namespace Theograms\HoneypotBanner;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;
use Theograms\HoneypotBanner\Models\HoneypotBan;

class HoneypotBanner
{
    /**
     * Whether the request, which comes from the IP, is to be refused: the IP is banned and not whitelisted, and
     * the request is not signed in on one of the `guards`. A cache that cannot be read refuses nobody.
     */
    public function refuses(?string $ip): bool
    {
        return $ip !== null
            && config('honeypot-banner.enabled')
            && rescue(fn (): bool => $this->isBanned($ip) && ! $this->isWhitelisted($ip), false)
            && ! $this->isSignedIn();
    }

    /**
     * Counts a request the app answered with a 404, and bans its IP once it has asked for enough honeypots.
     *
     * Reading and rewriting the hits is not atomic. A burst of parallel probes may lose one, and the IP is then
     * banned a probe later.
     */
    public function inspect(Request $request): void
    {
        rescue(function () use ($request): void {
            $ip = $request->ip();

            if ($ip === null
                || ! config('honeypot-banner.enabled')
                || ! $this->isHoneypot($request->getPathInfo())
                || $this->isWhitelisted($ip)
                || $this->isBanned($ip)) {
                return;
            }

            $hits = [...$this->cache()->get($this->strikesKey($ip), []), [
                'method' => $request->method(),
                'path' => Str::limit(mb_scrub($request->getPathInfo()), 200, ''),
                'at' => now()->toDateTimeString(),
            ]];

            if (count($hits) < config('honeypot-banner.attempts')) {
                $this->cache()->put($this->strikesKey($ip), $hits, config('honeypot-banner.strike_ttl'));

                return;
            }

            $this->ban($ip, $hits, $request->userAgent());
        });
    }

    /**
     * Whether only a scanner would ask a Laravel app for the path.
     */
    public function isHoneypot(string $path): bool
    {
        $path = rtrim(preg_replace('#/+#', '/', strtolower(rawurldecode($path))), '/') ?: '/';
        $list = require __DIR__.'/../resources/honeypots.php';

        return $this->matches($path, [...$list['honeypots'], ...config('honeypot-banner.extra')])
            && ! $this->matches($path, [...$list['except'], ...config('honeypot-banner.except')]);
    }

    public function isWhitelisted(string $ip): bool
    {
        return IpUtils::checkIp($ip, config('honeypot-banner.whitelist'));
    }

    /**
     * Reads the raw store: the repository would fire a cache event for every request.
     */
    public function isBanned(string $ip): bool
    {
        return $this->cache()->getStore()->get($this->banKey($ip)) !== null;
    }

    /**
     * Lifts the ban of the IP and forgets its hits. Returns whether it was banned.
     */
    public function unban(string $ip): bool
    {
        $wasBanned = HoneypotBan::query()->where('ip', $ip)->delete() > 0 || $this->isBanned($ip);

        $this->cache()->forget($this->banKey($ip));
        $this->cache()->forget($this->strikesKey($ip));

        return $wasBanned;
    }

    /**
     * Puts every recorded ban back into the cache, which has just been emptied. Before the migration has run, as on
     * a first deployment, there is none to put back.
     *
     * It writes to the raw store, as `isBanned()` reads it: the repository would fire a cache event for every ban.
     */
    public function restore(): void
    {
        rescue(function (): void {
            if (! config('honeypot-banner.enabled') || ! Schema::hasTable('honeypot_bans')) {
                return;
            }

            $store = $this->cache()->getStore();

            foreach (HoneypotBan::query()->pluck('ip') as $ip) {
                $store->forever($this->banKey($ip), true);
            }
        });
    }

    /**
     * Whether the request is signed in on one of the `guards`. Only a banned IP's request is asked.
     *
     * A guard that cannot answer exempts nobody: it reads what the request sends, so its failure must not lift
     * the ban. An empty name is left out, because Laravel reads it as the default guard.
     */
    private function isSignedIn(): bool
    {
        return rescue(fn (): bool => collect(config('honeypot-banner.guards'))->filter()
            ->contains(fn (string $guard): bool => Auth::guard($guard)->check()), false);
    }

    /**
     * Keeps the record of the ban and makes the cache refuse the IP from now on. A second request that bans the
     * same IP at the same moment leaves the first record as it is.
     *
     * @param  list<array{method: string, path: string, at: string}>  $hits
     */
    private function ban(string $ip, array $hits, ?string $userAgent): void
    {
        HoneypotBan::query()->insertOrIgnore([
            'ip' => $ip,
            'hits' => json_encode($hits),
            'user_agent' => $userAgent === null ? null : Str::limit(mb_scrub($userAgent), 500, ''),
            'created_at' => $now = now(),
            'updated_at' => $now,
        ]);

        $this->cache()->forever($this->banKey($ip), true);
        $this->cache()->forget($this->strikesKey($ip));
    }

    /**
     * Whether a pattern matches the path. A `*` may open or close a pattern: exact, prefix, suffix or anywhere.
     *
     * @param  list<string>  $patterns
     */
    private function matches(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $pattern = strtolower($pattern);
            $text = trim($pattern, '*');

            $matches = match (true) {
                str_starts_with($pattern, '*') && str_ends_with($pattern, '*') => str_contains($path, $text),
                str_starts_with($pattern, '*') => str_ends_with($path, $text),
                str_ends_with($pattern, '*') => str_starts_with($path, $text),
                default => $path === $text,
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private function cache(): Repository
    {
        return Cache::store(config('honeypot-banner.cache_store'));
    }

    private function banKey(string $ip): string
    {
        return 'honeypot-banner:ban:'.$ip;
    }

    private function strikesKey(string $ip): string
    {
        return 'honeypot-banner:strikes:'.$ip;
    }
}
