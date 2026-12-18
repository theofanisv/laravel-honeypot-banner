<?php

return [

    /*
     * Turns the whole package off without uninstalling it: nothing is counted and nobody is refused.
     */
    'enabled' => (bool) env('HONEYPOT_BANNER_ENABLED', true),

    /*
     * Refuse banned IPs on every request. When false, only the routes that use the `honeypot` middleware
     * refuse them, and a banned IP still gets ordinary 404s for its probes.
     */
    'global' => (bool) env('HONEYPOT_BANNER_GLOBAL', false),

    /*
     * How many honeypot paths an IP may ask for before it is banned for good.
     */
    'attempts' => (int) env('HONEYPOT_BANNER_ATTEMPTS', 3),

    /*
     * Seconds an IP's honeypot hits are remembered after its latest one. It only bounds the cache: one entry per
     * probing IP lives this long. Scanners come in bursts, so a long value bans few more of them, while every
     * shared address (a mobile carrier, an office) has longer to collect three unrelated hits.
     */
    'strike_ttl' => (int) env('HONEYPOT_BANNER_STRIKE_TTL', 6 * 60 * 60),

    /*
     * The HTTP status a banned IP gets, with an empty body.
     */
    'status' => (int) env('HONEYPOT_BANNER_STATUS', 403),

    /*
     * The cache store that holds the strikes and the bans. Null is the default store, which `cache:clear` and
     * `optimize:clear` flush, lifting every ban until the bots probe again. A store on its own Redis database
     * keeps them, for one more connection per request. Not the `database` store: the check runs on every request.
     */
    'cache_store' => env('HONEYPOT_BANNER_CACHE_STORE'),

    /*
     * IPs and CIDR ranges that are never counted and never refused, banned or not. The local and private ranges
     * are here so that a proxy on the same network is not mistaken for a visitor. HONEYPOT_BANNER_WHITELIST adds
     * more, separated by commas.
     */
    'whitelist' => [
        '127.0.0.0/8',
        '::1',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        'fc00::/7',
        '169.254.0.0/16',
        'fe80::/10',
        '100.64.0.0/10',
        ...array_filter(array_map('trim', explode(',', (string) env('HONEYPOT_BANNER_WHITELIST', '')))),
    ],

    /*
     * Auth guards of config/auth.php whose signed-in requests are never refused, even from a banned IP. Empty:
     * nobody is exempt. HONEYPOT_BANNER_GUARDS lists them, separated by commas. A guard that reads the request
     * itself, like the `token` driver, works everywhere. A session guard works only where the middleware runs
     * after the session middleware, so never with `global`. Leave out a guard that anyone can sign in on.
     */
    'guards' => [
        ...array_filter(array_map('trim', explode(',', (string) env('HONEYPOT_BANNER_GUARDS', '')))),
    ],

    /*
     * More honeypot paths, on top of the package's own list in resources/honeypots.php. A `*` may open or close
     * a pattern: '/x' is that exact path, '/x*' a prefix, '*x' a suffix and '*x*' anywhere in the path.
     */
    'extra' => [],

    /*
     * Paths that never count, even when a honeypot pattern matches them. Same syntax.
     */
    'except' => [],

];
