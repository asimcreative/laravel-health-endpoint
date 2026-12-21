# Laravel Health Endpoint: health check endpoint for database, cache, queue and disk

Laravel Health Endpoint is a free, open-source package for Laravel 12 and 13 that adds a `/health` endpoint your uptime monitor and load balancer can trust: it runs real checks (database, cache, queue backlog, storage, free disk space, scheduler heartbeat and your own) and answers with a small JSON report and `200` or `503`. It is built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).

[![CI](https://github.com/asimcreative/laravel-health-endpoint/actions/workflows/ci.yml/badge.svg)](https://github.com/asimcreative/laravel-health-endpoint/actions/workflows/ci.yml) [![Latest Version](https://img.shields.io/packagist/v/asimcreative/laravel-health-endpoint.svg)](https://packagist.org/packages/asimcreative/laravel-health-endpoint) [![Total Downloads](https://img.shields.io/packagist/dt/asimcreative/laravel-health-endpoint.svg)](https://packagist.org/packages/asimcreative/laravel-health-endpoint) [![PHP Version](https://img.shields.io/badge/php-8.2%2B-777BB4.svg?style=flat-square&logo=php&logoColor=white)](https://www.php.net) [![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20.svg?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)

```bash
composer require asimcreative/laravel-health-endpoint
```

Returning `200 OK` from a route that does nothing tells you the web server is up, not that your app works. This package runs real checks (database, cache, queue backlog, storage, free disk space, scheduler heartbeat and anything custom you add) and answers with a small JSON report and the right HTTP code: `200` when healthy, `503` when something is broken. Anonymous callers get only `status`, `group` and `checked_at`; the per-check details below are shown to requests with the token, from an allowed IP, or passing a gate ability.

```json
{
    "status": "ok",
    "group": "all",
    "checked_at": "2026-12-16T09:30:12+05:00",
    "cached": false,
    "duration_ms": 14.87,
    "checks": {
        "database": { "status": "ok", "message": "Database is reachable.", "duration_ms": 3.12, "meta": { "connections": { "mysql": { "status": "ok", "duration_ms": 3.05 } } } },
        "cache":    { "status": "ok", "message": "Cache can be written and read.", "duration_ms": 0.91, "meta": { "stores": { "default": "ok" } } },
        "queue":    { "status": "ok", "message": "12 pending job(s).", "duration_ms": 1.40, "meta": { "connection": "redis", "sizes": { "default": 12 }, "max_size": 1000 } },
        "storage":  { "status": "ok", "message": "Storage is writable.", "duration_ms": 2.33, "meta": { "disks": { "local": "ok" } } },
        "disk_space": { "status": "ok", "message": "43.79% free (134085 MB).", "duration_ms": 0.08, "meta": { "free_mb": 134085, "total_mb": 306180, "free_percent": 43.79 } }
    }
}
```

## Features

- `/health` runs every check, `/health/ready` and `/health/live` run named groups (Kubernetes readiness/liveness style). Add your own groups in config.
- Per-check status (`ok`, `warning`, `failed`, `skipped`), message, metadata and duration in milliseconds.
- `200` for `ok` and `warning`, `503` for `failed`.
- Per-check details are private by default: anonymous callers only see the overall status. Unlock them with a token, an IP/CIDR allowlist or a gate ability.
- Results are cached for 10 seconds by default (configurable, 0 turns it off), so a monitor or anyone else hitting the URL in a loop does not hammer the database.
- `php artisan health:check` prints a table and exits non-zero on failure, handy for deploy scripts and cron.
- Custom checks through a one-method contract, or a closure.

## Requirements

- PHP 8.2+
- Laravel 12 or 13

## Installation

```bash
composer require asimcreative/laravel-health-endpoint
```

The service provider is auto-discovered. Publish the config if you want to change the defaults:

```bash
php artisan vendor:publish --tag=health-config
```

Out of the box you get `GET /health`, `GET /health/ready` and `GET /health/live`.

## Configuration

All options live in `config/health.php`. The most common ones can be set from `.env`:

| Env variable | Default | Purpose |
| --- | --- | --- |
| `HEALTH_ROUTE_ENABLED` | `true` | Register the HTTP routes. |
| `HEALTH_ROUTE_PATH` | `health` | Base path, e.g. `up` gives `/up`, `/up/ready`. |
| `HEALTH_TOKEN` | _(none)_ | Token required to see per-check details. |
| `HEALTH_ALLOWED_IPS` | _(none)_ | Comma separated IPs or CIDR ranges that may see details. |
| `HEALTH_DETAILS_GATE` | _(none)_ | Gate ability; signed-in users who pass it see details. |
| `HEALTH_DETAILS_PUBLIC` | `false` | Show per-check details to everyone (not recommended in production). |
| `HEALTH_DETAILS_ENABLED` | `true` | Set `false` to never show details over HTTP. |
| `HEALTH_EXPOSE_EXCEPTIONS` | `false` | Show exception messages from failing checks. |
| `HEALTH_CACHE_TTL` | `10` | Seconds to cache HTTP results (0 = off). |
| `HEALTH_CACHE_STORE` | default store | Cache store for cached results. |
| `HEALTH_QUEUE_CHECK` | `true` | Enable the queue backlog check. |
| `HEALTH_QUEUE_MAX_SIZE` | `1000` | Fail when a queue holds more jobs than this. |
| `HEALTH_SCHEDULER_CHECK` | `false` | Enable the scheduler heartbeat check. |
| `HEALTH_SCHEDULE_HEARTBEAT` | `true` | Let the package schedule `health:heartbeat` every minute. |
| `HEALTH_HEARTBEAT_STORE` | default store | Cache store for the heartbeat timestamp. |

### Checks

Each check is registered under a name. Array keys other than `class` and `enabled` are passed to the check's constructor (snake_case becomes camelCase):

```php
'checks' => [
    'database' => [
        'class' => DatabaseCheck::class,
        'connections' => ['mysql', 'reporting'], // empty = default connection
    ],
    'queue' => [
        'class' => QueueCheck::class,
        'connection' => 'redis',
        'queues' => ['default', 'emails'],
        'max_size' => 1000,   // failed above this
        'warn_size' => 250,   // warning above this
    ],
    'disk_space' => [
        'class' => DiskSpaceCheck::class,
        'path' => null,             // null = base_path()
        'fail_below_percent' => 5,
        'warn_below_percent' => 10,
        'fail_below_mb' => 1024,    // optional absolute limits
        'warn_below_mb' => null,
    ],
    'scheduler' => [
        'class' => SchedulerCheck::class,
        'enabled' => true,
        'max_age_minutes' => 2,
    ],
],
```

### Groups

```php
'groups' => [
    'live' => [],                     // nothing external: is PHP serving requests?
    'ready' => ['database', 'cache'], // can this instance take traffic?
],
```

Every group key becomes a route: `/health/{group}`. `/health` always runs every enabled check. Keep `live` cheap; if it depends on the database, a database outage makes the orchestrator restart perfectly healthy web servers.

## Built-in checks

| Check | What it does | Statuses |
| --- | --- | --- |
| `DatabaseCheck` | Runs `select 1` on each listed connection and reports which one failed. | ok / failed |
| `CacheCheck` | Writes a random value to each store, reads it back, deletes it. | ok / failed |
| `QueueCheck` | Compares `size()` of each queue against `max_size` / `warn_size`. Only measured for the `database` and `redis` drivers. Other drivers (`sync`, `null`, `sqs`, ...) report `skipped`. | ok / warning / failed / skipped |
| `StorageCheck` | Writes, reads and deletes a small file under `.health/` on each disk. | ok / failed |
| `DiskSpaceCheck` | Free space on the partition holding `path`, by percentage and/or megabytes. | ok / warning / failed |
| `SchedulerCheck` | Fails when the heartbeat written by `health:heartbeat` is missing or older than `max_age_minutes`. | ok / failed |

### Scheduler heartbeat

When `scheduler.schedule` is `true` (the default) the package adds `health:heartbeat` to your schedule, running every minute. Each run stores the current timestamp in the cache. Enable the `scheduler` check and it fails if the timestamp is missing or stale, which almost always means the `* * * * * php artisan schedule:run` cron entry is missing. The heartbeat also runs during `php artisan down`, so the check does not fail in the first minute after `php artisan up`.

Use a cache store shared by every server (redis, database, memcached). With `file` or `array`, each machine only sees its own heartbeat.

## Usage

### HTTP

```bash
curl -i https://example.com/health
curl -i https://example.com/health/ready
curl -i -H "X-Health-Token: $HEALTH_TOKEN" https://example.com/health
```

Point your load balancer at `/health/ready` and your uptime monitor at `/health`. Responses always carry `Cache-Control: no-store` so proxies never serve a stale status.

### Artisan

```bash
php artisan health:check                 # every check
php artisan health:check ready           # one group
php artisan health:check --json          # machine readable
php artisan health:check --fail-on-warning
```

```
+------------+--------+-----------+--------------------------+
| Check      | Status | Duration  | Message                  |
+------------+--------+-----------+--------------------------+
| database   | OK     | 3.12 ms   | Database is reachable.   |
| cache      | OK     | 0.91 ms   | Cache can be written...  |
| queue      | OK     | 1.40 ms   | 12 pending job(s).       |
| storage    | OK     | 2.33 ms   | Storage is writable.     |
| disk_space | OK     | 0.08 ms   | 43.79% free (134085 MB). |
+------------+--------+-----------+--------------------------+

Overall: OK (5 checks, 7.84 ms)
```

Exit codes: `0` healthy, `1` failed (or warning with `--fail-on-warning`), `2` unknown group. The command never uses the result cache.

### Custom checks

Implement the contract and return a `CheckResult`:

```php
namespace App\Health;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use Illuminate\Support\Facades\Http;

final class PaymentGatewayCheck implements HealthCheck
{
    public function __construct(private readonly string $url = 'https://api.example-gateway.com/ping')
    {
    }

    public function run(): CheckResult
    {
        $response = Http::timeout(3)->get($this->url);

        return $response->successful()
            ? CheckResult::ok('Gateway reachable.')
            : CheckResult::failed("Gateway answered HTTP {$response->status()}.");
    }
}
```

Register it in `config/health.php`:

```php
'checks' => [
    // ...
    'payments' => [
        'class' => App\Health\PaymentGatewayCheck::class,
        'url' => 'https://api.example-gateway.com/ping',
    ],
],
'groups' => [
    'ready' => ['database', 'cache', 'payments'],
],
```

Or register at runtime, for example in a service provider's `boot()`:

```php
use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\HealthChecker;

$this->app->make(HealthChecker::class)
    ->register('license', fn () => now()->lt(config('app.license_expires'))
        ? CheckResult::ok()
        : CheckResult::warning('License expired.'));
```

A closure may also return `true` / `false`. If a check throws, it is marked `failed` and the runner moves on to the next check.

## API

| Class | Purpose |
| --- | --- |
| `Contracts\HealthCheck` | `run(): CheckResult` |
| `CheckResult` | `ok()`, `warning()`, `failed()`, `skipped()`; each takes a message and optional `meta` array. |
| `Status` | Enum: `Ok`, `Warning`, `Failed`, `Skipped`; `Status::aggregate()` combines statuses. |
| `HealthChecker` | `register()`, `forget()`, `has()`, `names()`, `group()`, `checksInGroup()`, `run($group)`, `runCheck($name)`. |
| `Report` | `status`, `checks`, `durationMs`, `checkedAt`, `cached`, `isHealthy()`, `toArray($withDetails)`. |
| `ReportCache` | Caches reports per group; falls back to a fresh run if the cache store is down. |
| `SchedulerHeartbeat` | `beat()`, `lastBeat()`. |

Overall status rules: any `failed` check makes the report `failed`; otherwise any `warning` makes it `warning`; `skipped` checks are ignored.

## Security notes

- **Details are private by default.** Callers without access receive only `status`, `group` and `checked_at`, together with the real HTTP code, so load balancers keep working without a token. To see details, set `HEALTH_TOKEN`, `HEALTH_ALLOWED_IPS` and/or `HEALTH_DETAILS_GATE`. The gate ability is checked for the signed-in user, so add `web` (or your API auth middleware) to `route.middleware` when you use it:

  ```php
  // AppServiceProvider::boot()
  Gate::define('viewHealthDetails', fn ($user) => $user->is_admin);
  ```

  `HEALTH_DETAILS_PUBLIC=true` shows details to everyone; use it only on local or private networks.
- The token is compared with `hash_equals()`. It is accepted from the `X-Health-Token` header, a `Bearer` token, or `?token=`. Prefer the header: query strings end up in access logs.
- IP allowlisting uses `$request->ip()`. Behind a proxy or load balancer, configure Laravel's trusted proxies first, otherwise every request appears to come from the proxy.
- Exception messages can contain host names or credentials, so by default a check that throws reports only the exception class. Turn on `HEALTH_EXPOSE_EXCEPTIONS` only when details are protected.
- HTTP results are cached for 10 seconds by default. Use `route.middleware` (for example `throttle:60,1`) as well if you have expensive custom checks.
- The storage check writes and deletes files under `.health/` on the configured disks; make sure that does not trigger anything (e.g. an upload listener on a bucket).

## FAQ

### Is Laravel Health Endpoint free?

Yes. It is open source under the MIT License and installs from Packagist with `composer require asimcreative/laravel-health-endpoint`. The service provider is auto-discovered, and `GET /health`, `/health/ready` and `/health/live` work out of the box.

### Which Laravel and PHP versions are supported?

Laravel 12 and 13 on PHP 8.2 or newer. CI runs the tests on PHP 8.2, 8.3 and 8.4 with Laravel 12, on PHP 8.3 and 8.4 with Laravel 13, and once with the lowest allowed dependency versions.

### How is this different from Laravel's built-in `/up` route?

The `/up` route only shows that the application boots. This package runs real checks against the database, cache, queue, storage, disk space and scheduler, reports each one, and returns `503` when one of them fails.

### How is this different from spatie/laravel-health?

Spatie's package offers more checks, notifications and a results page. This package is smaller: one JSON endpoint with groups, a `health:check` artisan command and custom checks through a one-method contract or a closure.

### Does the health endpoint expose sensitive details?

Not by default. Anonymous callers only get `status`, `group` and `checked_at` with the real HTTP code. Per-check details need a token, an allowed IP or a gate ability, and a check that throws reports only the exception class unless you turn on `HEALTH_EXPOSE_EXCEPTIONS`.

### Can I use it for Kubernetes readiness and liveness probes?

Yes. `/health/ready` and `/health/live` run named groups of checks, and you can define your own groups in `config/health.php`.

## Testing

```bash
composer install
composer test
```

The suite runs against Laravel 13 by default. To test the lowest supported versions (Laravel 12):

```bash
composer update --prefer-lowest
composer test
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE](LICENSE).

Built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).
