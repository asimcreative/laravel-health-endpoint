<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

use AsimCreative\HealthEndpoint\Console\HeartbeatCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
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
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/health.php' => $this->app->configPath('health.php'),
            ], 'health-config');

            $this->commands([
                HeartbeatCommand::class,
            ]);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                if ((bool) $this->app->make(Config::class)->get('health.scheduler.schedule', true)) {
                    $schedule->command('health:heartbeat')->everyMinute();
                }
            });
        }
    }
}
