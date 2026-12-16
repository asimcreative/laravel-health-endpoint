<?php

declare(strict_types=1);

use AsimCreative\HealthEndpoint\Checks\CacheCheck;
use AsimCreative\HealthEndpoint\Checks\DatabaseCheck;
use AsimCreative\HealthEndpoint\Checks\DiskSpaceCheck;
use AsimCreative\HealthEndpoint\Checks\QueueCheck;
use AsimCreative\HealthEndpoint\Checks\SchedulerCheck;
use AsimCreative\HealthEndpoint\Checks\StorageCheck;

return [

    /*
    |--------------------------------------------------------------------------
    | Checks
    |--------------------------------------------------------------------------
    |
    | Every check is registered under a name. The value is either a class name
    | that implements AsimCreative\HealthEndpoint\Contracts\HealthCheck, or an
    | array with a "class" key. Other keys in the array are passed to the
    | constructor as named arguments (snake_case is converted to camelCase).
    | Set "enabled" to false to turn a check off without deleting it.
    |
    */

    'checks' => [

        'database' => [
            'class' => DatabaseCheck::class,
            // Empty means the default connection. List several to check each one.
            'connections' => [],
        ],

        'cache' => [
            'class' => CacheCheck::class,
            'stores' => [],
        ],

        'queue' => [
            'class' => QueueCheck::class,
            'enabled' => env('HEALTH_QUEUE_CHECK', true),
            'connection' => null,
            'queues' => [],
            'max_size' => (int) env('HEALTH_QUEUE_MAX_SIZE', 1000),
            'warn_size' => null,
        ],

        'storage' => [
            'class' => StorageCheck::class,
            'disks' => ['local'],
        ],

        'disk_space' => [
            'class' => DiskSpaceCheck::class,
            'path' => null, // null = base_path()
            'fail_below_percent' => 5,
            'warn_below_percent' => 10,
            'fail_below_mb' => null,
            'warn_below_mb' => null,
        ],

        'scheduler' => [
            'class' => SchedulerCheck::class,
            'enabled' => env('HEALTH_SCHEDULER_CHECK', false),
            'max_age_minutes' => 2,
        ],

        // 'stripe' => App\Health\StripeCheck::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Groups
    |--------------------------------------------------------------------------
    |
    | GET /health runs every enabled check. /health/{group} runs only the
    | checks listed for that group. "live" is for liveness probes: it should
    | stay cheap and not depend on other services, otherwise an outage of the
    | database makes the orchestrator restart healthy web servers.
    |
    */

    'groups' => [
        'live' => [],
        'ready' => ['database', 'cache'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Route
    |--------------------------------------------------------------------------
    */

    'route' => [
        'enabled' => env('HEALTH_ROUTE_ENABLED', true),
        'path' => env('HEALTH_ROUTE_PATH', 'health'),
        'middleware' => [],
        'name' => 'health',
    ],

    /*
    |--------------------------------------------------------------------------
    | Details protection
    |--------------------------------------------------------------------------
    |
    | Everyone receives the overall status and the HTTP code (200 or 503), so
    | load balancers keep working. Per-check details are private by default
    | and are shown only when the request:
    |
    |  - sends the token (X-Health-Token header, Bearer token or ?token=), OR
    |  - comes from an allowed IP / CIDR range, OR
    |  - has a signed-in user who passes the "gate" ability (add "web" or your
    |    auth middleware to route.middleware so the user is resolved).
    |
    | Set "public" to true to show details to everyone (not recommended in
    | production). Set "enabled" to false to never show details over HTTP.
    |
    */

    'details' => [
        'enabled' => env('HEALTH_DETAILS_ENABLED', true),
        'public' => env('HEALTH_DETAILS_PUBLIC', false),
        'token' => env('HEALTH_TOKEN'),
        'allowed_ips' => array_filter(explode(',', (string) env('HEALTH_ALLOWED_IPS', ''))),
        'gate' => env('HEALTH_DETAILS_GATE'),
        'expose_exception_messages' => env('HEALTH_EXPOSE_EXCEPTIONS', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Result caching
    |--------------------------------------------------------------------------
    |
    | Keep results for N seconds so frequent monitor hits (or anyone calling
    | the public URL in a loop) do not hammer the database. The default is a
    | short 10 seconds; 0 disables caching. The artisan command never uses
    | the cache.
    |
    */

    'cache' => [
        'ttl' => (int) env('HEALTH_CACHE_TTL', 10),
        'store' => env('HEALTH_CACHE_STORE'),
        'prefix' => 'health:report:',
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduler heartbeat
    |--------------------------------------------------------------------------
    |
    | When "schedule" is true the package schedules health:heartbeat every
    | minute. The heartbeat must live in a cache store shared by all servers.
    |
    */

    'scheduler' => [
        'schedule' => env('HEALTH_SCHEDULE_HEARTBEAT', true),
        'store' => env('HEALTH_HEARTBEAT_STORE'),
        'key' => 'health:scheduler:heartbeat',
    ],

];
