# Changelog

All notable changes to `laravel-honeypot-banner` will be documented in this file.

## v1.2.0 - 2026-12-18

### Added
- `guards` (`HONEYPOT_BANNER_GUARDS`): auth guards whose signed-in requests are never refused, even from a banned IP.
  The list is empty by default. Only a banned IP's request is asked, so every other request costs what it did. A
  guard that reads the request itself, like the `token` driver, works with `global` too. A session guard works only
  where the middleware runs after the session middleware.

## v1.1.0 - 2026-12-18

### Changed
- Bans survive `php artisan cache:clear` and `optimize:clear`. The package writes them back into the cache from the
  `honeypot_bans` table as soon as Laravel has cleared it. Until now they were lifted until each bot probed again.

## v1.0.0 - 2026-12-17

### Added
- Counts the 404s on honeypot paths per IP and bans an IP on its third within six hours.
- A list of 128 honeypot patterns, with `extra` and `except` to adjust it. What a page loads by itself (scripts,
  styles, pictures, fonts) never counts.
- The `honeypot` middleware, and `global` to refuse banned IPs on every request.
- The `honeypot_bans` table, which records each ban with the requests that caused it.
- A whitelist of IPs and CIDR ranges, with the local and private ranges in it by default.
- The `honeypot:unban` command.
