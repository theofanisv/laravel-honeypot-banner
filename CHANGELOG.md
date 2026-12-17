# Changelog

All notable changes to `laravel-honeypot-banner` will be documented in this file.

## v1.0.0 - 2026-12-17

### Added
- Counts the 404s on honeypot paths per IP and bans an IP on its third within six hours.
- A list of 128 honeypot patterns, with `extra` and `except` to adjust it. What a page loads by itself (scripts,
  styles, pictures, fonts) never counts.
- The `honeypot` middleware, and `global` to refuse banned IPs on every request.
- The `honeypot_bans` table, which records each ban with the requests that caused it.
- A whitelist of IPs and CIDR ranges, with the local and private ranges in it by default.
- The `honeypot:unban` command.
