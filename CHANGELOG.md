# Changelog

All notable changes to this package are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).

## 1.0.0 - 2026-12-16

### Added

- `GET /health`, `/health/ready` and `/health/live` JSON endpoints; any group
  defined in config gets its own route.
- Overall status plus per-check status, message, metadata and duration;
  `200` for ok/warning, `503` for failed.
- Built-in checks: database (each configured connection), cache read/write,
  queue backlog (database and redis drivers), storage disk writable, free disk
  space (percentage and megabyte thresholds) and scheduler heartbeat.
- `HealthCheck` contract and closure checks for custom checks.
- Token (`X-Health-Token`, bearer or query) and IP/CIDR allowlist protection
  for per-check details.
- Per-group result caching with a configurable TTL and fallback when the
  cache store is down.
- `health:check` artisan command with table or JSON output and exit codes.
- `health:heartbeat` command, scheduled every minute automatically.
- Support for Laravel 12 and 13 on PHP 8.2+.
