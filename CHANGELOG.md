# Changelog

All notable changes to this package are documented in this file. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## 1.0.2 - 2026-12-21

### Fixed

- The cache and storage checks now catch errors per store and per disk, like the database check. An unreachable or undefined cache store (or an undefined disk) is reported by name in the `stores`/`disks` details and the other stores and disks are still checked, instead of the whole check failing with only "Check threw ...".
- The scheduled `health:heartbeat` command now also runs in maintenance mode. Laravel skipped it during `php artisan down`, so the scheduler check failed after every deployment longer than `max_age_minutes` until the next scheduler run.
- A check message or metadata that JSON cannot encode, such as a database driver's localized error that is not UTF-8, made `/health` answer with a 500 error page, and `health:check --json` print nothing. The bytes in question are now replaced and the report is returned as usual.

## 1.0.1 - 2026-12-16

### Security

- Per-check details are no longer public when no token or IP allowlist is configured. Anonymous callers get only `status`, `group` and `checked_at` (with the real 200/503 code) unless `details.public` (`HEALTH_DETAILS_PUBLIC`) is set to true on purpose.

### Added

- `details.gate` (`HEALTH_DETAILS_GATE`): signed-in users who pass this gate ability see the details.

### Changed

- HTTP results are now cached for 10 seconds by default (`HEALTH_CACHE_TTL`, 0 turns caching off) so repeated hits on the public URL do not run every check each time. The artisan command still never uses the cache.
- README: install from GitHub through a Composer VCS repository (the package is not on Packagist yet); removed the Packagist badges.

## 1.0.0 - 2026-12-16

### Added

- `GET /health`, `/health/ready` and `/health/live` JSON endpoints; any group defined in config gets its own route.
- Overall status plus per-check status, message, metadata and duration; `200` for ok/warning, `503` for failed.
- Built-in checks: database (each configured connection), cache read/write, queue backlog (database and redis drivers), storage disk writable, free disk space (percentage and megabyte thresholds) and scheduler heartbeat.
- `HealthCheck` contract and closure checks for custom checks.
- Token (`X-Health-Token`, bearer or query) and IP/CIDR allowlist protection for per-check details.
- Per-group result caching with a configurable TTL and fallback when the cache store is down.
- `health:check` artisan command with table or JSON output and exit codes.
- `health:heartbeat` command, scheduled every minute automatically.
- Support for Laravel 12 and 13 on PHP 8.2+.
