<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

use AsimCreative\HealthEndpoint\Console\HealthCheckCommand;
use AsimCreative\HealthEndpoint\Console\HeartbeatCommand;
use AsimCreative\HealthEndpoint\Http\DetailsGate;
use AsimCreative\HealthEndpoint\Http\HealthController;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class HealthEndpointServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/health.php', 'health');

        $this->app->singleton(SchedulerHeartbeat::class, static function (Application $app): SchedulerHeartbeat {
            $config = $app->make(Config::class);

            return new SchedulerHeartbeat(
                $app->make('cache'),
                $config->get('health.scheduler.store'),
                (string) $config->get('health.scheduler.key', SchedulerHeartbeat::DEFAULT_KEY),
            );
        });

        $this->app->bind(ReportCache::class, static function (Application $app): ReportCache {
            $config = $app->make(Config::class);

            return new ReportCache(
                $app->make('cache'),
                (int) $config->get('health.cache.ttl', 10),
                $config->get('health.cache.store'),
                (string) $config->get('health.cache.prefix', 'health:report:'),
            );
        });

        $this->app->bind(DetailsGate::class, static function (Application $app): DetailsGate {
            $config = $app->make(Config::class);
            $ips = $config->get('health.details.allowed_ips', []);

            return new DetailsGate(
                (bool) $config->get('health.details.enabled', true),
                $config->get('health.details.token') !== null ? (string) $config->get('health.details.token') : null,
                array_values(array_map('strval', is_string($ips) ? explode(',', $ips) : (array) $ips)),
                (bool) $config->get('health.details.public', false),
                $config->get('health.details.gate') !== null ? (string) $config->get('health.details.gate') : null,
                $app->bound(Gate::class) ? $app->make(Gate::class) : null,
            );
        });

        $this->app->singleton(HealthChecker::class, static function (Application $app): HealthChecker {
            $config = $app->make(Config::class);

            $checker = new HealthChecker(
                $app,
                (bool) $config->get('health.details.expose_exception_messages', false),
            );

            foreach ((array) $config->get('health.checks', []) as $name => $definition) {
                if (is_array($definition) && array_key_exists('enabled', $definition) && ! $definition['enabled']) {
                    continue;
                }

                $checker->register((string) $name, $definition);
            }

            foreach ((array) $config->get('health.groups', []) as $group => $checks) {
                // Drop checks that are disabled so a group never reports a check that was turned off.
                $checker->group((string) $group, array_values(array_filter(
                    (array) $checks,
                    static fn (string $check): bool => $checker->has($check) || ! array_key_exists($check, (array) $config->get('health.checks', [])),
                )));
            }

            return $checker;
        });
    }

    public function boot(): void
    {
        $this->registerRoutes();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/health.php' => $this->app->configPath('health.php'),
            ], 'health-config');

            $this->commands([
                HealthCheckCommand::class,
                HeartbeatCommand::class,
            ]);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                if ((bool) $this->app->make(Config::class)->get('health.scheduler.schedule', true)) {
                    // Laravel pauses scheduled commands during "php artisan down". The
                    // heartbeat must go on, or the scheduler check fails right after "up".
                    $schedule->command('health:heartbeat')->everyMinute()->evenInMaintenanceMode();
                }
            });
        }
    }

    private function registerRoutes(): void
    {
        $config = $this->app->make(Config::class);

        if (! (bool) $config->get('health.route.enabled', true) || $this->app->routesAreCached()) {
            return;
        }

        $path = trim((string) $config->get('health.route.path', 'health'), '/');
        $name = (string) $config->get('health.route.name', 'health');
        $groups = array_map('strval', array_keys((array) $config->get('health.groups', [])));

        Route::middleware((array) $config->get('health.route.middleware', []))->group(
            static function () use ($path, $name, $groups): void {
                Route::get($path, HealthController::class)->name($name);

                if ($groups !== []) {
                    Route::get($path.'/{group}', HealthController::class)
                        ->where('group', implode('|', array_map(static fn (string $g): string => preg_quote($g, '/'), $groups)))
                        ->name($name.'.group');
                }
            },
        );
    }
}
